<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f3f6fb">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=otsuka">
    <link rel="manifest" href="/member.webmanifest">
    <link rel="apple-touch-icon" href="/images/pwa/training-sme-180.png">
    @viteReactRefresh
    @vite('resources/js/member/app.jsx')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
