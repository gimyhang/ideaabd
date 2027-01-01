{{-- copies that came to the stall: the seller counts them and takes them over (StallHandover) --}}
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) }}">
<form method="POST" action="{{ route('admin.pos.my-stall.take') }}" class="cg-card fs fs-take no-print" id="handover" onsubmit="const b = this.querySelector('button'); if (b.disabled) return false; b.disabled = true;">
    @csrf
    <input type="hidden" name="delivery" value="{{ $arrived->id }}">
    <div class="cg-head"><div><h2 class="cg-section-title">স্টলে এসেছে, গুনে বুঝে নিন</h2><div class="cg-sub">@bn($arrived->items->sum('sent')) কপি · @bn($arrived->items->count())টি বই</div></div></div>
    <div class="fs-scroll"><table class="fs-table">
        <thead><tr><th>বই</th><th class="fs-n">পাঠানো</th><th class="fs-n fs-fair">পেলাম</th></tr></thead>
        <tbody>
            @foreach($arrived->items as $i)
                <tr><td>{{ $i->title }}</td><td class="fs-n">@bn($i->sent)</td>
                    <td class="fs-n fs-fair"><input type="hidden" name="seen[{{ $i->id }}]" value="{{ $i->sent }}"><input class="form-control" name="got[{{ $i->id }}]" inputmode="numeric" maxlength="6" required autocomplete="off" value="{{ \App\Support\Bn::text((string) old('got.' . $i->id, $i->sent)) }}" aria-label="{{ $i->title }}: পেলাম" onfocus="this.select()"></td></tr>
            @endforeach
        </tbody>
    </table></div>
    <div class="fs-take__foot"><input class="form-control" name="note" maxlength="250" value="{{ old('note') }}" placeholder="কম বা বেশি হলে কারণ লিখুন" aria-label="নোট"><button class="s3d-btn s3d-btn--green">বুঝে পেলাম</button></div>
</form>
