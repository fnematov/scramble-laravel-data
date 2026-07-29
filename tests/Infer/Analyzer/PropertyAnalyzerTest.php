<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Analyzer;

use Fnematov\ScrambleLaravelData\Infer\Analyzer\PropertyAnalyzer;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use ReflectionProperty;

test('handles property without type hint', function () {
    $analyzer = PropertyAnalyzer::from($ref = new ReflectionProperty(PropertyWithoutTypeHint_PropertyAnalyzerTest::class, 'foo'));

    // This is probably an issue, as the native reflection returns `hasDefaultType` `true` when a property has attribute in constructor property promotion.
    expect($analyzer->getDefaultType())->toBeInstanceOf(NullType::class);
});
class PropertyWithoutTypeHint_PropertyAnalyzerTest
{
    public function __construct(
        #[SomeAttr(['a' => 42]['a'])]
        public $foo,
    ) {}
}
