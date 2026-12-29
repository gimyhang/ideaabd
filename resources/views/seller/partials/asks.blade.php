{{-- What the seller has asked the office and what came of it. $asks, $none --}}
@forelse($asks as $ask)
    @include('seller.partials.request-row', ['ask' => $ask, 'admin' => auth()->user()->isAdmin()])
@empty
    <p class="sb-none">{{ $none ?? 'এখনো কোনো আবেদন নেই।' }}</p>
@endforelse
