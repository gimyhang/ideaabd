@extends('layouts.admin')
@php
    use App\Support\Bn;
    $qty = fn ($v) => Bn::digits(rtrim(rtrim(number_format(abs((float) $v), 3), '0'), '.'));
    $on = count(array_filter([$f['group'], $f['status']]));
    $to = fn (array $q) => request()->fullUrlWithQuery($q);
    $again = $errors->any() ? old('_form') : null;
    $old = fn (string $form, string $k, $else = '') => $again === $form ? old($k, $else) : $else;
@endphp

@section('title', 'কাঁচামাল')
@section('heading', 'কাঁচামাল')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">ক্রয়</a></li>
    <li class="breadcrumb-item active" aria-current="page">কাঁচামাল</li>
@endsection

@section('actions')
    @if($pickable->isNotEmpty())<button type="button" class="btn btn-success" data-rm-move="out">ব্যবহার লিখুন</button>@endif
    <a href="{{ route('admin.purchases.create', ['type' => 'raw_materials']) }}" class="btn {{ $pickable->isEmpty() ? 'btn-success' : 'btn-light' }}">কাঁচামাল কিনুন</a>
    <div class="dropdown">
        <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">আরও</button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><button type="button" class="dropdown-item" data-rm-mat>নতুন উপকরণ</button></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.index', ['category' => 'raw_materials']) }}">কাঁচামালের বিলগুলো</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item" data-sl-print>তালিকা প্রিন্ট</button></li>
            <li><a class="dropdown-item" href="{{ $to(['export' => 'csv']) }}">CSV ডাউনলোড</a></li>
            <li><button type="button" class="dropdown-item" data-sl-copy-table="#rawTable">তালিকা কপি</button></li>
            <li><hr class="dropdown-divider"></li>
            <li><form action="{{ route('admin.purchases.raw.resync') }}" method="POST" data-confirm="কাঁচামালের সব ক্রয় বিল আবার পড়া হবে। আপনার লেখা ব্যবহার ও মজুদ ঠিক করার এন্ট্রি যেমন আছে তেমনই থাকবে।" data-confirm-title="বিলের সঙ্গে মেলাবেন?">@csrf<button type="submit" class="dropdown-item">বিলের সঙ্গে মেলান</button></form></li>
        </ul>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/supplier-ledger.css') }}?v={{ @filemtime(public_path('css/supplier-ledger.css')) ?: 1 }}">
@endpush

