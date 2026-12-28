<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>পূর্বরূপ দেখানো যায়নি</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}?v={{ @filemtime(public_path('css/registration-print.css')) ?: 1 }}">
</head>
<body class="letter-page">
    <div class="consent consent--old" role="alert">
        <strong>পূর্বরূপ দেখতে আগে এগুলো ঠিক করুন:</strong>
        <ul>@foreach ($messages as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
</body>
</html>
