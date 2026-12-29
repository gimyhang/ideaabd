{{-- one line of a product's history --}}
@php $ch = (array) json_decode((string) $l->changes, true); @endphp
<li class="pr-log {{ $l->undone_at ? 'is-undone' : '' }}">
    <div><b>{{ \App\Support\ProductLog::ACTIONS[$l->action] ?? $l->action }}</b> · {{ $l->user_name ?: 'নিজে থেকে' }} · <span class="text-muted">{{ \App\Support\Bn::date($l->created_at, true) }}</span>@if($l->undone_at) · ফেরানো হয়েছে @endif</div>
    @foreach($ch as $field => [$a, $b])
        <div class="pr-t-sub">{{ \App\Support\ProductLog::FIELDS[$field] ?? $field }}: @if(in_array($field, ['specifications', 'gallery_images', 'description', 'summary', 'cover_image'], true)) বদলেছে @elseif($field === 'cost_price' && ! auth()->user()->hasPermission('purchases.manage')) বদলেছে @else<s>{{ \App\Support\ProductLog::say($field, $a) }}</s> → <b>{{ \App\Support\ProductLog::say($field, $b) }}</b>@endif</div>
    @endforeach
</li>
