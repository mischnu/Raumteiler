<!DOCTYPE html>
<html lang="de">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="referrer" content="strict-origin-when-cross-origin">
        <meta name="theme-color" content="#4f46e5">

        <title inertia>{{ config('app.name', 'Raumteiler') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @routes(nonce: Vite::cspNonce())
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
