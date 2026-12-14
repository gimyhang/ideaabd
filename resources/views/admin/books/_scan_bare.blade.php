<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title')</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    @stack('styles')
    <style>body { background: #fff; padding: 12px; font-family: 'Hind Siliguri', system-ui, sans-serif; }</style>
</head>
<body class="cs-embed">
    @yield('content')
    @stack('scripts')
</body>
</html>
