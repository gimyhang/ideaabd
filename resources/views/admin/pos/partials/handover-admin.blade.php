{{-- what was sent to the stall and whether the seller has counted it (StallHandover) --}}
<section class="s3d-card fs-team" style="--c: #0f766e" id="handover">
    <h3>সেলার বুঝে পেয়েছেন?</h3>
    @foreach($handovers as $d)
        @php $off = $d->status === 'differs' || $d->status === 'settled' ? $d->items->filter(fn ($i) => $i->got !== $i->sent) : collect(); @endphp
        <div class="sb-line">
            <span><b>@bn($d->items->sum('sent')) কপি</b> · @bn($d->items->count())টি বই<small class="d-block text-muted">{{ \App\Support\Bn::text($d->created_at->format('d/m h:i A')) }}@if($d->taken_at) · {{ $d->taker?->name }}, {{ \App\Support\Bn::text($d->taken_at->format('d/m h:i A')) }}@endif @if($d->note) · {{ $d->note }}@endif</small></span>
            <em class="fs-now{{ $d->status === 'waiting' ? ' is-later' : ($d->status === 'differs' ? ' is-off' : '') }}">{{ ['waiting' => 'এখনো গোনেননি', 'ok' => 'সব বুঝে পেয়েছেন', 'differs' => 'মেলেনি', 'settled' => 'মেলানো হয়েছে'][$d->status] }}</em>
            @if($off->isNotEmpty())
                <div class="fs-off">
                    @foreach($off as $i)<div>{{ $i->title }}: পাঠানো @bn($i->sent), পেয়েছেন <b>@bn($i->got)</b></div>@endforeach
                    @if($d->status === 'differs' && $canPost)
                        <form method="POST" action="{{ route('admin.pos.stalls.handover', $d) }}" class="d-flex flex-wrap gap-2 mt-2">@csrf
                            <button name="follow" value="1" class="s3d-btn s3d-btn--green s3d-btn--sm" onclick="return confirm('স্টলের স্টক সেলারের গোনা সংখ্যায় হবে; বাকি কপি অনলাইন স্টকে ফিরবে। ঠিক আছে?')">সেলারের গোনা মেনে নিন</button>
                            <button name="follow" value="0" class="s3d-btn s3d-btn--slate s3d-btn--sm">যা পাঠিয়েছি তা-ই থাক</button></form>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</section>
