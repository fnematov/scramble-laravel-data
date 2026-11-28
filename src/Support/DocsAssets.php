<?php

namespace Fnematov\ScrambleLaravelData\Support;

use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Illuminate\Support\HtmlString;

/**
 * The files the docs viewers load and the CSP nonce of their inline scripts.
 *
 * `ui.assets.<renderer>.<name>` overrides a default `{url, integrity}` key by key, so a published
 * config that predates a default keeps working; `ui.csp_nonce` is a literal, a callable or an
 * invokable class given the current request.
 */
class DocsAssets
{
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
    ];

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
