{{-- Stock list shared by /items-stock and the purchase forms. Swapped in by purchases-items.js --}}
@php
    use App\Support\Bn;
    $all = $sf['q'] === '' && $sf['state'] === '' && $sf['category_id'] === '';
    $grouped = $sf['sort'] === '';
    $here = fn (array $q) => route('admin.purchases.items.stock', array_filter($q + ['type' => $type]));
@endphp
<div class="sl-sums sl-sums-4">
    <a href="{{ $here([]) }}" class="sl-sum" data-pi-state=""><span>মজুদ পণ্য</span><strong>{{ Bn::num($kpis['units']) }}</strong><small>{{ Bn::num($kpis['items']) }} রকম</small></a>
    <a href="{{ $here(['state' => 'nocost']) }}" class="sl-sum" data-pi-state="{{ $kpis['nocost'] ? 'nocost' : '' }}"><span>কেনা দামে মূল্য</span><strong>{{ Bn::tk($kpis['cost']) }}</strong><small>{{ $kpis['nocost'] ? Bn::num($kpis['nocost']) . 'টির কেনা দাম নেই' : 'বিক্রির দামে ' . Bn::tk($kpis['sale']) }}</small></a>
    <a href="{{ $here(['state' => 'low']) }}" class="sl-sum {{ $kpis['low'] ? 'is-late' : '' }}" data-pi-state="low"><span>কম বা শেষ</span><strong>{{ Bn::num($kpis['low']) }}</strong><small>পণ্যের নিজের সীমা ধরে</small></a>
    <a href="{{ $here(['state' => 'out']) }}" class="sl-sum {{ $kpis['out'] ? 'is-late' : '' }}" data-pi-state="out"><span>একদম শেষ</span><strong>{{ Bn::num($kpis['out']) }}</strong><small>মজুদ শূন্য</small></a>
</div>

@if ($dupes->isNotEmpty())
    <details class="sl-box pi-twins no-print" @if($sf['state'] === 'twin') open @endif>
        <summary>একই পণ্য একাধিকবার আছে: {{ Bn::num($dupes->count()) }}টি নাম</summary>
        @foreach ($dupes as $group)
            @php $keep = $group->first(); @endphp
            <form method="POST" action="{{ route('admin.purchases.items.merge') }}" class="pi-twin" data-confirm="“{{ $keep->title }}” নামের {{ Bn::num($group->count()) }}টি এক হবে, মজুদ যোগ হয়ে হবে {{ Bn::num($group->sum(fn ($d) => max(0, $d->stock))) }}। দাম থাকবে {{ Bn::tk($keep->price) }}। বাকিগুলো দোকান থেকে সরে যাবে।" data-confirm-title="পণ্যগুলো এক করবেন?" data-confirm-btn="হ্যাঁ, এক করুন">
                @csrf
                <input type="hidden" name="keep_id" value="{{ $keep->id }}">
                @foreach($group->skip(1) as $d)<input type="hidden" name="merge_ids[]" value="{{ $d->id }}">@endforeach
                <div><strong>{{ $keep->title }}</strong><small>@foreach($group as $d){{ $d->sku ?: '#' . $d->id }}: {{ Bn::num($d->stock) }}টি, {{ Bn::tk($d->price) }}{{ $d->id === $keep->id ? ' (এটি থাকবে)' : '' }}{{ $loop->last ? '' : '; ' }}@endforeach</small></div>
                <button class="btn btn-light btn-sm">এক করুন</button>
            </form>
        @endforeach
    </details>
@endif

