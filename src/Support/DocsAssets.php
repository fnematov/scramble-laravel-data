<?php

namespace Fnematov\ScrambleLaravelData\Support;

use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Illuminate\Support\HtmlString;

/**
 * The files the docs viewers load and the CSP nonce of their inline scripts.
 *
 * Each viewer's bundle ships in `resources/dist/<renderer>/` (pinned, hashed in its `manifest.json`,
 * vendored by `bin/docs-assets.php`) and is published to `public/vendor/scramble/<renderer>/`;
 * `ui.assets.<renderer>.source` = `cdn` loads the same pinned files from a CDN instead.
 * `ui.assets.<renderer>.<name>` overrides a `{url, integrity}` key by key, so a published config
 * that predates a default keeps working; `ui.csp_nonce` is a literal, a callable or an invokable
 * class given the current request.
 */
class DocsAssets
{
    public const BUNDLES = ['fabric', 'elements', 'scalar'];

    /** The CDN copies of the bundled files: the same bytes, so the same integrity. */
    public const DEFAULTS = [
        'elements' => [
            'script' => [
                'url' => 'https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js',
                'integrity' => 'sha384-JQMvMNVvV8QXHXbrUyttKUojmPo2SI/3ztEsfv2seW/Gdqh8uvfVZSc/8rpCSYP4',
            ],
            'style' => [
                'url' => 'https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css',
                'integrity' => 'sha384-4SEI8azIKLxyKQW9QIuPrsJaVzrXaKHhlf82/u3KR1Cw5T9lYqsgzg+4MWygH2N2',
            ],
        ],
        'scalar' => [
            'script' => [
                'url' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.78.1/dist/browser/standalone.js',
                'integrity' => 'sha384-HVpqul+lojb2wwVK554SYr5rD2XqgJZqkYKGl4MyZarBSg+rHR9F0x1LVgzgj7JZ',
            ],
        ],
    ];

    public const FABRIC_CDN = 'https://main.fabric-preview.pages.dev/fabric.js';

    public const FABRIC_PUBLIC_DIRECTORY = 'vendor/scramble/fabric';

    public static function distPath(string $bundle): string
    {
        return dirname(__DIR__, 2).'/resources/dist/'.$bundle;
    }

    public static function publicDirectory(string $bundle): string
    {
        return 'vendor/scramble/'.$bundle;
    }

    public static function publishTag(string $bundle): string
    {
        return 'scramble-'.$bundle.'-assets';
    }

    public static function fabricDistPath(): string
    {
        return self::distPath('fabric');
    }

    /**
     * @return array{file: string, integrity: string}
     */
    public static function fabricManifest(): array
    {
        /** @var array{file: string, integrity: string} */
        return json_decode((string) file_get_contents(self::fabricDistPath().'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{version: string, files: array<string, array{file: string, integrity: string}>}
     */
    public static function manifest(string $bundle): array
    {
        /** @var array{version: string, files: array<string, array{file: string, integrity: string}>} */
        return json_decode((string) file_get_contents(self::distPath($bundle).'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A viewer file: an explicit `ui.assets.<renderer>.<name>` override, the pinned CDN copy
     * (`source` = `cdn`), or the copy shipped with the package and published (`local`, the default).
     *
     * @return array{url: string, integrity: ?string, published: bool}
     */
    public static function file(GeneratorConfig $config, string $renderer, string $name): array
    {
        if (is_array($config->get("ui.assets.{$renderer}.{$name}"))) {
            return [...self::asset($config, $renderer, $name), 'published' => true];
        }

        if ($config->get("ui.assets.{$renderer}.source", 'local') === 'cdn') {
            return [...self::asset($config, $renderer, $name), 'published' => true];
        }

        $file = self::manifest($renderer)['files'][$name];
        $path = self::publicDirectory($renderer).'/'.$file['file'];

        return [
            'url' => asset($path),
            'integrity' => $file['integrity'],
            'published' => is_file(public_path($path)),
        ];
    }

    /**
     * The Fabric bundle: the copy shipped with the package and published to the public directory
     * (`ui.assets.fabric.source` = `local`, the default), or upstream's unversioned preview build (`cdn`).
     *
     * @return array{url: string, integrity: ?string, published: bool}
     */
    public static function fabric(GeneratorConfig $config): array
    {
        $configured = $config->get('ui.assets.fabric.script');

        if (is_array($configured)) {
            return [...self::asset($config, 'fabric', 'script'), 'published' => true];
        }

        if ($config->get('ui.assets.fabric.source', 'local') === 'cdn') {
            return ['url' => self::FABRIC_CDN, 'integrity' => null, 'published' => true];
        }

        $manifest = self::fabricManifest();
        $path = self::FABRIC_PUBLIC_DIRECTORY.'/'.$manifest['file'];

        return [
            'url' => asset($path),
            'integrity' => $manifest['integrity'],
            'published' => is_file(public_path($path)),
        ];
    }

    public static function nonce(GeneratorConfig $config): ?string
    {
        $resolver = $config->get('ui.csp_nonce');

        if (is_string($resolver) && class_exists($resolver)) {
            $resolver = app($resolver);
        }

        $nonce = is_callable($resolver) ? $resolver(request()) : $resolver;

        return is_string($nonce) && $nonce !== '' ? $nonce : null;
    }

    public static function nonceAttribute(GeneratorConfig $config): HtmlString
    {
        $nonce = self::nonce($config);

        return new HtmlString($nonce === null ? '' : ' nonce="'.e($nonce).'"');
    }

    /**
     * @return array{url: string, integrity: ?string}
     */
    public static function asset(GeneratorConfig $config, string $renderer, string $name): array
    {
        $default = self::DEFAULTS[$renderer][$name] ?? ['url' => '', 'integrity' => null];
        $configured = $config->get("ui.assets.{$renderer}.{$name}");
        $configured = is_array($configured) ? $configured : [];

        $url = $configured['url'] ?? $default['url'];
        $integrity = array_key_exists('integrity', $configured) ? $configured['integrity'] : $default['integrity'];

        return [
            'url' => is_string($url) ? $url : '',
            'integrity' => is_string($integrity) && $integrity !== '' ? $integrity : null,
        ];
    }

    /**
     * ` integrity="…" crossorigin="anonymous"` for an asset with an SRI hash, nothing otherwise.
     *
     * @param  array{url: string, integrity: ?string}  $asset
     */
    public static function integrityAttributes(array $asset): HtmlString
    {
        return new HtmlString($asset['integrity'] === null
            ? ''
            : ' integrity="'.e($asset['integrity']).'" crossorigin="anonymous"');
    }
}
