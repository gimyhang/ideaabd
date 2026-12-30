@extends('layouts.admin')

@section('title', 'হাতে লেখা অর্ডার')
@section('heading', 'হাতে লেখা অর্ডার')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">হাতে লেখা অর্ডার</li>
@endsection

@section('actions')
    @if (Route::has('subadmin.bills.create'))
        <a href="{{ route('subadmin.bills.create') }}" class="btn btn-primary rounded-pill px-3 shadow-xs">
            নতুন বিল
        </a>
    @endif
@endsection

@section('content')

<div class="row g-3 mb-4">
    @foreach ([
        ['label' => 'মোট অর্ডার',  'value' => $summary['count'],   'icon' => 'receipt',           'color' => '#0066cc'],
        ['label' => 'মোট আয়', 'value' => $summary['revenue'], 'icon' => 'sack-dollar',       'color' => '#2a9d8f', 'money' => true],
        ['label' => 'বাকি টাকা',   'value' => $summary['due'],     'icon' => 'clock-rotate-left', 'color' => '#e63946', 'money' => true],
    ] as $tile)
        <div class="col-md-4">
            <div class="kpi bg-white rounded-4 shadow-sm border-0 p-3" style="--bar: {{ $tile['color'] }}">
                <p class="kpi__label small text-muted fw-semibold mb-1">{{ $tile['label'] }}</p>
                <p class="kpi__value fs-4 fw-bold mb-0" style="color: {{ $tile['color'] }}">
                    @if (is_null($tile['value']))
                        <span class="text-muted fs-5">—</span>
                    @elseif (! empty($tile['money']))
                        ৳{{ \App\Support\Bn::text(number_format($tile['value'], 2)) }}
                    @else
                        {{ \App\Support\Bn::text(number_format($tile['value'])) }}
                    @endif
                </p>
                <span class="kpi__icon" style="background: {{ $tile['color'] }}1a; color: {{ $tile['color'] }}">
                    <i class="fa-solid fa-{{ $tile['icon'] }}"></i>
                </span>
            </div>
        </div>
    @endforeach
</div>

@include('admin.partials.filters', [
    'action'      => route('admin.orders'),
    'placeholder' => 'Bill no, customer name or phone...',
    'selects'     => [
        ['name' => 'status', 'label' => 'সব অবস্থা', 'options' => [
            'paid' => 'পরিশোধিত', 'unpaid' => 'বাকি', 'partial' => 'আংশিক',
        ]],
    ],
])

@include('admin.partials.data-table', [
    'rows'      => $bills,
    'empty'     => 'কোনো অর্ডার নেই',
    'emptyHint' => 'সেলার বা দোকানের বিল তৈরি হলে এখানে দেখা যাবে।',
    'emptyIcon' => 'receipt',
    'columns'   => [
        ['key' => 'bill_no',        'label' => 'বিল নম্বর',        'type' => 'strong'],
        ['key' => 'customer_name',  'label' => 'গ্রাহক',        'type' => 'strong', 'sub' => 'customer_phone'],
        ['key' => 'seller.name',    'label' => 'বিক্রেতা',  'type' => 'muted'],
        ['key' => 'payment_method', 'label' => 'পরিশোধের মাধ্যম',  'type' => 'muted'],
        ['key' => 'total',          'label' => 'মোট',           'type' => 'money', 'align' => 'text-end'],
        ['key' => 'payment_status', 'label' => 'অবস্থা',         'type' => 'pill', 'map' => [
            'paid'    => ['পরিশোধিত', 'ok'],
            'pending' => ['বাকি', 'pending'],
            'unpaid'  => ['বাকি', 'pending'],
            'partial' => ['আংশিক', 'info'],
        ]],
        ['key' => 'created_at',     'label' => 'তারিখ',            'type' => 'date'],
    ],
])

@endsection
