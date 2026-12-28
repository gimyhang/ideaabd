{{-- Offline shelf and reader. The browser keeps this page (public/ebook-sw.js): nothing personal may be printed here. --}}
<!DOCTYPE html>
<html lang="bn" data-theme="light">
<head>
    @include('ebook::frontend.partials.reader-head')
    <title>অফলাইন তাক | আইডিয়া প্রকাশন</title>
</head>
<body class="shelf-page">
    <div id="shelfView">
        <header class="shelf-head">
            <h1>অফলাইন তাক</h1>
            <span class="shelf-net" id="shelfNet" role="status"></span>
            <nav>
                <a class="rk-btn" href="{{ route('my-account', ['tab' => 'digitalServices'], false) }}" data-online-only><i class="fa-solid fa-user" aria-hidden="true"></i> আমার সব ই-বুক</a>
                <a class="rk-btn" href="{{ route('ebook.index', [], false) }}" data-online-only><i class="fa-solid fa-store" aria-hidden="true"></i> ই-বুক স্টোর</a>
            </nav>
        </header>
        <main>
            <div class="shelf-msg" id="shelfMsg" role="status" hidden></div>
            <div class="shelf-grid" id="shelfGrid"></div>
            <div class="shelf-empty" id="shelfEmpty" hidden>
                <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                <h2>এই ডিভাইসে কোনো বই রাখা নেই</h2>
                <p>ইন্টারনেট থাকা অবস্থায় “আমার সব ই-বুক” খুলে বইয়ের পাশে “অফলাইনে রাখুন” চাপুন।</p>
                <a class="rk-btn rk-btn--pri" href="{{ route('my-account', ['tab' => 'digitalServices'], false) }}" data-online-only>আমার সব ই-বুক</a>
            </div>
            <ul class="shelf-tips" id="shelfTips" hidden>
                <li>নেট না থাকলেও এই ঠিকানা খুলবে। ব্রাউজারের মেনু থেকে “হোম স্ক্রিনে যোগ করুন” চাপলে আইকন পাবেন।</li>
                <li>মেয়াদ শেষ হওয়ার আগে একবার নেটে যুক্ত হয়ে পাতাটি খুললেই মেয়াদ বাড়ে।</li>
                <li>লগআউট করলে এই ডিভাইস থেকে বইগুলো মুছে যায়।</li>
            </ul>
        </main>
    </div>
    <div id="readerView" hidden>
        @include('ebook::frontend.partials.reader-ui', ['ebook' => null])
    </div>
    @include('ebook::frontend.partials.reader-scripts', ['kinds' => ['epub', 'pdf']])
</body>
</html>
