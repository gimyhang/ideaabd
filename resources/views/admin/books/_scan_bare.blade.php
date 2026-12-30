<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title')</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-5.3.0/bootstrap.min.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/extracted/admin-books-_scan_bare.css') }}">
</head>
<body class="cs-embed">
    @yield('content')
    @stack('scripts')
</body>
</html>
