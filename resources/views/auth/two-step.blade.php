<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>লগইনের দ্বিতীয় ধাপ</title>
    <style>
        @font-face { font-family: 'Kalpurush'; src: url('{{ asset('fonts/kalpurush/kalpurush.woff2') }}') format('woff2'); font-display: swap; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1rem; background: #eef3f8; color: #1b2a3a; font: 1.05rem/1.6 Kalpurush, sans-serif; }
        main { width: 100%; max-width: 400px; padding: 1.75rem; border: 1px solid #d5dfe9; border-radius: 16px; background: #fff; box-shadow: 0 4px 0 #d5dfe9; }
        h1 { margin: 0 0 .25rem; font-size: 1.45rem; } p { margin: 0 0 1rem; color: #4b5c6e; }
        label { display: block; font-weight: 700; }
        input[name=code] { width: 100%; margin: .35rem 0 .9rem; padding: .6rem .8rem; border: 1.5px solid #9db0c4; border-radius: 10px; font: 1.5rem/1.4 Consolas, monospace; letter-spacing: .25em; text-align: center; }
        .trust { display: flex; gap: .5rem; align-items: center; font-weight: 400; margin-bottom: 1.1rem; min-height: 32px; } .trust input { width: 20px; height: 20px; }
        button { width: 100%; min-height: 48px; border: 0; border-radius: 10px; font: 700 1.05rem Kalpurush, sans-serif; cursor: pointer; background: #0b5cad; color: #fff; box-shadow: 0 3px 0 #073a6e; }
        button:active { transform: translateY(2px); box-shadow: 0 1px 0 #073a6e; }
        button.plain { margin-top: .9rem; background: #fff; color: #1b2a3a; border: 1px solid #c3cedb; box-shadow: 0 3px 0 #c3cedb; }
        .bad { padding: .6rem .8rem; border-radius: 10px; background: #fdecee; color: #8f1a29; }
        :focus-visible { outline: 3px solid #2f86d8; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>লগইনের দ্বিতীয় ধাপ</h1>
    <p>ফোনের অথেন্টিকেটর অ্যাপে দেখানো ৬ সংখ্যার কোডটি লিখুন।</p>
    @error('code')<p class="bad" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('two-step.check') }}">
        @csrf
        <label for="code">কোড</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus>
        <label class="trust"><input type="checkbox" name="trust" value="1"> এই ডিভাইসে ৩০ দিন আর জিজ্ঞেস করবেন না</label>
        <button type="submit">ঢুকুন</button>
    </form>
    <p style="margin: 1rem 0 0">ফোন হাতে না থাকলে কোডের ঘরে একটি বাড়তি কোড লিখুন।</p>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="plain" type="submit">লগআউট</button></form>
</main>
</body>
</html>
