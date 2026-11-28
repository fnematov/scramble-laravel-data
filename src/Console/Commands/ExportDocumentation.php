<?php

namespace Fnematov\ScrambleLaravelData\Console\Commands;

use Fnematov\ScrambleLaravelData\Console\Commands\Concerns\CreatesGenerator;
use Fnematov\ScrambleLaravelData\Console\Commands\Concerns\RendersDiagnostics;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ExportDocumentation extends Command
{
    use CreatesGenerator;
    use RendersDiagnostics;

    protected $signature = 'scramble:export
        {--path= : The path to save the exported JSON file}
        {--stdout : Write the OpenAPI document to stdout}
        {--api=all : The API to export a documentation for (use "all" to export all APIs)}
        {--routes= : Comma-separated route names to export}
        {--fail-on-unknown : Fail when an UnknownType schema is generated}
    ';

    protected $description = 'Export the OpenAPI document as JSON.';

    public function handle(): int
    {
        $standardOutput = $this->getOutput();
        $writeToStdout = $this->option('stdout') === true;

        if ($writeToStdout) {
            $this->useErrorOutput($standardOutput);
        }

        if ($writeToStdout && $this->input->hasParameterOption('--path')) {
            $this->error('The --stdout and --path options cannot be used together.');

            return self::INVALID;
        }

        $singleTarget = $writeToStdout || $this->input->hasParameterOption('--path');
        $apiOption = $this->option('api');
        $api = $singleTarget && ! $this->input->hasParameterOption('--api')
            ? 'default'
            : (is_string($apiOption) ? $apiOption : 'all');

        if ($writeToStdout && $api === 'all') {
            $this->error('The --stdout option cannot be used with --api=all.');

            return self::INVALID;
        }

        $generator = $this->createGenerator();

        if ($this->option('fail-on-unknown')) {
            Scramble::preventSchema(UnknownType::class, throw: false);
        }

        if ($api === 'all') {
            return $this->exportAll($generator);
        }

        $path = $this->option('path');

        return $this->export($generator, $api, is_string($path) ? $path : null, $writeToStdout ? $standardOutput : null);
    }

    private function exportAll(Generator $generator): int
    {
        $exitCode = self::SUCCESS;

        foreach (array_keys(Scramble::getConfigurationsInstance()->all()) as $api) {
            $exitCode = max($exitCode, $this->export($generator, $api));
        }

        return $exitCode;
    }

    private function export(Generator $generator, string $api, ?string $path = null, ?OutputStyle $standardOutput = null): int
    {
        $config = Scramble::getGeneratorConfig($api);

        $result = $generator->generate($config);

        $specification = json_encode(
            $result->spec($config->openApiVersion()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        /** @var string $filename */
        $filename = $path ?: $config->get('export_path') ?? 'api'.($api === 'default' ? '' : "-$api").'.json';

        if ($standardOutput) {
            $standardOutput->write($specification, true, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
        } else {
            File::put($filename, $specification);
        }

        $message = $standardOutput
            ? 'OpenAPI document generated'
            : "OpenAPI document exported to {$filename}";
        $successMessage = $standardOutput ? null : "{$message}.";
        $issuesMessage = fn ($summary) => "{$message} with {$summary}.";

        $this->renderDiagnostics($result, $successMessage, $issuesMessage);

        return $this->option('fail-on-unknown')
            ? $this->getDiagnosticsBasedReturnCode($result)
            : self::SUCCESS;
    }

    private function useErrorOutput(OutputStyle $standardOutput): void
    {
        $output = $standardOutput->getOutput();

        if ($output instanceof ConsoleOutputInterface) {
            $this->setOutput(new OutputStyle($this->input, $output->getErrorOutput()));
        }
    }
}
