@extends('layouts.app')

@php
    $summary = $summary ?? [];
    $me = auth()->user();
    $signedIn = (bool) $me;
    $type = $summary['type'] ?? 'buyer';
    $typeBn = ['buyer' => 'পাঠক', 'customer' => 'পাঠক', 'author' => 'লেখক', 'seller' => 'বিক্রেতা', 'publisher' => 'প্রকাশক'][$type] ?? 'অ্যাকাউন্ট';

    // The real gate decides (approved AND switched on by an admin), not the status text alone.
    $approved = $me ? $me->isApproved() : (($summary['reg_status'] ?? null) === 'approved' || $type === 'buyer');
    $rejected = $me ? $me->isRejected() : (($summary['reg_status'] ?? null) === 'rejected');
    $state = $approved ? 'ok' : ($rejected ? 'rejected' : 'wait');

    // How much of the profile is filled in, and what is still missing (only portal applicants have more to add).
    $completion = $me && !$approved && in_array(\App\Support\ProfileCompletion::role($me), ['author', 'publisher', 'seller'], true)
        ? \App\Support\ProfileCompletion::of($me) : null;
    $itemBn = ['Photo' => 'ছবি', 'Name' => 'নাম', 'Mobile' => 'মোবাইল যাচাই', 'Email' => 'ইমেইল', 'Address' => 'ঠিকানা ও জেলা',
               'Shop' => 'দোকানের নাম', 'License' => 'ট্রেড লাইসেন্স', 'NID' => 'এনআইডি', 'Bio' => 'পরিচিতি',
               'Payout' => 'পেমেন্ট অ্যাকাউন্ট', 'Publisher' => 'প্রকাশনীর নাম'];

    $rows = array_filter([
        'নাম'      => $summary['name'] ?? $me?->name,
        'মোবাইল'   => $summary['phone'] ?? $me?->phone,
        'ইমেইল'    => $summary['email'] ?? $me?->email,
        'আবেদন'    => $typeBn,
        'তারিখ'    => $summary['created_at'] ?? null,
    ]);
    $title = ['ok' => 'স্বাগতম', 'rejected' => 'আবেদন গ্রহণ করা হয়নি', 'wait' => 'অনুমোদনের অপেক্ষায়'][$state];
@endphp

@section('title', $title)

@push('styles')
<link rel="stylesheet" href="{{ asset('css/auth-modern.css') }}?v={{ @filemtime(public_path('css/auth-modern.css')) ?: 1 }}">
@endpush

@section('content')
<div class="am-wrap">
    <div class="am-card">
        <div class="am-hero {{ $state === 'ok' ? 'is-ok' : 'is-wait' }}">
            <span class="am-badge" aria-hidden="true">
                <i class="fa-solid {{ ['ok' => 'fa-check', 'rejected' => 'fa-circle-exclamation', 'wait' => 'fa-hourglass-half'][$state] }}"></i>
            </span>
            <h1>{{ $title }}</h1>
            <p>
                @if($state === 'ok')
                    আপনার অ্যাকাউন্ট প্রস্তুত।
                @elseif($state === 'rejected')
                    তথ্য ঠিক করে আবার জমা দিন। এডমিন আবার পর্যালোচনা করবেন।
                @else
                    এডমিন আপনার {{ $typeBn }} আবেদন পর্যালোচনা করবেন।
                @endif
            </p>
        </div>

        <div class="am-body">
            @if($me && $rejected && filled($me->rejection_reason))
                <div class="alert alert-danger small mb-3"><b>কারণ:</b> {{ $me->rejection_reason }}</div>
            @endif

            @if($completion)
                <section class="am-progress" aria-label="প্রোফাইল পূরণ">
                    <div class="am-progress-head">
                        <b>প্রোফাইল পূরণ</b>
                        <span>{{ \App\Support\Bn::num($completion['percent']) }}%</span>
                    </div>
                    <div class="am-progress-bar" role="progressbar" aria-valuenow="{{ $completion['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                        <i style="width: {{ $completion['percent'] }}%"></i>
                    </div>
                    @if($completion['missing'])
                        <p class="am-progress-missing">
                            বাকি: {{ collect($completion['missing'])->map(fn ($l) => $itemBn[$l] ?? $l)->implode(' · ') }}
                        </p>
                    @else
                        <p class="am-progress-missing is-done"><i class="fa-solid fa-circle-check"></i> সব তথ্য দেওয়া হয়েছে।</p>
                    @endif
                    <p class="am-progress-note">
                        ১০০% পূরণ করলে অনুমোদন দ্রুত হয়। তবে এডমিন অনুমোদন ও সক্রিয় না করা পর্যন্ত ড্যাশবোর্ড খুলবে না।
                    </p>
                    <a href="{{ route('my-account', ['tab' => 'kyc']) }}" class="am-btn am-btn--primary w-100">
                        {{ $completion['missing'] ? 'বাকি তথ্য পূরণ করুন' : 'তথ্য দেখুন / সংশোধন করুন' }}
                    </a>
                </section>
            @endif

            @if($rows)
                <dl class="am-list">
                    @foreach($rows as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @endif

            @if($state === 'wait')
                <ol class="am-steps">
                    <li><b>তথ্য পূরণ</b><span>ছবি, ঠিকানা, এনআইডি ও দোকানের তথ্য দিন</span></li>
                    <li><b>পর্যালোচনা</b><span>এডমিন আপনার তথ্য যাচাই করবেন</span></li>
                    <li><b>অনুমোদন</b><span>অনুমোদনের পর এসএমএস ও ইমেইল পাবেন</span></li>
                </ol>
            @endif

            <div class="am-actions">
                @if($signedIn && $approved)
                    <a href="{{ route('user.portal') }}" class="am-btn am-btn--primary">ড্যাশবোর্ড</a>
                @elseif(!$signedIn)
                    <a href="{{ route('login') }}" class="am-btn am-btn--primary">লগইন</a>
                @endif
                <a href="{{ route('home') }}" class="am-btn">হোম</a>
                @if($signedIn)
                    <form method="POST" action="{{ route('logout') }}" class="am-inline">@csrf
                        <button type="submit" class="am-btn am-btn--ghost">লগআউট</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
