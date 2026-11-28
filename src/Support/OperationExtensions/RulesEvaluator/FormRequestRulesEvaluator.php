<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator;

use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticsCollector;
use Fnematov\ScrambleLaravelData\Diagnostics\ValidationRules\Vr001FormRequestRulesDiagnostic;
use Fnematov\ScrambleLaravelData\Exceptions\RulesEvaluationException;
use Fnematov\ScrambleLaravelData\Infer\Reflector\ClassReflector;
use Illuminate\Http\Request;
use Throwable;

class FormRequestRulesEvaluator implements RulesEvaluator
{
    public function __construct(
        private ClassReflector $classReflector,
        private string $method,
        private DiagnosticsCollector $diagnostics,
    ) {}

    public function handle(): array
    {
        try {
            return $this->rules($this->classReflector->className, $this->method);
        } catch (Throwable $e) {
            $this->diagnostics->reportOnce(
                Vr001FormRequestRulesDiagnostic::fromThrowableAndReflection($e, $this->classReflector->getReflection())
            );

            throw RulesEvaluationException::fromExceptions([self::class => $e])
                ->forClass($this->classReflector->className);
        }
    }

    protected function rules(string $requestClassName, string $method)
    {
        /** @var Request $request */
        $request = (new $requestClassName);

        $rules = [];

        if (method_exists($request, 'setMethod')) {
            $request->setMethod(strtoupper($method));
        }

        if (method_exists($request, 'rules')) {
            $rules = app()->call([$request, 'rules']);
        }

        return $rules;
    }
}
