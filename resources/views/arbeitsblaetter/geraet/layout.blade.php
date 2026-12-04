<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    {{-- Bewusst keine Web-App (standalone): das Home-Bildschirm-Symbol öffnet Safari, das das Geräte-Cookie kennt --}}
    <meta name="apple-mobile-web-app-title" content="Blatt anpassen">
    <link rel="shortcut icon" href="{{ asset('img/'.config('app.favicon')) }}" type="image/x-icon">
    <link rel="apple-touch-icon" href="{{ asset('img/'.config('app.favicon')) }}">
    <title>Blatt anpassen</title>
    <link href="{{ asset('/css/all.css') }}" rel="stylesheet">
    <link href="{{ asset('/css/solid.css') }}" rel="stylesheet">
    {{-- Alpine kommt aus sidebar.js (startet bei window.load) --}}
    @vite(['resources/js/sidebar.js', 'resources/css/arbeitsblaetter.css', 'resources/js/arbeitsblaetter.js'])
    <style>
        html, body { margin: 0; background: #f8fafc; }
        .ab-geraet-kopf { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .9rem 1.25rem; background: #fff; border-bottom: 1px solid #e2e8f0; font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #1e293b; }
        .ab-geraet-kopf a { color: inherit; text-decoration: none; }
        .ab-geraet-kopf strong { font-size: 1.05rem; }
    </style>
</head>
<body>
    <header class="ab-geraet-kopf">
        <a href="{{ isset($kind) ? route('ab-geraet.start') : '#' }}"><i class="fas fa-tablet-alt"></i> <strong>Blatt anpassen</strong></a>
        @isset($kind)<span>für <strong>{{ $kind->vorname }}</strong></span>@endisset
    </header>
    @yield('content')
</body>
</html>
