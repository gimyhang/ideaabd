{{-- everything else that can be done to one product --}}
<div class="dropdown">
    <button type="button" class="btn btn-outline-secondary pr-act" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false" aria-label="{{ $prod->title }}: আরও কাজ">আরও</button>
    <ul class="dropdown-menu dropdown-menu-end pr-menu">
        <li><button type="button" class="dropdown-item" data-quick-toggle>{{ $prod->is_active ? 'দোকান থেকে লুকান' : 'দোকানে দেখান' }}</button></li>
        @if($prod->is_active)<li><a class="dropdown-item" href="{{ route('products.show', [$prod->type, $prod->slug]) }}" target="_blank" rel="noopener">দোকানে কেমন দেখায়</a></li>@endif
        <li><a class="dropdown-item" href="{{ route('admin.products.stock', $prod->id) }}">স্টকের ইতিহাস ও চালান</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.products.history', $prod->id) }}">কে কী বদলেছেন</a></li>
        <li><a class="dropdown-item" href="{{ route('admin.products.labels', ['ids' => $prod->id]) }}" target="_blank" rel="noopener">লেবেল প্রিন্ট</a></li>
        <li><form method="POST" action="{{ route('admin.products.copy', $prod->id) }}">@csrf<button class="dropdown-item">কপি করে নতুন</button></form></li>
        <li><hr class="dropdown-divider"></li>
        <li><form method="POST" action="{{ route('admin.products.destroy', $prod->id) }}" data-confirm="“{{ $prod->title }}” ট্র্যাশে রাখবেন? পরে ফেরানো যাবে।">@csrf @method('DELETE')<button class="dropdown-item text-danger">ট্র্যাশে রাখুন</button></form></li>
    </ul>
</div>
