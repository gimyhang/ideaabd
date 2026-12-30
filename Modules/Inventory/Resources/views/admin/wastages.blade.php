@extends('layouts.admin')

@push('styles')
@include('inventory::admin._nav')
@endpush

@section('title', 'নষ্ট বই')
@section('heading', 'নষ্ট বই')
@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">নষ্ট বই</li>
@endsection

@section('actions')
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#wastageModal">নষ্ট লিখুন</button>
@endsection

@section('content')
@include('inventory::admin._tabs')

<div class="card">
    <div class="card-body">
        <form method="GET" class="iv-filter">
            <select name="location_id" class="form-select" aria-label="লোকেশন" onchange="this.form.submit()">
                <option value="">সব লোকেশন</option>
                @foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location_id') == $l->id)>{{ $l->name }}</option>@endforeach
            </select>
            <select name="reason" class="form-select" aria-label="কারণ" onchange="this.form.submit()">
                <option value="">সব কারণ</option>
                @foreach ($reasons as $key => $label)<option value="{{ $key }}" @selected(request('reason') === $key)>{{ $label }}</option>@endforeach
            </select>
            @if (request()->hasAny(['location_id', 'reason']))<a href="{{ route('admin.inventory.wastages') }}" class="btn btn-light btn-sm">মুছুন</a>@endif
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>তারিখ</th><th>বই</th><th>লোকেশন</th><th class="text-end">কপি</th><th>কারণ</th><th>ব্যবস্থা</th><th>কার মাধ্যমে</th></tr></thead>
            <tbody>
                @forelse ($wastages as $w)
                    <tr>
                        <td>{{ $w->created_at?->format('d M Y') }}</td>
                        <td class="fw-semibold">{{ $w->book?->title ?? '—' }}@if ($w->notes)<div class="small text-muted fw-normal">{{ $w->notes }}</div>@endif</td>
                        <td>{{ $w->location?->name }}</td>
                        <td class="text-end fw-bold text-danger">{{ number_format($w->quantity) }}</td>
                        <td>{{ $reasons[$w->reason] ?? $w->reason }}</td>
                        <td>{{ ['disposed' => 'ফেলে দেওয়া', 'returned_to_press' => 'প্রেসে ফেরত', 'repaired' => 'মেরামত করা', 'other' => 'অন্যান্য'][$w->action_taken] ?? $w->action_taken }}</td>
                        <td>{{ $w->reporter?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-5">কোনো রেকর্ড নেই</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($wastages->hasPages())<div class="card-footer">{{ $wastages->links() }}</div>@endif
</div>

<div class="modal fade" id="wastageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.inventory.wastages.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">নষ্ট বই</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ"></button></div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-12">@include('inventory::admin._picker', ['name' => 'book_id', 'label' => 'বই', 'locationSelector' => '#wsLocation'])</div>
                    <div class="col-6"><label class="form-label">লোকেশন</label><select name="location_id" id="wsLocation" class="form-select" required>@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
                    <div class="col-6"><label class="form-label">কপি</label><input type="number" name="quantity" min="1" class="form-control" required></div>
                    <div class="col-6"><label class="form-label">কারণ</label><select name="reason" class="form-select" required>@foreach ($reasons as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                    <div class="col-6">
                        <label class="form-label">ব্যবস্থা</label>
                        <select name="action_taken" class="form-select">@foreach (['disposed' => 'ফেলে দেওয়া', 'returned_to_press' => 'প্রেসে ফেরত', 'repaired' => 'মেরামত করা', 'other' => 'অন্যান্য'] as $a => $al)<option value="{{ $a }}">{{ $al }}</option>@endforeach</select>
                    </div>
                    <div class="col-12"><label class="form-label">নোট</label><input name="notes" class="form-control" maxlength="1000"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button class="btn btn-primary">সংরক্ষণ</button></div>
        </form>
    </div>
</div>
@endsection
