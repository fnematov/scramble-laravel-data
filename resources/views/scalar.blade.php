@php
    $scalarScript = \Fnematov\ScrambleLaravelData\Support\DocsAssets::file($config, 'scalar', 'script');
    $nonce = \Fnematov\ScrambleLaravelData\Support\DocsAssets::nonceAttribute($config);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{{ $config->get('ui.title') ?? config('app.name') . ' - API Docs' }}</title>
    @include('scramble::dev-tools', ['renderer' => 'scalar'])
</head>
<body>
@if(! $scalarScript['published'])
    <p>
        The Scalar viewer is not published yet. Run
        <code>php artisan vendor:publish --tag=scramble-scalar-assets --force</code>,
        or set <code>scramble.ui.assets.scalar.source</code> to <code>cdn</code>.
    </p>
@else
<div id="app"></div>
<script src="{{ $scalarScript['url'] }}"{{ \Fnematov\ScrambleLaravelData\Support\DocsAssets::integrityAttributes($scalarScript) }}{{ $nonce }}></script>

<script{{ $nonce }}>
    const CSRF_TOKEN_COOKIE_KEY = "XSRF-TOKEN";
    const CSRF_TOKEN_HEADER_KEY = "X-XSRF-TOKEN";
    const getCookieValue = (key) => {
        const cookie = document.cookie.split(';').find((cookie) => cookie.trim().startsWith(key));
        return cookie?.split("=")[1];
    };

    Scalar.createApiReference('#app', {
        content: @json($spec),
        ...@json($config->renderer()->all(except: ['cdn', 'credentials'])),
        onBeforeRequest: ({ requestBuilder }) => {
            const csrfToken = getCookieValue(CSRF_TOKEN_COOKIE_KEY);
            if (csrfToken) {
                requestBuilder.headers.set(CSRF_TOKEN_HEADER_KEY, decodeURIComponent(csrfToken));
            }
        },
        customFetch: (input, init) => {
            return window.fetch(input, { ...init, credentials: @json($config->renderer()->get('credentials', 'include')) })
        }
    })
</script>
@endif
</body>
</html>
