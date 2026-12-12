<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Portal pasien Klinik Klinika Medika Utama untuk pendaftaran layanan kesehatan.">

        <link rel="icon" type="image/png" href="/favicon.png">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            <title>MEIDAC | Portal Pasien</title>
        </x-inertia::head>
    </head>
    <body class="min-h-screen font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