@section('content')
<div class="sl">
    @include('admin.purchases.partials.menu')

    <div class="sl-print-head"><strong>কাঁচামালের মজুদ</strong><span>{{ Bn::date(now()) }}</span></div>

    <div class="sl-sums sl-sums-4">
        <div class="sl-sum"><span>মজুদের মূল্য</span><strong>{{ Bn::tk($sum['value']) }}</strong><small>{{ Bn::num($sum['kinds']) }} রকম উপকরণ</small></div>
        <div class="sl-sum"><span>এ মাসে কেনা</span><strong>{{ Bn::tk($sum['month']['in']) }}</strong><small>সেবার বিল বাদে</small></div>
        <div class="sl-sum"><span>এ মাসে ব্যবহার</span><strong>{{ Bn::tk($sum['month']['out']) }}</strong><small>গড় দরে</small></div>
        <a href="{{ route('admin.purchases.raw.index', ['status' => 'low']) }}" class="sl-sum {{ $sum['low'] + $sum['out'] ? 'is-late' : '' }}"><span>কম বা শেষ</span><strong>{{ Bn::num($sum['low'] + $sum['out']) }}</strong><small>{{ Bn::num($sum['out']) }}টি একদম শেষ</small></a>
    </div>

    <form method="GET" action="{{ route('admin.purchases.raw.index') }}" class="sl-filter no-print" id="slFilter" data-sl-auto>
        <div class="sl-find">
            <input type="search" name="search" class="form-control" value="{{ $f['search'] }}" placeholder="উপকরণ, মাপ বা GSM" aria-label="উপকরণ খুঁজুন">
            <button type="submit" class="btn btn-primary">খুঁজুন</button>
            <button type="button" class="btn btn-light sl-fold" data-bs-toggle="collapse" data-bs-target="#slMore" aria-expanded="false" aria-controls="slMore">ফিল্টার{{ $on ? ' (' . Bn::num($on) . ')' : '' }}</button>
        </div>
        <div class="collapse sl-more" id="slMore">
            <select name="group" class="form-select" aria-label="ধরন">
                <option value="">সব ধরন ({{ Bn::num($counts->sum()) }})</option>
                @foreach($groups as $k => $v)<option value="{{ $k }}" @selected($f['group'] === $k)>{{ $v }} ({{ Bn::num($counts[$k] ?? 0) }})</option>@endforeach
            </select>
            <select name="status" class="form-select" aria-label="অবস্থা">
                @foreach($states as $k => $v)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $v }}</option>@endforeach
            </select>
            @foreach(['sort', 'dir'] as $k)@if($f[$k])<input type="hidden" name="{{ $k }}" value="{{ $f[$k] }}">@endif @endforeach
            @if($on || $f['search'] !== '')<a href="{{ route('admin.purchases.raw.index') }}" class="btn btn-light">সব দেখুন</a>@endif
        </div>
    </form>

    <div class="sl-card">
        @if($rows->isEmpty())
            <p class="sl-empty">{{ $on || $f['search'] !== '' ? 'এই ফিল্টারে কোনো উপকরণ নেই।' : 'এখনো কোনো উপকরণ নেই। কাঁচামালের ক্রয় বিল লিখলে উপকরণ নিজে থেকেই এখানে আসবে।' }}</p>
        @else
            @php
                $now = $f['sort']; $dir = $f['dir'] ?: ($now === 'name' ? 'asc' : 'desc');
                $aria = fn ($k) => $now === $k ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
                $head = fn ($k, $label) => '<a href="' . e($to(['sort' => $k, 'dir' => $now === $k ? ($dir === 'asc' ? 'desc' : 'asc') : ($k === 'name' ? 'asc' : 'desc')])) . '">' . e($label) . ($now === $k ? ($dir === 'asc' ? ' ↑' : ' ↓') : '') . '</a>';
            @endphp
            <table class="sl-table" id="rawTable">
                <thead>
                    <tr>
                        <th aria-sort="{{ $aria('name') }}">{!! $head('name', 'উপকরণ') !!}</th>
                        <th class="n">কেনা</th>
                        <th class="n">ব্যবহার</th>
                        <th class="n" aria-sort="{{ $aria('balance') }}">{!! $head('balance', 'মজুদ') !!}</th>
                        <th class="n">গড় দর</th>
                        <th class="n" aria-sort="{{ $aria('value') }}">{!! $head('value', 'মূল্য') !!}</th>
                        <th aria-sort="{{ $aria('last') }}">{!! $head('last', 'শেষ লেনদেন') !!}</th>
                        <th class="no-print"><span class="visually-hidden">কাজ</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $m)
                        @php $mat = ['id' => $m->id, 'name' => $m->name, 'spec' => $m->spec, 'unit' => $m->unit, 'group' => $m->group, 'reorder_level' => (float) $m->reorder_level ?: '', 'notes' => $m->notes, 'is_active' => $m->is_active]; @endphp
                        <tr>
                            <td class="sl-who">
                                <a href="{{ route('admin.purchases.raw.ledger', $m->id) }}" data-sl-peek="{{ route('admin.purchases.raw.ledger', $m->id) }}" data-title="{{ $m->label() }}">{{ $m->name }}</a>
                                <small>{{ $m->spec ? $m->spec . ', ' : '' }}{{ $m->groupLabel() }}</small>
                            </td>
                            <td class="n" data-label="কেনা">{{ \App\Support\Bn::text($qty($m->t['in_qty'])) }}<small>{{ Bn::tk($m->t['in_amount']) }}</small></td>
                            <td class="n" data-label="ব্যবহার">{{ \App\Support\Bn::text($m->isStocked() ? $qty($m->t['out_qty']) : '—') }}@if($m->t['adj_qty'] != 0)<small>গণনায় {{ \App\Support\Bn::text($m->t['adj_qty'] > 0 ? 'বেশি' : 'কম') }} {{ \App\Support\Bn::text($qty($m->t['adj_qty'])) }}</small>@endif</td>
                            <td class="n sl-due" data-label="মজুদ">
                                @if($m->state === 'service')<small>মজুদ হয় না</small>
                                @elseif($m->t['balance'] < 0)<span class="is-late">−{{ \App\Support\Bn::text($qty($m->t['balance'])) }} {{ $m->unit }}</span><small class="is-late">কেনার চেয়ে বেশি ব্যবহার লেখা</small>
                                @elseif($m->state === 'new')<small>কিছু লেখা হয়নি</small>
                                @else{{ \App\Support\Bn::text($qty($m->t['balance'])) }} {{ $m->unit }}@if($m->state !== 'in')<small class="is-late">{{ \App\Support\Bn::text($m->state === 'out' ? 'শেষ' : 'কম, ' . $qty($m->reorder_level) . '-এ নেমেছে') }}</small>@endif
                                @endif
                            </td>
                            <td class="n" data-label="গড় দর">{{ Bn::tk($m->t['avg_cost']) }}</td>
                            <td class="n" data-label="মূল্য">{{ $m->isStocked() ? Bn::tk($m->t['value']) : '—' }}</td>
                            <td data-label="শেষ লেনদেন">{{ $m->t['last_at'] ? Bn::date($m->t['last_at']) : '—' }}</td>
                            <td class="sl-act no-print">
                                @if($m->isStocked() && $m->is_active && $m->t['balance'] > 0)<button type="button" class="btn btn-outline-success btn-sm" data-rm-move="out" data-id="{{ $m->id }}" aria-label="{{ $m->name }}: ব্যবহার লিখুন">ব্যবহার</button>@endif
                                <span class="dropdown">
                                    <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ $m->name }}: আরও কাজ">আরও</button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><button type="button" class="dropdown-item" data-sl-peek="{{ route('admin.purchases.raw.ledger', $m->id) }}" data-title="{{ $m->label() }}">লেনদেনের খাতা</button></li>
                                        @if($m->isStocked() && $m->is_active)
                                            <li><button type="button" class="dropdown-item" data-rm-move="adjust" data-id="{{ $m->id }}">গুনে মজুদ ঠিক করুন</button></li>
                                            <li><button type="button" class="dropdown-item" data-rm-move="opening" data-id="{{ $m->id }}">শুরুর মজুদ লিখুন</button></li>
                                        @endif
                                        <li><button type="button" class="dropdown-item" data-rm-mat='@json($mat, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>নাম, মাপ ও সীমা সংশোধন</button></li>
                                    </ul>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>মোট {{ Bn::num($rows->count()) }}টি</th>
                        <td class="n" data-label="কেনা">{{ Bn::tk($rows->sum(fn ($m) => $m->t['in_amount'])) }}</td>
                        <td class="n" data-label="ব্যবহার">{{ Bn::tk($rows->sum(fn ($m) => $m->t['out_amount'])) }}</td>
                        <td class="sl-blank"></td><td class="sl-blank"></td>
                        <td class="n" data-label="মূল্য">{{ Bn::tk($rows->sum(fn ($m) => $m->isStocked() ? $m->t['value'] : 0)) }}</td>
                        <td class="sl-blank"></td><td class="sl-blank no-print"></td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>

    <div class="sl-pair no-print">
        <details class="sl-box">
            <summary>গত ৬ মাসের কেনা ও ব্যবহার</summary>
            <table class="sl-table sl-plain">
                <thead><tr><th>মাস</th><th class="n">কেনা</th><th class="n">ব্যবহার</th></tr></thead>
                <tbody>@foreach($months as $ym => $v)<tr><td>{{ preg_replace('/^\S+\s/u', '', Bn::date($ym . '-01')) }}</td><td class="n">{{ Bn::tk($v['in']) }}</td><td class="n">{{ Bn::tk($v['out']) }}</td></tr>@endforeach</tbody>
            </table>
            @if($sum['services'] > 0)<p class="sl-hint">ছাপা, মজুরি ও অন্য সেবার বিল, শুরু থেকে: {{ Bn::tk($sum['services']) }}</p>@endif
        </details>
        <details class="sl-box">
            <summary>সর্বশেষ লেনদেন</summary>
            @if($recent->isEmpty())<p class="sl-hint">এখনো কিছু লেখা হয়নি।</p>@else
            <table class="sl-table sl-plain">
                <tbody>@foreach($recent as $v)
                    <tr>
                        <td>{{ $v->material?->name }}<small>{{ Bn::date($v->moved_at) }}, {{ \App\Models\RawMaterialMove::TYPES[$v->type] ?? '' }}{{ ($what = $v->purchase?->purchase_no ?? $v->book?->title ?? $v->job) ? ': ' . $what : '' }}</small></td>
                        <td class="n">{{ $v->signedQty() < 0 ? '−' : '+' }}{{ \App\Support\Bn::text($qty($v->qty)) }} {{ $v->material?->unit }}</td>
                    </tr>
                @endforeach</tbody>
            </table>@endif
        </details>
    </div>
