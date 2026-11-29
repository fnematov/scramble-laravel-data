<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Computed;
use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;

function responseSemanticsTestSchemas(): array
{
    return generateForRoute(fn () => RouteFacade::post('api/response-semantics', [ResponseSemanticsTest_Controller::class, 'store']))['components']['schemas'];
}

it('requires every response key the Data always sends, nullable and defaulted ones included', function () {
    expect(responseSemanticsTestSchemas()['ResponseSemanticsTest_AccountData']['required'])
        ->toBe(['display', 'id', 'note', 'perPage', 'label', 'owner']);
});

it('keeps a nullable response key nullable', function () {
    expect(responseSemanticsTestSchemas()['ResponseSemanticsTest_AccountData']['properties']['note'])
        ->toBe(['type' => ['string', 'null']]);
});

it('leaves a hidden property out of the response but not the request', function () {
    $schemas = responseSemanticsTestSchemas();

    expect($schemas['ResponseSemanticsTest_AccountData']['properties'])->not->toHaveKey('secret')
        ->and($schemas['ResponseSemanticsTest_AccountDataRequest']['properties'])->toHaveKey('secret');
});

it('marks a computed response property read only', function () {
    expect(responseSemanticsTestSchemas()['ResponseSemanticsTest_AccountData']['properties']['display'])
        ->toBe(['type' => 'string', 'readOnly' => true]);
});

it('requires a lazy property the Data always includes', function () {
    $schema = responseSemanticsTestSchemas()['ResponseSemanticsTest_AccountData'];

    expect($schema['required'])->toContain('owner')->not->toContain('history');
});

class ResponseSemanticsTest_OwnerData extends Data
{
    public function __construct(public string $name) {}
}

class ResponseSemanticsTest_AccountData extends Data
{
    #[Computed]
    public string $display;

    public function __construct(
        public int $id,
        public ?string $note,
        public int $perPage = 15,
        public string|Optional $nickname = new Optional,
        #[Hidden]
        public string $secret = '',
        public Lazy|string $label = '',
        public Lazy|ResponseSemanticsTest_OwnerData|null $owner = null,
        public Lazy|ResponseSemanticsTest_OwnerData|null $history = null,
    ) {
        $this->display = "#{$id}";
    }

    protected function includeProperties(): array
    {
        return ['owner', 'label' => true];
    }
}

class ResponseSemanticsTest_Controller
{
    public function store(ResponseSemanticsTest_AccountData $data): ResponseSemanticsTest_AccountData
    {
        return $data;
    }
}