<div class="sl-card">
    @if($products->isEmpty())
        <p class="sl-empty">{{ $all ? 'এখনো কোনো পণ্য নেই। “নতুন ক্রয়” লিখলে পণ্য নিজে থেকেই এখানে আসবে।' : 'এই ফিল্টারে কোনো পণ্য নেই।' }}</p>
    @else
    <table class="sl-table" id="itemTable">
        <thead><tr><th>পণ্য</th><th class="n">মজুদ</th><th class="n">মোট কেনা</th><th class="n">কেনা দাম</th><th class="n">বিক্রির দাম</th><th>শেষ কেনা</th><th class="no-print"><span class="visually-hidden">কাজ</span></th></tr></thead>
        <tbody>
            @php $last = null; @endphp
            @foreach ($products as $p)
                @if ($grouped && ($now = $p->type . '|' . ($p->category_id ?? 'none')) !== $last)
                    @php $last = $now; @endphp
                    <tr class="sl-group"><td colspan="7">{{ $type ? '' : ($types[$p->type] ?? $p->type) . ': ' }}{{ $p->category?->name ?: 'বিভাগ দেওয়া নেই' }}@if($all)<small>{{ Bn::num($counts[$now]->items ?? 0) }} রকম, {{ Bn::num($counts[$now]->units ?? 0) }}টি</small>@endif</td></tr>
                @endif
                <tr>
                    <td class="sl-who"><a href="{{ route('admin.products.edit', $p->id) }}">{{ $p->title }}</a><small>{{ implode(', ', array_filter([$p->variant_label, $p->pack_label, $p->brand, $p->sku])) }}</small></td>
                    <td class="n sl-due" data-label="মজুদ">{{ Bn::num($p->stock) }}@if($p->stock <= 0)<small class="is-late">{{ $p->stock_status === 'pre_order' ? 'প্রি-অর্ডার চলছে' : 'শেষ' }}</small>@elseif($p->isLow())<small class="is-late">কম</small>@endif</td>
                    <td class="n" data-label="মোট কেনা">{{ Bn::num($p->purchased_qty) }}</td>
                    <td class="n" data-label="কেনা দাম">{{ $p->cost_price > 0 ? Bn::tk($p->cost_price) : '—' }}@if($p->cost_price > 0 && $p->final_price < $p->cost_price)<small class="is-late">বিক্রির চেয়ে বেশি</small>@endif</td>
                    <td class="n" data-label="বিক্রির দাম">{{ Bn::tk($p->final_price) }}@if($p->final_price < $p->price)<small>আগে {{ Bn::tk($p->price) }}</small>@endif</td>
                    <td data-label="শেষ কেনা">{{ $p->last_at ? Bn::date($p->last_at) : '—' }}</td>
                    <td class="sl-act no-print">
                        @if($withBuy)<button type="button" class="btn btn-outline-success btn-sm pi-buy" data-id="{{ $p->id }}" data-title="{{ trim($p->title . ' ' . $p->variant_label . ' ' . $p->pack_label) }}" data-price="{{ $p->price }}" data-cost="{{ $p->cost_price }}" data-stock="{{ $p->stock }}" aria-label="{{ $p->title }} কিনুন">কিনুন</button>
                        @else<a class="btn btn-outline-success btn-sm" href="{{ route('admin.purchases.' . $p->type, ['buy' => $p->id]) }}" aria-label="{{ $p->title }} কিনুন">কিনুন</a>@endif
                        <span class="dropdown">
                            <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ $p->title }}: আরও কাজ">আরও</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="{{ route('admin.products.edit', $p->id) }}">দাম ও তথ্য সংশোধন</a></li>
                                <li><a class="dropdown-item" href="{{ route('admin.purchases.index', ['category' => $p->type, 'search' => $p->title]) }}">এই পণ্যের ক্রয় বিল</a></li>
                                @if($p->is_active && $p->slug)<li><a class="dropdown-item" href="{{ route('products.show', ['type' => $p->type, 'slug' => $p->slug]) }}" target="_blank" rel="noopener">দোকানে দেখুন</a></li>@endif
                                @if($p->sku)<li><button type="button" class="dropdown-item" data-sl-copy="{{ $p->sku }}">SKU কপি</button></li>@endif
                            </ul>
                        </span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div>
@if ($products->hasPages())<div class="sl-pages no-print">{{ $products->links() }}</div>@endif
