{{-- The second step at login: switch on, save the key in a phone app, switch off --}}
@php
    $twoStepOn = \App\Support\TwoStep::on($user);
    $newKey = $twoStepOn ? null : session('two_step_new');
    $ready = \App\Support\SchemaCache::hasColumn('users', 'two_step_at');
@endphp
<div class="p-3 rounded-3 border mb-4" id="twoStepBox">
    <h6 class="fw-bold mb-1">দুই ধাপে লগইন
        <span class="badge {{ $twoStepOn ? 'bg-success' : 'bg-secondary' }} ms-1">{{ $twoStepOn ? 'চালু' : 'বন্ধ' }}</span>
    </h6>
    <p class="text-muted small mb-3">পাসওয়ার্ডের পরে ফোনের অ্যাপ (যেমন Google Authenticator) থেকে একটি কোড লাগবে। কেউ পাসওয়ার্ড জেনে গেলেও ঢুকতে পারবে না।</p>
    @if ($codes = session('two_step_codes'))
        <div class="alert alert-warning">
            <strong>বাড়তি কোড: এখনই লিখে রাখুন, আর দেখানো হবে না।</strong>
            <p class="small mb-2">ফোন হারালে এগুলোর একটি দিয়ে ঢুকতে পারবেন। প্রতিটি একবার কাজ করে।</p>
            <div class="row row-cols-2 row-cols-md-4 g-2 font-monospace">@foreach ($codes as $c)<div class="col">{{ $c }}</div>@endforeach</div>
        </div>
    @endif
    @if (!$ready)
        <p class="small mb-0">ডাটাবেস আপডেট হলে এটি চালু করা যাবে।</p>
    @elseif ($twoStepOn)
        <form method="POST" action="{{ route('admin.profile.two-step.off') }}" class="d-flex flex-wrap gap-2 align-items-end">
            @csrf
            <div><label class="form-label small" for="twoStepOffPw">এখনকার পাসওয়ার্ড</label><input id="twoStepOffPw" type="password" name="password" class="form-control" autocomplete="current-password" required></div>
            <button class="btn btn-outline-danger" type="submit">বন্ধ করুন</button>
        </form>
    @elseif ($newKey)
        <div class="d-flex flex-wrap gap-4 align-items-start">
            <div class="bg-white p-2 border rounded-3">{!! \App\Http\Controllers\Auth\TwoStepController::qr(\App\Support\TwoStep::uri($user, $newKey)) !!}</div>
            <form method="POST" action="{{ route('admin.profile.two-step.confirm') }}" style="max-width: 320px">
                @csrf
                <p class="small">১. অ্যাপে QR কোডটি স্ক্যান করুন, অথবা এই চাবিটি লিখুন:<br><code class="user-select-all">{{ trim(chunk_split($newKey, 4, ' ')) }}</code></p>
                <label class="form-label small" for="twoStepCode">২. অ্যাপে দেখানো ৬ সংখ্যার কোড</label>
                <input id="twoStepCode" name="code" class="form-control mb-3" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
                <button class="btn btn-success" type="submit">চালু করুন</button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('admin.profile.two-step.start') }}" class="d-flex flex-wrap gap-2 align-items-end">
            @csrf
            <div><label class="form-label small" for="twoStepOnPw">এখনকার পাসওয়ার্ড</label><input id="twoStepOnPw" type="password" name="password" class="form-control" autocomplete="current-password" required></div>
            <button class="btn btn-primary" type="submit">শুরু করুন</button>
        </form>
    @endif
</div>
