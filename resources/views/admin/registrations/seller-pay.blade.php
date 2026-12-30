@extends('layouts.admin')

@section('title', $seller->name . ' — বেতন ও কমিশন')
@section('heading', 'বেতন ও কমিশন')

@section('content')
    @php
        use App\Models\SellerPayPlan;
        use App\Models\SellerPayout;
        use App\Support\Bn;
        $tk = fn ($v) => Bn::tk($v);
        $photo = $seller->avatar ?: ($seller->reg_data['avatar'] ?? null);
        $photo = is_string($photo) && $photo !== '' ? (str_starts_with($photo, 'http') ? $photo : asset('storage/' . ltrim($photo, '/'))) : null;
        $plan = $history ? reset($history)['plan'] : null;
        $rate = fn ($v) => rtrim(rtrim(Bn::latin(number_format((float) $v, 2)), '0'), '.');
    @endphp
    <link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">
    @if($seller->trashed())<div class="alert alert-warning" data-keep>এই সেলারের অ্যাকাউন্ট মুছে ফেলা হয়েছে। হিসাব আগের মতোই আছে, বাকি পাওনা এখান থেকে দেওয়া যাবে।</div>@endif

    <section class="s3d-card sp-who" style="--c:#4f46e5">
        <div class="d-flex flex-wrap align-items-center gap-3">
            @if($photo)<img src="{{ $photo }}" alt="" width="64" height="64" class="rounded-circle" style="object-fit: cover">
            @else<span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold fs-4" style="width:64px;height:64px;background:#e0e7ff;color:#3730a3" aria-hidden="true">{{ mb_substr($seller->name, 0, 1) }}</span>@endif
            <div class="flex-grow-1" style="min-width: 200px">
                <h2 class="h5 fw-bold mb-1">{{ $seller->name }}</h2>
                <div class="small">@if($seller->phone)<a href="tel:{{ $seller->phone }}">{{ $seller->phone }}</a>@endif
                    @if($plan) · {{ SellerPayPlan::PAY_TYPES[$plan->pay_type] ?? '' }}@if($plan->hasSalary()) · মাসে {{ $tk($plan->monthly_salary) }}@endif @if($plan->hasCommission()) · {{ Bn::digits($rate($plan->commission_percent)) }}% {{ SellerPayPlan::BASES[$plan->commission_base] ?? '' }}@endif
                    @endif</div>
                <div class="small">
                    @if($account['number'] ?? null)টাকা পাঠানোর অ্যাকাউন্ট: <b>{{ \App\Support\Bn::text(SellerPayout::METHODS[$account['method'] ?? ''] ?? '') }} {{ \App\Support\Bn::text($account['number']) }}</b>@if($account['name'] ?? null) ({{ \App\Support\Bn::text($account['name']) }})@endif <span class="badge bg-success">যাচাই করা</span>
                    @else<span class="text-danger">যাচাই করা পেমেন্ট অ্যাকাউন্ট নেই। টাকা পাঠানোর আগে নম্বর মিলিয়ে নিন।</span>@endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="s3d-btn s3d-btn--sm s3d-btn--blue" href="{{ route('admin.seller-ledger.show', [$seller, 'month' => $month]) }}">আয়-ব্যয়</a>
                @if(!$seller->trashed())
                    <a class="s3d-btn s3d-btn--sm s3d-btn--slate" href="{{ route('subadmin.dashboard', ['seller_id' => $seller->id]) }}">ড্যাশবোর্ড</a>
                    <a class="s3d-btn s3d-btn--sm s3d-btn--slate" href="{{ route('admin.registrations.show', $seller) }}">প্রোফাইল ও বেতনের শর্ত</a>
                @endif
                <a class="s3d-btn s3d-btn--sm s3d-btn--slate" href="{{ route('admin.seller-ledger.index') }}">সব সেলার</a>
            </div>
        </div>
        <div class="s3d-stats mt-3">
            <div class="s3d-stat s3d-stat--violet"><small>মোট পাওনা (সব মাস)</small><b>{{ \App\Support\Bn::text($tk(array_sum(array_column($history, 'due')))) }}</b></div>
            <div class="s3d-stat s3d-stat--amber"><small>সেলারের হাতে নগদ</small><b>{{ $tk($cash) }}</b></div>
            @if($main)
                <div class="s3d-stat"><small>ক্রেতার কাছ থেকে আদায়</small><b>{{ $tk($main['received']) }}</b></div>
                <div class="s3d-stat s3d-stat--green"><small>মূল হিসাবে যোগ হয়েছে</small><b>{{ $tk($main['office']) }}</b></div>
                <div class="s3d-stat s3d-stat--rose"><small>যাচাই বাকি, মূল হিসাবে নেই</small><b>{{ $tk($main['waiting']) }}</b></div>
            @endif
        </div>
        @if($cash > 0)<p class="small mb-0 mt-2">সেলারের হাতে {{ $tk($cash) }} নগদ আছে। টাকা দেওয়ার আগে জমা নিন, তাহলে <a href="{{ route('admin.seller-ledger.show', [$seller, 'month' => now()->format('Y-m')]) }}">আয়-ব্যয় পাতায়</a> অনুমোদন দিলেই মূল হিসাবে যোগ হবে।</p>@endif
        @if($asEmployee->isNotEmpty())<p class="small mb-0 mt-2 text-danger fw-semibold">এই ব্যক্তি কর্মচারীর তালিকাতেও আছেন ({{ $asEmployee->pluck('name')->implode(', ') }})। এক মাসের বেতন দুই জায়গা থেকে দেবেন না।</p>@endif
    </section>

    @if(session('new_receipt'))<p><a class="s3d-btn s3d-btn--green" target="_blank" rel="noopener" href="{{ route('admin.registrations.receipt', [$seller, session('new_receipt')]) }}">নতুন রসিদ খুলুন ও প্রিন্ট করুন</a></p>@endif

    @include('partials.seller-pay', ['admin' => true])
@endsection
