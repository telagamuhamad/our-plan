<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Our Plan</title>
    <meta name="description" content="Ruang berdua untuk pasangan LDR.">

    {{-- PWA --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#FBF7F2" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1C1917" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Our Plan">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="icon" href="/icons/favicon.ico" sizes="48x48">
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon-180x180.png">

    {{-- Tema dipasang sebelum CSS dimuat supaya tidak berkedip. --}}
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('our-plan:theme') || 'system';
                var dark = pref === 'dark' || (pref === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            } catch (e) {
                document.documentElement.dataset.theme = 'light';
            }
        })();
    </script>

    @viteReactRefresh
    @vite('resources/js/main.tsx')
</head>
<body>
    <div id="app"></div>
    <noscript>Our Plan butuh JavaScript untuk berjalan.</noscript>
</body>
</html>
