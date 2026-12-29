@php $b = fn ($n) => \App\Support\Bn::num($n); @endphp
<div class="offcanvas offcanvas-end sf-drawer" tabindex="-1" id="sfFilters" aria-labelledby="sfFiltersLabel" style="--shop-theme-primary: {{ $look[1] }};">
    <div class="offcanvas-header"><h2 class="h5 m-0" id="sfFiltersLabel">ফিল্টার</h2><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="বন্ধ"></button></div>
    <form action="{{ route($route) }}" method="GET" class="offcanvas-body sf-drawer__body" data-sf-filter data-count="{{ route('products.count', $type) }}">
        @foreach(['q' => $f['q'], 'sort' => $f['sort'] === 'latest' ? '' : $f['sort'], 'view' => $f['view'] === 'rows' ? '' : $f['view'], 'per' => $f['per'] === 24 ? '' : $f['per'], 'warranty' => $f['warranty']] as $k => $v)
            @if((string) $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach

        @if($shop->categories->count() > 1)
        <fieldset><legend>ক্যাটাগরি</legend>
            <select name="category" class="form-select sf-select" aria-label="ক্যাটাগরি"><option value="">সব ক্যাটাগরি</option>
                @foreach($tops as $c)<option value="{{ $c->slug }}" @selected($cat?->id === $c->id)>{{ $c->name }} ({{ $b($c->products_count) }})</option>@foreach($shop->categories->where('parent_id', $c->id)->where('id', '!=', 0) as $x)@if($c->id)<option value="{{ $x->slug }}" @selected($cat?->id === $x->id)>&nbsp;&nbsp;{{ $x->name }} ({{ $b($x->products_count) }})</option>@endif @endforeach @endforeach
            </select>
        </fieldset>
        @elseif($cat)<input type="hidden" name="category" value="{{ $cat->slug }}">@endif

        <fieldset><legend>দাম</legend>
            <div class="sf-price">
                <input type="text" name="min_price" value="{{ $f['min'] === null ? '' : \App\Support\Bn::digits($f['min']) }}" placeholder="{{ $b($facets['min']) }}" inputmode="numeric" maxlength="12" aria-label="সবচেয়ে কম দাম"><span>থেকে</span>
                <input type="text" name="max_price" value="{{ $f['max'] === null ? '' : \App\Support\Bn::digits($f['max']) }}" placeholder="{{ $b($facets['max']) }}" inputmode="numeric" maxlength="12" aria-label="সবচেয়ে বেশি দাম">
            </div>
            @if($facets['steps'])<div class="sf-steps">@foreach($facets['steps'] as [$lo, $hi])<button type="button" data-min="{{ $lo }}" data-max="{{ $hi }}">{{ $lo === null ? '৳' . $b($hi) . ' পর্যন্ত' : ($hi === null ? '৳' . $b($lo) . ' থেকে উপরে' : '৳' . $b($lo) . '–' . $b($hi)) }}</button>@endforeach</div>@endif
        </fieldset>

        @if($facets['packs'])
            <fieldset><legend>মাপ</legend><div class="sf-pills">@foreach($facets['packs'] as $k => $p)<label><input type="checkbox" name="pack[]" value="{{ $k }}" @checked(in_array((string) $k, $f['pack'], true))><span>{{ $p['label'] }} <small>{{ $b($p['n']) }}</small></span></label>@endforeach</div></fieldset>
        @endif
        @if($facets['marks'])
            <fieldset><legend>কেমন পণ্য</legend><div class="sf-pills">@foreach($facets['marks'] as $k => $n)<label><input type="checkbox" name="mark[]" value="{{ $k }}" @checked(in_array($k, $f['mark'], true))><span>{{ \App\Models\Product::MARKS[$k] }} <small>{{ $b($n) }}</small></span></label>@endforeach</div></fieldset>
        @endif
        @if($facets['brands'])
            <fieldset><legend>ব্র্যান্ড</legend><div class="sf-brands">
                @foreach($facets['brands'] as $name => $n)<label class="sf-check"><input type="checkbox" name="brand[]" value="{{ $name }}" @checked(in_array((string) $name, $f['brand'], true))><span>{{ $name }}</span><small>{{ $b($n) }}</small></label>@endforeach
            </div></fieldset>
        @endif
        @if($facets['rated'])
            <fieldset><legend>রেটিং</legend><select name="rating" class="form-select sf-select" aria-label="রেটিং"><option value="">যেকোনো</option>@foreach([4, 3, 2] as $n)<option value="{{ $n }}" @selected($f['rating'] === $n)>{{ $b($n) }} তারা বা বেশি</option>@endforeach</select></fieldset>
        @endif
        <fieldset><legend>শুধু দেখান</legend>
            <label class="sf-switch"><input type="checkbox" name="in_stock" value="1" @checked($f['in_stock'])><span>যা এখন কেনা যায়</span></label>
            @if($facets['offers'] || $f['discount'])<label class="sf-switch"><input type="checkbox" name="discount" value="1" @checked($f['discount'])><span>যাতে ছাড় আছে</span></label>@endif
            @if($facets['fresh'] || $f['feature'] === 'new_arrival')<label class="sf-switch"><input type="radio" name="feature" value="new_arrival" @checked($f['feature'] === 'new_arrival')><span>নতুন এসেছে</span></label>@endif
            @if($facets['featured'] || $f['feature'] === 'featured')<label class="sf-switch"><input type="radio" name="feature" value="featured" @checked($f['feature'] === 'featured')><span>বিশেষ পণ্য</span></label>@endif
        </fieldset>

        <div class="sf-drawer__foot"><a href="{{ route($route) }}" class="btn btn-outline-secondary">মুছুন</a><button type="submit" class="btn btn-primary" data-sf-go>@bn($total)টি দেখুন</button></div>
    </form>
</div>