</div>

{{-- use, count, opening stock --}}
<div class="modal fade" id="rmMove" tabindex="-1" aria-labelledby="rmMoveTitle" aria-hidden="true" @if($again === 'move') data-again @endif>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content sl-modal" method="POST" action="{{ route('admin.purchases.raw.moves.store') }}">
            @csrf
            <input type="hidden" name="_form" value="move">
            <input type="hidden" name="submit_key" value="{{ Str::uuid() }}">
            <div class="modal-header"><h2 class="modal-title" id="rmMoveTitle">ব্যবহার লিখুন</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                @if($again === 'move')<p class="sl-error" role="alert">{{ $errors->first() }}</p>@endif
                <label class="form-label" for="rmMat">উপকরণ</label>
                <select name="raw_material_id" id="rmMat" class="form-select" required>
                    <option value="">বেছে নিন</option>
                    @foreach($pickable as $m)<option value="{{ $m->id }}" data-left="{{ $m->t['balance'] }}" data-avg="{{ $m->t['avg_cost'] }}" data-unit="{{ $m->unit }}" @selected((string) $old('move', 'raw_material_id') === (string) $m->id)>{{ $m->label() }}</option>@endforeach
                </select>
                <p class="sl-hint" data-rm-left aria-live="polite"></p>
                <div class="sl-seg" role="group" aria-label="কী লিখছেন">
                    @foreach(['out' => 'ব্যবহার', 'adjust' => 'গুনে ঠিক করা', 'opening' => 'শুরুর মজুদ'] as $k => $v)<input type="radio" class="btn-check" name="type" value="{{ $k }}" id="rmT{{ $k }}" @checked($old('move', 'type', 'out') === $k)><label class="btn btn-light" for="rmT{{ $k }}">{{ $v }}</label>@endforeach
                </div>
                <div class="sl-seg" role="group" aria-label="কম না বেশি" data-rm-for="adjust">
                    @foreach(['minus' => 'কম পাওয়া গেছে বা নষ্ট', 'plus' => 'বেশি পাওয়া গেছে'] as $k => $v)<input type="radio" class="btn-check" name="direction" value="{{ $k }}" id="rmD{{ $k }}" @checked($old('move', 'direction', 'minus') === $k)><label class="btn btn-light" for="rmD{{ $k }}">{{ $v }}</label>@endforeach
                </div>
                <div class="sl-two">
                    <div><label class="form-label" for="rmQty">পরিমাণ <span data-rm-unit></span></label><input type="number" name="qty" id="rmQty" step="any" min="0.001" inputmode="decimal" class="form-control" required value="{{ $old('move', 'qty') }}"></div>
                    <div><label class="form-label" for="rmDate">তারিখ</label><input type="date" name="moved_at" id="rmDate" class="form-control" required max="{{ now()->toDateString() }}" value="{{ $old('move', 'moved_at', now()->toDateString()) }}"></div>
                </div>
                <p class="sl-hint" data-rm-after aria-live="polite"></p>
                <div data-rm-for="rate"><label class="form-label" for="rmRate">প্রতি এককের দর</label><input type="number" name="unit_cost" id="rmRate" step="0.01" min="0" inputmode="decimal" class="form-control" placeholder="খালি রাখলে গড় দর" value="{{ $old('move', 'unit_cost') }}"></div>
                <div data-rm-for="out"><label class="form-label" for="rmJob">কোন বই বা কাজে</label><input type="text" name="job" id="rmJob" class="form-control" list="rmBooks" maxlength="250" value="{{ $old('move', 'job') }}"></div>
                <label class="form-label" for="rmNote">নোট</label><input type="text" name="note" id="rmNote" class="form-control" maxlength="500" value="{{ $old('move', 'note') }}">
                <datalist id="rmBooks">@foreach($books as $b)<option value="{{ $b }}"></option>@endforeach</datalist>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-success">লিখে রাখুন</button></div>
        </form>
    </div>
