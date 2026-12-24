@php
    $bridge = fn (string $file): string => '/h5p-bridge/'.$file.'?v='.filemtime(public_path('h5p-bridge/'.$file));
@endphp
<!doctype html>
<html lang="id" class="h5p-iframe">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>H5P</title>
    @if ($missing === [])
        @foreach ($styles as $style)
            <link rel="stylesheet" href="{{ $style }}">
        @endforeach
    @endif
    <link rel="stylesheet" href="{{ $bridge('player.css') }}">
</head>
<body>
    @if ($missing !== [])
        <p class="falcon-missing">
            Konten ini membutuhkan pustaka H5P yang belum terpasang: {{ implode(', ', $missing) }}.
            Minta administrator memasangnya di Pengaya &rsaquo; H5P.
        </p>
    @else
        <div class="h5p-content" data-content-id="{{ $data['id'] }}"></div>
    @endif
    <script type="application/json" id="falcon-h5p">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ $bridge('boot.js') }}"></script>
    @if ($missing === [])
        @foreach ($scripts as $script)
            <script src="{{ $script }}"></script>
        @endforeach
    @endif
    <script src="{{ $bridge('player.js') }}"></script>
</body>
</html>
