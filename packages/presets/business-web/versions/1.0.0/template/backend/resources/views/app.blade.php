<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @php
            $manifestPath = public_path('build/.vite/manifest.json');
            $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : [];
            $entry = $manifest['src/app.ts'] ?? null;
        @endphp
        @if (is_array($entry))
            @foreach (($entry['css'] ?? []) as $style)
                <link rel="stylesheet" href="/build/{{ $style }}">
            @endforeach
            <script type="module" src="/build/{{ $entry['file'] }}"></script>
        @endif
        <x-inertia::head><title>{{ config('app.name') }}</title></x-inertia::head>
    </head>
    <body><x-inertia::app /></body>
</html>
