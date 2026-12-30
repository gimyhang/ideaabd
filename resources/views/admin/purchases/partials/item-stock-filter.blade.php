{{-- Filters of the stock list; the list reloads in place (purchases-items.js), without script the form simply submits --}}
@php use App\Support\Bn; $on = count(array_filter([$one ? null : $type, $sf['category_id'], $sf['state'], $sf['sort']])); @endphp
<form method="GET" action="{{ $one ? route('admin.purchases.' . $type) : route('admin.purchases.items.stock') }}" class="sl-filter no-print" id="piStockFilter">
    <div class="sl-find">
        <input type="search" name="q" value="{{ $sf['q'] }}" class="form-control" placeholder="পণ্য, ব্র্যান্ড, SKU বা বারকোড" aria-label="পণ্য খুঁজুন" autocomplete="off">
        <button type="submit" class="btn btn-primary">খুঁজুন</button>
        <button type="button" class="btn btn-light sl-fold" data-bs-toggle="collapse" data-bs-target="#slMore" aria-expanded="false" aria-controls="slMore">ফিল্টার{{ $on ? ' (' . Bn::num($on) . ')' : '' }}</button>
    </div>
    <div class="collapse sl-more" id="slMore">
        @unless($one)
            <select name="type" class="form-select" aria-label="ধরন">
                <option value="">সব ধরন</option>
                @foreach ($types as $k => $label)<option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>@endforeach
            </select>
        @endunless
        <select name="category_id" class="form-select" aria-label="বিভাগ">
            <option value="">সব বিভাগ</option>
            @foreach($types as $k => $label)
                @if(isset($cats[$k]))<optgroup label="{{ $label }}">@foreach($cats[$k] as $c)<option value="{{ $c->id }}" data-type="{{ $k }}" @selected($sf['category_id'] === $c->id)>{{ $c->name }} ({{ Bn::num($counts[$k . '|' . $c->id]->items ?? 0) }})</option>@endforeach</optgroup>@endif
            @endforeach
            <option value="none" @selected($sf['category_id'] === 'none')>বিভাগ দেওয়া নেই</option>
        </select>
        <select name="state" class="form-select" aria-label="মজুদ">@foreach($stockStates as $k => $v)<option value="{{ $k }}" @selected($sf['state'] === $k)>{{ $v }}</option>@endforeach</select>
        <select name="sort" class="form-select" aria-label="সাজান">@foreach($stockSorts as $k => $v)<option value="{{ $k }}" @selected($sf['sort'] === $k)>{{ $v }}</option>@endforeach</select>
        <button type="button" class="btn btn-light" data-pi-reset>সব দেখুন</button>
    </div>
</form>
