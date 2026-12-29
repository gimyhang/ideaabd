@extends('layouts.admin')
@section('title', 'কার্যক্রমের খাতা')
@section('heading', 'কার্যক্রমের খাতা')
@section('breadcrumb')<li class="breadcrumb-item active">কার্যক্রমের খাতা</li>@endsection
@section('actions')<a class="btn btn-outline-primary btn-sm" data-no-loading href="{{ route('admin.activity-logs', ['export' => 1] + request()->query()) }}">তালিকা নামান (CSV)</a>@endsection
@section('content')
<section class="adm-card">
    <form class="adm-filter" action="{{ route('admin.activity-logs') }}" method="GET">
        <div class="adm-filter__wide"><label for="lgQ">খুঁজুন</label><input id="lgQ" type="search" name="search" class="form-control" placeholder="কাজ বা আইপি" value="{{ request('search') }}"></div>
        <div><label for="lgWho">কে করেছেন</label><select id="lgWho" name="staff" class="form-select"><option value="">সবাই</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((int) request('staff') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div><label for="lgType">কাজের ধরন</label><select id="lgType" name="action" class="form-select"><option value="">সব</option>@foreach($types as $t)<option value="{{ $t }}" @selected(request('action') === $t)>{{ str_replace('_', ' ', $t) }}</option>@endforeach</select></div>
        <div><label for="lgFrom">কোন তারিখ থেকে</label><input id="lgFrom" type="date" name="from" class="form-control" value="{{ request('from') }}"></div>
        <div><label for="lgTo">কোন তারিখ পর্যন্ত</label><input id="lgTo" type="date" name="to" class="form-control" value="{{ request('to') }}"></div>
        <div class="adm-filter__go"><button class="btn btn-primary">দেখুন</button>@if(request()->hasAny(['search', 'staff', 'action', 'from', 'to']))<a class="btn btn-light border" href="{{ route('admin.activity-logs') }}">সব দেখুন</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table adm-table mb-0 align-middle">
            <thead><tr><th>কে</th><th>ধরন</th><th>কী করেছেন</th><th>আইপি</th><th>কখন</th></tr></thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td><strong>{{ $log->user->name ?? 'সিস্টেম' }}</strong><div class="text-muted small">{{ $log->user->email ?? '' }}</div></td>
                        <td>{{ str_replace('_', ' ', $log->action_type) }}</td>
                        <td>{{ $log->description }}</td>
                        <td>{{ $log->ip_address ?? '—' }}</td>
                        <td class="text-nowrap">@bn($log->created_at->format('d/m/Y')) <span class="text-muted">@bn($log->created_at->format('H:i'))</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">এখানে দেখানোর মতো কিছু নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())<div class="p-3 border-top">{{ $logs->links() }}</div>@endif
</section>
@endsection