</div>

{{-- a new material, or correcting one --}}
<div class="modal fade" id="rmMatBox" tabindex="-1" aria-labelledby="rmMatTitle" aria-hidden="true" data-store="{{ route('admin.purchases.raw.store') }}" data-update="{{ route('admin.purchases.raw.update', '__ID__') }}" @if($again === 'mat') data-again="{{ json_encode(collect(old())->except(['_token', 'submit_key'])) }}" @endif>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content sl-modal" method="POST" action="{{ route('admin.purchases.raw.store') }}">
            @csrf
            <input type="hidden" name="_form" value="mat"><input type="hidden" name="_id" value=""><input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h2 class="modal-title" id="rmMatTitle">নতুন উপকরণ</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                @if($again === 'mat')<p class="sl-error" role="alert">{{ $errors->first() }}</p>@endif
                <label class="form-label" for="mName">নাম</label><input type="text" name="name" id="mName" class="form-control" maxlength="200" required>
                <label class="form-label" for="mSpec">মাপ বা মান</label><input type="text" name="spec" id="mSpec" class="form-control" maxlength="200" placeholder="যেমন ৮০ গ্রাম, ২৩×৩৬">
                <div class="sl-two">
                    <div><label class="form-label" for="mGroup">ধরন</label><select name="group" id="mGroup" class="form-select">@foreach($groups as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div><label class="form-label" for="mUnit">একক</label><input type="text" name="unit" id="mUnit" class="form-control" list="rmUnits" maxlength="30" required value="রিম"><datalist id="rmUnits">@foreach(\App\Models\RawMaterial::UNITS as $u)<option value="{{ $u }}"></option>@endforeach</datalist></div>
                </div>
                <label class="form-label" for="mLevel">কত নামলে “কম” দেখাবে</label><input type="number" name="reorder_level" id="mLevel" step="any" min="0" inputmode="decimal" class="form-control" placeholder="খালি রাখলে দেখাবে না">
                <details class="sl-extra" data-rm-new><summary>আগে থেকে মজুদ আছে</summary>
                    <div class="sl-two">
                        <div><label class="form-label" for="mOq">পরিমাণ</label><input type="number" name="opening_qty" id="mOq" step="any" min="0" inputmode="decimal" class="form-control"></div>
                        <div><label class="form-label" for="mOr">প্রতি এককের দর</label><input type="number" name="opening_rate" id="mOr" step="0.01" min="0" inputmode="decimal" class="form-control"></div>
                        <div><label class="form-label" for="mOd">কোন তারিখে ছিল</label><input type="date" name="opening_date" id="mOd" class="form-control" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></div>
                    </div>
                </details>
                <label class="form-label" for="mNotes">নোট</label><input type="text" name="notes" id="mNotes" class="form-control" maxlength="1000">
                <div data-rm-edit>
                    <label class="form-check"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked> <span>তালিকায় দেখান</span></label>
                    <p class="sl-hint">নাম বদলালেও পুরোনো নামে লেখা নতুন বিল এই উপকরণেই যোগ হবে।</p>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-success">লিখে রাখুন</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="slPeek" tabindex="-1" aria-labelledby="slPeekTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content sl-modal">
            <div class="modal-header"><h2 class="modal-title" id="slPeekTitle">লেনদেনের খাতা</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body" data-sl-body></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/supplier-ledger.js') }}?v={{ @filemtime(public_path('js/supplier-ledger.js')) ?: 1 }}" defer></script>
    <script src="{{ asset('js/raw-materials.js') }}?v={{ @filemtime(public_path('js/raw-materials.js')) ?: 1 }}" defer></script>
@endpush
