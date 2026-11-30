@php
    $fabric = \Fnematov\ScrambleLaravelData\Support\DocsAssets::fabric($config);
    $nonce = \Fnematov\ScrambleLaravelData\Support\DocsAssets::nonceAttribute($config);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{{ $config->get('ui.title') ?? config('app.name') . ' - API Docs' }}</title>
    <style{{ $nonce }}>
        body {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
    </style>
    @include('scramble::dev-tools', ['renderer' => 'fabric'])
</head>
<body>
@if(! $fabric['published'])
    <p>
        The Fabric viewer is not published yet. Run
        <code>php artisan vendor:publish --tag=scramble-fabric-assets --force</code>,
        or set <code>scramble.ui.assets.fabric.source</code> to <code>cdn</code>.
    </p>
@else
<div id="fabric"></div>
<script src="{{ $fabric['url'] }}"{{ \Fnematov\ScrambleLaravelData\Support\DocsAssets::integrityAttributes($fabric) }}{{ $nonce }}></script>

<script{{ $nonce }}>
    const specificationString = @json(json_encode($spec));

    const viewer = Fabric.init('#fabric', {
        ...@json($config->renderer()->all()),
        openApiDocument: specificationString,
    });
</script>
@include('scramble::relations-panel', ['spec' => $spec, 'nonce' => $nonce])
@endif
</body>
</html>
