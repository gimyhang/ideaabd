{{--
    Weekly "keep a copy on your own computer" reminder (admins only: backups hold every customer's data).
    Shown on admin pages when no backup has been downloaded for config('backup.download_reminder_days') days.
    A browser cannot save a file without a click, so it asks: "Download" saves the newest backup (and resets the
    count on the server), "Later" hides it for a day on this computer.
--}}
@php
    $bkUser = auth()->user();
    $bkDue = null;
    if ($bkUser && $bkUser->isAdmin() && \Illuminate\Support\Facades\Route::has('admin.backup.download') && !request()->routeIs('admin.backup.download')) {
        try { $bkDue = app(\App\Services\Backup\BackupService::class)->downloadReminder(); } catch (\Throwable) { $bkDue = null; }
    }
@endphp
@if ($bkDue)
    <div class="bkr {{ request()->routeIs('admin.dashboard') ? '' : 'is-slim' }}" id="backupReminder" role="dialog" aria-labelledby="bkrTitle" aria-describedby="bkrText" hidden data-file="{{ $bkDue['file'] }}">
        <div class="bkr-ic"><i class="fa-solid fa-cloud-arrow-down"></i></div>
        <div class="bkr-body">
            <b id="bkrTitle">ব্যাকআপের কপি আপনার কম্পিউটারে রাখুন</b>
            <p id="bkrText">
                @if ($bkDue['days'] === null)
                    এখনো কোনো ব্যাকআপ ডাউনলোড করা হয়নি।
                @else
                    শেষ ডাউনলোডের পর {{ $bkDue['days'] }} দিন পেরিয়ে গেছে।
                @endif
                সার্ভারে সমস্যা হলেও যেন তথ্য হারিয়ে না যায়, প্রতি {{ $bkDue['every'] }} দিনে একবার সর্বশেষ ব্যাকআপ ডাউনলোড করে রাখুন।
            </p>
            <small><i class="fa-solid fa-file-zipper"></i> {{ $bkDue['file'] }} · {{ $bkDue['size'] }} · {{ \App\Support\Bn::text(\Illuminate\Support\Carbon::createFromTimestamp($bkDue['created'])->locale('bn')->diffForHumans()) }}</small>
            <div class="bkr-acts">
                <a href="{{ route('admin.backup.download', $bkDue['file']) }}" class="bkr-btn is-go" data-bkr="download"><i class="fa-solid fa-download"></i> এখন ডাউনলোড করুন</a>
                <button type="button" class="bkr-btn is-later" data-bkr="later"><i class="fa-regular fa-clock"></i> পরে মনে করিয়ে দিন</button>
            </div>
        </div>
        <button type="button" class="bkr-x" data-bkr="later" aria-label="পরে"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <style>
        .bkr { position: relative; display: flex; gap: 14px; margin: 0 0 20px; padding: 14px 18px 14px 16px;
            border-radius: 18px; background: linear-gradient(160deg, #ffffff, #eef2ff); color: #0f172a; border: 1px solid rgba(79, 70, 229, .18);
            box-shadow: 0 5px 0 #c7d2fe, 0 22px 44px -18px rgba(30, 27, 75, .55); animation: bkrIn .35s cubic-bezier(.2, .8, .2, 1) both; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .bkr { background: linear-gradient(160deg, #1c2738, #1c2649); color: #dae2ec; }
        .bkr[hidden] { display: none; }
        @keyframes bkrIn { from { transform: translateY(18px); opacity: 0; } }
        .bkr-ic { flex: none; width: 46px; height: 46px; border-radius: 14px; display: grid; place-items: center; color: #fff; font-size: 20px;
            background: linear-gradient(180deg, #4f46e5, #4f46e5); box-shadow: 0 4px 0 #312e81, inset 0 1px 0 rgba(255, 255, 255, .35); }
        .bkr-body b { display: block; font-size: 14.5px; font-weight: 800; margin-bottom: 3px; padding-right: 18px; }
        .bkr-body p { font-size: 12.8px; color: #475569; margin: 0 0 6px; line-height: 1.5; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .bkr-body p { color: #becbdd; }
        .bkr-body small { display: block; font-size: 12px; color: #55637a; margin-bottom: 10px; word-break: break-all; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .bkr-body small { color: #b6c6da; }
        .bkr-acts { display: flex; flex-wrap: wrap; gap: 8px; }
        .bkr-btn { display: inline-flex; align-items: center; gap: 7px; height: 36px; padding: 0 14px; border-radius: 10px; border: 0; font-size: 13px; font-weight: 700;
            color: #fff; text-decoration: none; cursor: pointer; transition: transform .12s, box-shadow .12s, filter .12s; text-shadow: 0 1px 0 rgba(0, 0, 0, .15); }
        .bkr-btn.is-go { background: linear-gradient(180deg, #34d399, #059669); box-shadow: 0 3px 0 #065f46, 0 8px 16px -8px rgba(5, 150, 105, .8); }
        .bkr-btn.is-later { background: linear-gradient(180deg, #94a3b8, #475569); box-shadow: 0 3px 0 #1e293b; }
        .bkr-btn:hover { color: #fff; transform: translateY(-1px); filter: brightness(1.07); }
        .bkr-btn:active { transform: translateY(3px); box-shadow: none; }
        .bkr-x { position: absolute; top: 8px; right: 8px; width: 28px; height: 28px; border: 0; border-radius: 8px; background: transparent; color: #55637a; }
/*dm*/ :where(.dark-mode body, body.dark-mode) .bkr-x { color: #b6c6da; }
        .bkr-x:hover { background: rgba(15, 23, 42, .06); }
        body.dark-mode .bkr { background: linear-gradient(160deg, #111a2c, #1e1b4b); color: #e2e8f0; border-color: rgba(129, 140, 248, .25); box-shadow: 0 5px 0 #0b1222, 0 22px 44px -18px rgba(0, 0, 0, .8); }
        body.dark-mode .bkr-body p, body.dark-mode .bkr-body small, body.dark-mode .bkr-x { color: #a5b4cf; }
        .bkr.is-slim { padding: 7px 42px 9px 12px; gap: 10px; align-items: center; margin-bottom: 14px; border-radius: 12px; box-shadow: 0 3px 0 #c7d2fe; }
        .bkr.is-slim .bkr-ic, .bkr.is-slim p, .bkr.is-slim small, .bkr.is-slim .is-later { display: none; }
        .bkr.is-slim .bkr-body { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; } .bkr.is-slim .bkr-body b { margin: 0; padding: 0; font-size: 13px; } .bkr.is-slim .bkr-btn { height: 32px; font-size: 12.5px; }
        @media (prefers-reduced-motion: reduce) { .bkr { animation: none; } .bkr-btn { transition: none; } }
        @media print { .bkr { display: none !important; } }
    </style>
    <script>
        (function () {
            var box = document.getElementById('backupReminder');
            if (!box) return;
            var KEY = 'ideaabd.backupReminder.snoozeUntil';
            var until = 0;
            try { until = parseInt(localStorage.getItem(KEY) || '0', 10) || 0; } catch (e) {}
            if (Date.now() < until) return;
            // in the page, above its content: it must never cover a button
            var page = document.querySelector('.adm-content');
            if (page) page.prepend(box);
            box.hidden = false;
            box.addEventListener('click', function (e) {
                var b = e.target.closest('[data-bkr]');
                if (!b) return;
                if (b.dataset.bkr === 'later') {
                    try { localStorage.setItem(KEY, String(Date.now() + 24 * 3600 * 1000)); } catch (err) {}
                    box.hidden = true;
                } else {
                    // the download starts and the server resets the 7-day count; the note can go
                    setTimeout(function () { box.hidden = true; }, 400);
                }
            });
        })();
    </script>
@endif
