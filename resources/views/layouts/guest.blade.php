<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sistem Makelaran Web' }} - Warna Abadi</title>
    {{-- logo di tab (background kuning) --}}
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-yellow.png') }}?v=1">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-yellow.png') }}?v=1">

    <!-- Google Fonts: Plus Jakarta Sans for uniform professional typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#f8fafc] min-h-screen relative flex items-center justify-center p-4 antialiased text-slate-800 overflow-x-hidden selection:bg-[#0F6E56] selection:text-white">
    <!-- Ambient Decorative Gradients -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden -z-10">
        <!-- Top-left Teal Ambient Glow -->
        <div class="absolute -top-32 -left-32 w-96 h-96 rounded-full bg-[#0F6E56]/15 blur-3xl"></div>
        <!-- Bottom-right Yellow/Amber Ambient Glow -->
        <div class="absolute -bottom-32 -right-32 w-96 h-96 rounded-full bg-[#FEE600]/25 blur-3xl"></div>
        <!-- Center subtle glow -->
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] rounded-full bg-slate-100/60 blur-3xl -z-20"></div>
    </div>

    @yield('content')
</body>
</html>
