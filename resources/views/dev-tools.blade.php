@php
/** @var \Fnematov\ScrambleLaravelData\GeneratorResult $result */
@endphp
@if(\Fnematov\ScrambleLaravelData\Support\DevTools::enabled())
    @php
        $devToolsData = [
            'diagnostics' => $result->diagnostics()->toArray(),
            'renderer' => $renderer,
            'proNudge' => $result->proNudge()->message(),
        ];
    @endphp

    <script type="application/json" id="scramble-dev-tools-data">@json($devToolsData)</script>

    @if($viteServerUrl = \Fnematov\ScrambleLaravelData\Support\DevTools::viteServerUrl())
        <script type="module"{{ isset($config) ? \Fnematov\ScrambleLaravelData\Support\DocsAssets::nonceAttribute($config) : "" }} src="{{ $viteServerUrl }}/@@vite/client"></script>
        <script type="module"{{ isset($config) ? \Fnematov\ScrambleLaravelData\Support\DocsAssets::nonceAttribute($config) : "" }} src="{{ $viteServerUrl }}/resources/js/devtools.tsx"></script>
    @else
        <script type="module"{{ isset($config) ? \Fnematov\ScrambleLaravelData\Support\DocsAssets::nonceAttribute($config) : "" }} src="{{ route('scramble.dev-tools.asset') }}"></script>
    @endif
@endif
