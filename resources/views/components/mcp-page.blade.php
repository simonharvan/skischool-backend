@props(['title'])
<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 system-ui, sans-serif; }
        main { box-sizing: border-box; width: min(24rem, 100vw); padding: 1.5rem; }
        h1 { font-size: 1.35rem; margin: 0 0 1rem; }
        label { display: block; margin-top: 1rem; }
        input { box-sizing: border-box; width: 100%; padding: .6rem; margin-top: .25rem; font: inherit; }
        button { width: 100%; padding: .7rem; margin-top: 1rem; font: inherit; cursor: pointer; }
        .primary { background: #1d4ed8; color: #fff; border: 0; border-radius: .375rem; }
        .error { color: #dc2626; }
        .host { font-weight: 600; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<main>
    <h1>{{ $title }}</h1>
    {{ $slot }}
</main>
</body>
</html>
