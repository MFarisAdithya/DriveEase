<!DOCTYPE html>
<html lang="id" class="theme-refresh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'DriveEase - Sistem Manajemen Rental Kendaraan')</title>
    <meta name="description" content="@yield('meta_description', 'DriveEase — Platform penyewaan kendaraan terpercaya dengan katalog armada transparan, cek ketersediaan jadwal real-time, dan verifikasi identitas aman.')">
    <link rel="icon" type="image/png" href="{{ asset('images/driveease-favicon.png') }}">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-canvas text-ink font-sans antialiased min-h-screen flex flex-col">
    @yield('body')
</body>
</html>
