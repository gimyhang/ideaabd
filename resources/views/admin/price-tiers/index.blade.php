@extends('layouts.admin')

@section('title', 'দামের স্তর')
@section('heading', 'দামের স্তর')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.accounting.index') }}">হিসাব</a></li>
    <li class="breadcrumb-item active" aria-current="page">দামের স্তর</li>
@endsection

@section('actions')
    <a href="{{ route('admin.accounting.invoices.create', ['type' => 'invoice']) }}" class="btn btn-dark btn-sm px-3 fw-semibold">নতুন বিল</a>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2" style="max-width: 980px;">
    @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

    <p class="cg-sub mb-3">কে কোন দামে বই পায়, তা এখানে ঠিক করুন। বিল বা চালান তৈরির সময় “দামের স্তর” বাছলে সব বইয়ের লাইনে মুদ্রিত দাম থেকে এই ছাড় বসে যাবে।</p>

    <section class="cg-card mb-3">
        <div class="table-responsive">
            <table class="table cg-table">
                <thead>
                    <tr><th>স্তর</th><th class="cg-num">ছাড়</th><th class="cg-num">কমপক্ষে কপি</th><th class="cg-num">৳৩০০ বইয়ের দাম</th><th class="cg-num">ব্যবহার</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($tiers as $t)
                        @php $u = $used->get($t->id); @endphp
                        <tr>
                            <td>
                                <span class="cg-name">{{ $t->name }}</span>
                                @unless($t->is_active)<span class="cg-pill ms-1">বন্ধ</span>@endunless
                                @if($t->note)<div class="cg-sub">{{ $t->note }}</div>@endif
                            </td>
                            <td class="cg-num fw-semibold">{{ rtrim(rtrim(number_format($t->discount_percent, 2), '0'), '.') }}%</td>
                            <td class="cg-num">{{ $t->min_qty ? number_format($t->min_qty) : '—' }}</td>
                            <td class="cg-num">৳{{ number_format($t->priceFor(300), 2) }}</td>
                            <td class="cg-num">{{ $u ? $u->n . ' বিল · ৳' . number_format((float) $u->total) : '—' }}</td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="collapse" data-bs-target="#tierEdit{{ $t->id }}">সম্পাদনা</button>
                            </td>
                        </tr>
                        <tr class="collapse" id="tierEdit{{ $t->id }}">
                            <td colspan="6" style="background: var(--bs-tertiary-bg)">
                                <form method="POST" action="{{ route('admin.price-tiers.update', $t) }}" class="d-flex flex-wrap gap-2 align-items-end">
                                    @csrf @method('PUT')
                                    @include('admin.price-tiers._fields', ['t' => $t])
                                    <button class="btn btn-dark btn-sm px-3">সংরক্ষণ</button>
                                </form>
                                <form method="POST" action="{{ route('admin.price-tiers.destroy', $t) }}" class="mt-2" onsubmit="return confirm('“{{ $t->name }}” মুছবেন? আগের বিলের দাম বদলাবে না।')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-link btn-sm text-danger p-0">মুছে ফেলুন</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="cg-empty">এখনো কোনো স্তর নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="cg-card">
        <div class="cg-head"><h2 class="cg-section-title">নতুন স্তর</h2></div>
        <form method="POST" action="{{ route('admin.price-tiers.store') }}" class="d-flex flex-wrap gap-2 align-items-end p-3">
            @csrf
            @include('admin.price-tiers._fields', ['t' => null])
            <button class="btn btn-dark btn-sm px-3">যোগ করুন</button>
        </form>
    </section>
</div>
@endsection
