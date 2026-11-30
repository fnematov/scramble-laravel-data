<?php

namespace Fnematov\ScrambleLaravelData\Support\Examples;

use Fnematov\ScrambleLaravelData\Contracts\ExampleProvider;
use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Illuminate\Support\Str;

/**
 * Deterministic examples any API can use: the first enum case, a value per format, a value read from the field's
 * name (`email`, `phone`, `*_id`, `*_at`, …) or its `digits` rule, else a short phrase from the name. A node
 * with a default, a const or a pattern is left to the default, a later provider or nothing: a guessed pattern match is
 * rarely right, and the validator drops it anyway.
 */
final class GenericExampleProvider implements ExampleProvider
{
    private const FORMATS = [
        'date' => '2024-01-31',
        'date-time' => '2024-01-31T12:00:00Z',
        'time' => '12:00:00',
        'email' => 'user@example.com',
        'idn-email' => 'user@example.com',
        'uri' => 'https://example.com',
        'url' => 'https://example.com',
        'iri' => 'https://example.com',
        'uuid' => '3fa85f64-5717-4562-b3fc-2c963f66afa6',
        'ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'ipv4' => '192.0.2.1',
        'ipv6' => '2001:db8::1',
        'hostname' => 'example.com',
        'password' => 'Secret-Passw0rd',
    ];

    /** Whole snake_case names. */
    private const STRINGS = [
        'email' => 'user@example.com',
        'url' => 'https://example.com',
        'website' => 'https://example.com',
        'link' => 'https://example.com',
        'phone' => '+998901234567',
        'phone_number' => '+998901234567',
        'mobile' => '+998901234567',
        'msisdn' => '998901234567',
        'name' => 'Acme',
        'legal_name' => 'Acme LLC',
        'first_name' => 'John',
        'last_name' => 'Doe',
        'middle_name' => 'Michael',
        'full_name' => 'John Doe',
        'username' => 'john.doe',
        'login' => 'john.doe',
        'password' => 'Secret-Passw0rd',
        'password_confirmation' => 'Secret-Passw0rd',
        'title' => 'Quarterly report',
        'description' => 'A short description of the record.',
        'comment' => 'Called the customer, awaiting reply.',
        'note' => 'Called the customer, awaiting reply.',
        'reason' => 'Requested by the customer.',
        'slug' => 'quarterly-report',
        'country' => 'UZ',
        'country_code' => 'UZ',
        'currency' => 'UZS',
        'currency_code' => 'UZS',
        'locale' => 'uz',
        'lang' => 'uz',
        'language' => 'uz',
        'timezone' => 'Asia/Tashkent',
        'city' => 'Tashkent',
        'region' => 'Tashkent region',
        'district' => 'Yunusabad',
        'address' => '1 Amir Temur Avenue, Tashkent',
        'street' => 'Amir Temur Avenue',
        'zip' => '100000',
        'zip_code' => '100000',
        'postal_code' => '100000',
        'ip' => '192.0.2.1',
        'ip_address' => '192.0.2.1',
        'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15',
        'color' => '#1e90ff',
        'token' => '9f86d081884c7d659a2feaa0c55ad015',
        'status' => 'active',
        'q' => 'acme',
        'query' => 'acme',
        'search' => 'acme',
        'sort' => '-created_at',
        'mime_type' => 'application/pdf',
        'file_name' => 'report.pdf',
        'filename' => 'report.pdf',
        'extension' => 'pdf',
    ];

    /** Name suffixes, checked after the whole names. */
    private const STRING_SUFFIXES = [
        '_email' => 'user@example.com',
        '_url' => 'https://example.com',
        '_link' => 'https://example.com',
        '_phone' => '+998901234567',
        '_at' => '2024-01-31T12:00:00Z',
        '_date' => '2024-01-31',
        '_on' => '2024-01-31',
        '_name' => 'Acme',
        '_ip' => '192.0.2.1',
        '_uuid' => '3fa85f64-5717-4562-b3fc-2c963f66afa6',
        '_code' => 'A1001',
        '_number' => '1001',
        '_token' => '9f86d081884c7d659a2feaa0c55ad015',
    ];

