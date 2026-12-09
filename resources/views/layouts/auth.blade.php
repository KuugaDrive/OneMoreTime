<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Masuk') - {{ config('app.name', 'Sistem Administrasi Keuangan') }}</title>

    <!-- Local Offline Font: Inter -->
    <link rel="stylesheet" href="{{ asset('vendor/fonts/inter.css') }}">

    <!-- Bootstrap 5 CSS & Icons (Local Offline) -->
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background-color: var(--bg-canvas, #F4F5F7); color: var(--text-primary, #1F2933);">
    <main class="w-100 p-3" style="max-width: 420px;">
        @yield('content')
    </main>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
