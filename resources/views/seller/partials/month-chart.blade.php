{{-- Commission of the last months, one bar each. $history: SellerPayPlan::history(), newest first --}}
@php
    $bars = collect($history)->take(12)->reverse()->map(fn ($h) => $h['commission'] + $h['bonus']);
    $most = max(1, $bars->max());
@endphp
@if($bars->count() > 1 && $bars->max() > 0)
    <figure class="sd-months mb-0 mt-3">
        <figcaption class="small fw-semibold">মাসে মাসে কমিশন ও বোনাস</figcaption>
        <div class="sd-months-bars">
            @foreach($bars as $m => $value)
                @php $label = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $m)->locale('bn')->translatedFormat('M'); @endphp
                <div title="{{ $label }}: ৳{{ \App\Support\Bn::num($value) }}"><small>{{ \App\Support\Bn::num($value) }}</small><i style="height: {{ max(2, round(max(0, $value) / $most * 90)) }}px"></i><span>{{ $label }}</span></div>
            @endforeach
        </div>
    </figure>
@endif
