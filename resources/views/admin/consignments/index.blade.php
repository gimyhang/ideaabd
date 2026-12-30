@extends('layouts.admin')

@php $tk = fn ($v) => '৳' . \App\Support\Bn::text(number_format((float) $v, abs((float) $v - round((float) $v)) > 0.004 ? 2 : 0)); @endphp

@section('title', 'কনসাইনমেন্ট')
@section('heading', 'কনসাইনমেন্ট')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">কনসাইনমেন্ট</li>
@endsection

@section('actions')
    <a href="{{ route('admin.consignments.create') }}" class="btn btn-dark btn-sm px-3 fw-semibold">নতুন কনসাইনমেন্ট</a>
@endsection

@section('content')
@include('admin.consignments._style')
<div class="container-fluid py-2">
    <section class="cg-card cg-summary">
        <div><div class="lbl">দোকানে থাকা বই</div><div class="val">{{ \App\Support\Bn::text(number_format($totals['left'])) }} কপি</div></div>
        <div><div class="lbl">তার দাম (মুদ্রিত মূল্যে)</div><div class="val">{{ \App\Support\Bn::text($tk($totals['left_value'])) }}</div></div>
        <div><div class="lbl">যে দোকানে আছে</div><div class="val">{{ \App\Support\Bn::text(number_format($totals['parties'])) }}</div></div>
    </section>

    <form class="cg-filter" method="GET" action="{{ route('admin.consignments.index') }}">
        <input type="search" name="search" class="form-control" placeholder="দোকান, ফোন, নম্বর বা বইয়ের নাম" value="{{ $search }}">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="cg-seg">
            @foreach(['open' => 'চলমান', 'closed' => 'শেষ', 'all' => 'সব'] as $k => $l)
                <a href="{{ route('admin.consignments.index', array_filter(['status' => $k, 'search' => $search])) }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }}</a>
            @endforeach
        </div>
    </form>

    <div class="cg-card overflow-hidden">
        <table class="table cg-table">
            <thead>
                <tr>
                    <th>দোকান</th>
                    <th class="text-end d-none d-md-table-cell">পাঠানো</th>
                    <th class="text-end d-none d-md-table-cell">বিক্রি</th>
                    <th class="text-end d-none d-md-table-cell">ফেরত</th>
                    <th class="text-end">দোকানে আছে</th>
                </tr>
            </thead>
            <tbody>
                @forelse($list as $c)
                    @php $s = $c->summary(); @endphp
                    <tr class="cg-row" onclick="if (!event.target.closest('a')) location.href='{{ route('admin.consignments.show', $c) }}'">
                        <td>
                            <a href="{{ route('admin.consignments.show', $c) }}" class="cg-name">{{ $c->party_name }}</a>
                            @if($c->status === 'closed') <span class="cg-pill">শেষ</span> @endif
                            <div class="cg-sub">{{ $c->consignment_no }} · {{ \App\Support\Bn::text($c->sent_date->format('d M Y')) }}{{ $c->party_phone ? ' · ' . $c->party_phone : '' }} · কমিশন {{ \App\Support\Bn::text(rtrim(rtrim(number_format($c->commission_percent, 2), '0'), '.')) }}%</div>
                        </td>
                        <td class="cg-num d-none d-md-table-cell">{{ \App\Support\Bn::text(number_format($s['sent'])) }}</td>
                        <td class="cg-num d-none d-md-table-cell">{{ \App\Support\Bn::text(number_format($s['sold'])) }}</td>
                        <td class="cg-num d-none d-md-table-cell">{{ \App\Support\Bn::text(number_format($s['returned'])) }}</td>
                        <td class="cg-num fw-bold">{{ \App\Support\Bn::text(number_format($s['left'])) }} <span class="cg-sub fw-normal">{{ $tk($s['left_value']) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">কোনো কনসাইনমেন্ট নেই</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
