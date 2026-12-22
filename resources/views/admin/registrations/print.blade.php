<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $document ? 'এনআইডি প্রিভিউ' : 'নিবন্ধনের আবেদন' }} #{{ $user->id }}</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}">
    <script src="{{ url('js/registration-print.js') }}" defer></script>
</head>
<body>
    <nav class="toolbar" aria-label="প্রিন্ট নিয়ন্ত্রণ">
        <a href="{{ route('admin.registrations.show', $user) }}">আবেদনের বিস্তারিত</a>
        <button type="button" id="print-copy" @disabled($document)>{{ $document ? 'এনআইডি প্রিন্ট' : 'আবেদন প্রিন্ট' }}</button>
    </nav>
    <main>
        <header>
            <p>{{ config('brand.name') }} · আবেদন #{{ \App\Support\Bn::digits($user->id) }}</p>
            <h1>{{ $document ? 'পরিচয়পত্রের কপি' : 'নিবন্ধনের আবেদন' }}</h1>
        </header>
        @if ($document)
            <h2>{{ $user->name }}</h2>
            <img id="identity-image" src="{{ route('admin.registrations.document', $user) }}" alt="আবেদনকারীর দাখিলকৃত পরিচয়পত্র">
            <p role="alert" id="image-error" hidden>নথি লোড হয়নি। আবার চেষ্টা করতে পৃষ্ঠাটি রিফ্রেশ করুন।</p>
        @else
            @include('admin.registrations.summary')
        @endif
        <footer>গোপনীয় · অভ্যন্তরীণ ব্যবহার · কর্মী #{{ auth()->id() }} · {{ now()->format('d-m-Y H:i T') }}</footer>
    </main>
</body>
</html>
