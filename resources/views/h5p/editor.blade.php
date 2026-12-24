@php
    $bridge = fn (string $file): string => '/h5p-bridge/'.$file.'?v='.filemtime(public_path('h5p-bridge/'.$file));
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editor H5P</title>
    <link rel="stylesheet" href="/h5p-aset/bundles/{{ $core['css'] }}">
    <link rel="stylesheet" href="{{ $bridge('player.css') }}">
</head>
<body>
    <div id="falcon-editor"></div>
    <script type="application/json" id="falcon-h5p">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ $bridge('boot.js') }}"></script>
    <script src="{{ $bridge('request.js') }}"></script>
    <script src="/h5p-aset/bundles/{{ $core['js'] }}"></script>
    <script src="/h5p-aset/editor/scripts/h5peditor-editor.js?ver={{ $core['js'] }}"></script>
    <script src="/h5p-aset/editor/scripts/h5peditor-init.js?ver={{ $core['js'] }}"></script>
    <script src="/h5p-aset/editor/language/en.js?ver={{ $core['js'] }}"></script>
    <script src="{{ $bridge('editor-id.js') }}"></script>
    <script src="{{ $bridge('editor.js') }}"></script>
</body>
</html>