    private const INTEGERS = [
        'id' => 1,
        'page' => 1,
        'per_page' => 15,
        'limit' => 15,
        'offset' => 0,
        'year' => 2024,
        'month' => 1,
        'day' => 31,
        'age' => 30,
        'sort_order' => 1,
        'position' => 1,
    ];

    private const NUMBERS = [
        'lat' => 41.311081,
        'latitude' => 41.311081,
        'lng' => 69.240562,
        'lon' => 69.240562,
        'longitude' => 69.240562,
        'rate' => 12.5,
        'percent' => 12.5,
        'percentage' => 12.5,
    ];

    public function example(ExampleContext $context): mixed
    {
        if ($context->hasDefault() || ! $context->schema->const instanceof MissingValue) {
            return null;
        }

        if ($enum = $context->enum()) {
            return $enum[0];
        }

        $name = Str::snake(Str::afterLast($context->name, '['), '_');
        $name = rtrim($name, ']');

        return match ($context->type()) {
            'string' => $this->string($context, $name),
            'integer' => $this->integer($context, $name),
            'number' => $this->number($context, $name),
            'boolean' => true,
            default => null,
        };
    }

    private function string(ExampleContext $context, string $name): ?string
    {
        if ($context->pattern() !== null || $context->format() === 'binary') {
            return null;
        }

        if (($format = $context->format()) !== null && isset(self::FORMATS[$format])) {
            return self::FORMATS[$format];
        }

        if (($digits = $context->rule('digits')) !== null && is_numeric($digits[0] ?? null)) {
            return self::digits((int) $digits[0]);
        }

        if (($between = $context->rule('digits_between')) !== null && is_numeric($between[0] ?? null)) {
            return self::digits(max((int) $between[0], 1));
        }

        if ($context->rule('date') !== null) {
            return self::FORMATS['date'];
        }

        $value = self::STRINGS[$name] ?? self::bySuffix($name) ?? self::phrase($name);

        return self::fitLength($value, $context->minLength(), $context->maxLength());
    }

    private function integer(ExampleContext $context, string $name): int
    {
        if (($digits = $context->rule('digits')) !== null && is_numeric($digits[0] ?? null)) {
            return (int) self::digits(min((int) $digits[0], 18));
        }

        $value = self::INTEGERS[$name]
            ?? (str_ends_with($name, '_id') ? 1 + crc32($name) % 99 : null)
            ?? (preg_match('/(^|_)(count|quantity|qty|total)$/', $name) ? 3 : null)
            ?? (preg_match('/(^|_)(amount|price|sum|balance|cost)$/', $name) ? 150000 : null)
            ?? 1;

        return (int) self::clamp($value, $context->minimum(), $context->maximum());
    }

    private function number(ExampleContext $context, string $name): int|float
    {
        $value = self::NUMBERS[$name]
            ?? (preg_match('/(^|_)(amount|price|sum|balance|cost)$/', $name) ? 150000.5 : null)
            ?? 1.5;

        return self::clamp($value, $context->minimum(), $context->maximum());
    }

    private static function bySuffix(string $name): ?string
    {
        foreach (self::STRING_SUFFIXES as $suffix => $value) {
            if (str_ends_with($name, $suffix)) {
                return $value;
            }
        }

        return null;
    }

    private static function phrase(string $name): string
    {
        $words = trim(str_replace('_', ' ', $name));

        return $words === '' ? 'Example' : 'Example '.$words;
    }

    private static function digits(int $length): string
    {
        return substr(str_repeat('1234567890', (int) ceil(max($length, 1) / 10)), 0, max($length, 1));
    }

    private static function fitLength(string $value, ?int $min, ?int $max): string
    {
        if ($min !== null && mb_strlen($value) < $min) {
            $value = mb_substr(str_repeat($value.' ', (int) ceil($min / (mb_strlen($value) + 1)) + 1), 0, $min);
            $value = rtrim($value) === $value ? $value : mb_substr($value, 0, -1).'x';
        }

        if ($max !== null && $max > 0 && mb_strlen($value) > $max) {
            $value = rtrim(mb_substr($value, 0, $max));
        }

        return $value;
    }

    private static function clamp(int|float $value, int|float|null $min, int|float|null $max): int|float
    {
        if ($min !== null && $value < $min) {
            $value = $min;
        }

        if ($max !== null && $value > $max) {
            $value = $max;
        }

        return $value;
    }
}
