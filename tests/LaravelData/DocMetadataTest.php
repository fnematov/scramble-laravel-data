<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

function docMetadataTestSchemas(): array
{
    $schemas = generateForRoute(fn () => RouteFacade::post('api/doc-metadata', DocMetadataTest_Controller::class))['components']['schemas'];

    return json_decode(json_encode($schemas), true);
}

it('describes a Data schema from its class docblock', function () {
    $schemas = docMetadataTestSchemas();

    expect($schemas['DocMetadataTest_CustomerData']['description'])->toBe('A customer of the shop.')
        ->and($schemas['DocMetadataTest_CustomerDataRequest']['description'])->toBe('A customer of the shop.');
});

it('describes a property from its docblock or the constructor @param', function () {
    $properties = docMetadataTestSchemas()['DocMetadataTest_CustomerData']['properties'];

    expect($properties['email']['description'])->toBe('Where receipts are sent.')
        ->and($properties['name']['description'])->toBe('Full legal name.')
        ->and($properties['tier']['description'])->toBe('Loyalty tier.');
});

it('reads @example values, JSON or plain text', function () {
    $properties = docMetadataTestSchemas()['DocMetadataTest_CustomerData']['properties'];

    expect($properties['email']['examples'])->toBe(['ada@example.com'])
        ->and($properties['tier']['examples'])->toBe([3]);
});

it('marks a @deprecated property deprecated', function () {
    expect(docMetadataTestSchemas()['DocMetadataTest_CustomerData']['properties']['fax'])
        ->toBe(['type' => 'string', 'deprecated' => true]);
});

/**
 * A customer of the shop.
 *
 * Kept short on purpose.
 */
class DocMetadataTest_CustomerData extends Data
{
    /**
     * @param  string  $name  Full legal name.
     */
    public function __construct(
        public string $name,
        /**
         * Where receipts are sent.
         *
         * @example ada@example.com
         */
        public string $email,
        /**
         * @var int Loyalty tier.
         *
         * @example 3
         */
        public int $tier,
        /** @deprecated */
        public string $fax,
    ) {}
}

class DocMetadataTest_Controller
{
    public function __invoke(DocMetadataTest_CustomerData $data): DocMetadataTest_CustomerData
    {
        return $data;
    }
}
