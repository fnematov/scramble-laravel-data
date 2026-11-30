<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

function lazyDefaultsTestRequired(string $action): array
{
    $schemas = generateForRoute(fn () => RouteFacade::get("api/lazy-defaults/{$action}", [LazyDefaultsTest_Controller::class, $action]))['components']['schemas'];

    return $schemas[array_key_first(array_filter($schemas, fn ($key) => str_ends_with($key, 'PostData'), ARRAY_FILTER_USE_KEY))]['required'];
}

it('requires a lazy property every factory of the Data creates with defaultIncluded()', function () {
    expect(lazyDefaultsTestRequired('included'))->toBe(['id', 'author', 'tags']);
});

it('keeps a lazy property optional when a factory creates it conditionally or without defaultIncluded()', function () {
    expect(lazyDefaultsTestRequired('conditional'))->toBe(['id']);
});

class LazyDefaultsTest_AuthorData extends Data
{
    public function __construct(public string $name) {}
}

class LazyDefaultsTest_IncludedPostData extends Data
{
    public function __construct(
        public int $id,
        public Lazy|LazyDefaultsTest_AuthorData $author,
        /** @var Lazy|array<int, string> */
        public Lazy|array $tags,
    ) {}

    public static function fromId(int $id): self
    {
        return new self(
            id: $id,
            author: Lazy::create(fn () => new LazyDefaultsTest_AuthorData('A'))->defaultIncluded(),
            tags: Lazy::create(fn () => ['x'])->defaultIncluded(true),
        );
    }

    public static function fromPositional(int $id): static
    {
        return new static($id, Lazy::create(fn () => new LazyDefaultsTest_AuthorData('B'))->defaultIncluded(), Lazy::closure(fn () => ['y'])->defaultIncluded());
    }
}

class LazyDefaultsTest_ConditionalPostData extends Data
{
    public function __construct(
        public int $id,
        public Lazy|LazyDefaultsTest_AuthorData $author,
        /** @var Lazy|array<int, string> */
        public Lazy|array $tags,
    ) {}

    public static function fromId(int $id, bool $withTags): self
    {
        return new self(
            id: $id,
            author: Lazy::when(fn () => $withTags, fn () => new LazyDefaultsTest_AuthorData('A')),
            tags: Lazy::create(fn () => ['x'])->defaultIncluded(),
        );
    }

    public static function bare(int $id): self
    {
        return new self(
            id: $id,
            author: Lazy::create(fn () => new LazyDefaultsTest_AuthorData('A'))->defaultIncluded(),
            tags: Lazy::create(fn () => ['x']),
        );
    }
}

class LazyDefaultsTest_Controller
{
    public function included(): LazyDefaultsTest_IncludedPostData
    {
        return LazyDefaultsTest_IncludedPostData::fromId(1);
    }

    public function conditional(): LazyDefaultsTest_ConditionalPostData
    {
        return LazyDefaultsTest_ConditionalPostData::fromId(1, true);
    }
}
