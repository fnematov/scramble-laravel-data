<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\AutoLazy;
use Spatie\LaravelData\Attributes\AutoWhenLoadedLazy;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

function lazyKindsTestSchema(): array
{
    return generateForRoute(fn () => RouteFacade::get('api/lazy-kinds', [LazyKindsTest_Controller::class, 'show']))['components']['schemas']['LazyKindsTest_ProfileData'];
}

it('documents every lazy property as optional by default', function () {
    $schema = lazyKindsTestSchema();

    expect(array_keys($schema['properties']))->toBe(['id', 'author', 'tags', 'bio', 'posts', 'note'])
        ->and($schema['required'])->toBe(['id']);
});

it('hides a default lazy property the client cannot include when default lazies are hidden', function () {
    config()->set('scramble.laravel_data.default_lazy', 'hidden');

    $schema = lazyKindsTestSchema();

    expect(array_keys($schema['properties']))->toBe(['id', 'tags', 'posts', 'note'])
        ->and($schema['required'])->toBe(['id']);
});

class LazyKindsTest_AuthorData extends Data
{
    public function __construct(public string $name) {}
}

class LazyKindsTest_ProfileData extends Data
{
    public function __construct(
        public int $id,
        public Lazy|LazyKindsTest_AuthorData $author,
        /** @var Lazy|list<string> */
        public Lazy|array $tags,
        #[AutoLazy]
        public Lazy|string $bio,
        /** @var Lazy|list<string> */
        #[AutoWhenLoadedLazy]
        public Lazy|array $posts,
        public Lazy|string $note,
    ) {}

    public static function fromId(int $id, bool $withTags): self
    {
        return new self(
            id: $id,
            author: Lazy::create(fn () => new LazyKindsTest_AuthorData('A')),
            tags: Lazy::when(fn () => $withTags, fn () => ['x']),
            bio: 'bio',
            posts: [],
            note: Lazy::create(fn () => 'n'),
        );
    }

    public static function allowedRequestIncludes(): ?array
    {
        return ['note'];
    }
}

class LazyKindsTest_Controller
{
    public function show(): LazyKindsTest_ProfileData
    {
        return LazyKindsTest_ProfileData::fromId(1, true);
    }
}
