<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    @unless($failed)<meta http-equiv="refresh" content="8">@endunless
    <title>ডাটাবেস আপডেট</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; box-sizing: border-box; background: #eef2f7; color: #1e293b; font: 16px/1.7 "Hind Siliguri", "Noto Sans Bengali", sans-serif; }
        main { max-width: 520px; width: 100%; padding: 28px; box-sizing: border-box; background: #fff; border-radius: 16px; box-shadow: 0 6px 0 #d5dde8, 0 18px 40px rgba(15, 23, 42, .12); }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p { margin: 0 0 16px; color: #475569; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; padding: 12px; background: #f8fafc; border-radius: 10px; font-size: 13px; }
        a { display: inline-block; padding: 9px 20px; border-radius: 10px; background: #2563eb; color: #fff; font-weight: 600; text-decoration: none; box-shadow: 0 4px 0 #1e40af; }
        a:active { transform: translateY(3px); box-shadow: 0 1px 0 #1e40af; }
    </style>
</head>
<body>
<main>
    @if($failed)
        <h1>ডাটাবেস আপডেট শেষ হয়নি</h1>
        <p>নতুন কোডের জন্য দরকারি টেবিল এখনো তৈরি হয়নি, তাই এই পাতাটি খোলা যাচ্ছে না। ড্যাশবোর্ড থেকে “ডাটাবেস আপডেট” আবার চাপুন। কারণ:</p>
        <pre>{{ \Illuminate\Support\Str::limit($failed, 600) }}</pre>
        <a href="{{ url('/admin/dashboard') }}">ড্যাশবোর্ড</a>
    @else
        <h1>ডাটাবেস আপডেট চলছে</h1>
        <p>সাইটে নতুন সংস্করণ বসেছে, তার টেবিলগুলো তৈরি হচ্ছে। পাতাটি নিজে থেকে আবার খুলবে; বড় টেবিলে কয়েক মিনিট লাগতে পারে।</p>
        <a href="{{ request()->fullUrl() }}">এখনই আবার দেখুন</a>
    @endif
</main>
</body>
</html>
