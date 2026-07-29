<?php

use Fnematov\ScrambleLaravelData\AbstractOpenApiVisitor;
use Fnematov\ScrambleLaravelData\Support\Generator\InfoObject;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Path;

it('traverses open api document', function () {
    $document = new OpenApi(version: '3.1.0');
    $document->setInfo(new InfoObject(title: 'app'));
    $document->addPath($path = new Path('/test'));
    $path->addOperation(new Operation('GET'));

    $traverser = new \Fnematov\ScrambleLaravelData\OpenApiTraverser([
        $visitor = new class extends AbstractOpenApiVisitor
        {
            public array $paths = [];

            public function enter($object, $path = [])
            {
                $this->paths[] = implode('.', $path);
            }
        },
    ]);

    $traverser->traverse($document);

    expect($visitor->paths)->toBe([
        '',
        'info',
        'components',
        'paths.0',
        'paths.0.operations.GET',
    ]);
});
