<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 32px 32px 44px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1f2937; }
        .school { font-size: 8px; color: #6b7280; }
        h1 { font-size: 15px; margin: 2px 0 6px; }
        h2 { font-size: 10px; margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 1px 8px 1px 0; vertical-align: top; }
        .info .label { color: #6b7280; width: 80px; }
        .totals { margin: 8px 0; }
        .totals td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: center; }
        .totals strong { display: block; font-size: 13px; }
        .data th { background: #1e3a8a; color: #fff; text-align: left; padding: 4px 5px; font-size: 7.5px; }
        .data td { border-bottom: 1px solid #e5e7eb; padding: 4px 5px; vertical-align: top; }
        .data tr { page-break-inside: avoid; }
        .data .muted, .muted { color: #6b7280; }
        .num, .data th.num { text-align: right; }
        td.num, .nowrap { white-space: nowrap; }
        .good { color: #047857; font-weight: bold; }
        .bad { color: #b91c1c; font-weight: bold; }
        .wait { color: #b45309; font-weight: bold; }
        .page + .page { page-break-before: always; }
        .signature { margin-top: 24px; page-break-inside: avoid; }
        .signature td { width: 50%; text-align: center; padding-top: 4px; }
        .signature .line { padding-top: 44px; }
    </style>
</head>
<body>
@yield('content')
</body>
</html>
