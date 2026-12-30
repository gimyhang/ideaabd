{{-- Every move of one material, loaded into the dialog --}}
@php
    use App\Support\Bn;
    $qty = fn ($v) => ($v < 0 ? '−' : '') . Bn::digits(rtrim(rtrim(number_format(abs((float) $v), 3), '0'), '.'));
@endphp
<div class="sl">
    <div class="sl-sums sl-sums-4">
        <div class="sl-sum"><span>কেনা ও শুরুর মজুদ</span><strong>{{ \App\Support\Bn::text($qty($t['in_qty'])) }}</strong><small>{{ Bn::tk($t['in_amount']) }}</small></div>
        <div class="sl-sum"><span>ব্যবহার</span><strong>{{ \App\Support\Bn::text($qty($t['out_qty'])) }}</strong><small>{{ Bn::tk($t['out_amount']) }}</small></div>
        <div class="sl-sum {{ $material->isStocked() && $t['balance'] <= 0 ? 'is-late' : '' }}"><span>মজুদ</span><strong>{{ \App\Support\Bn::text($material->isStocked() ? $qty($t['balance']) . ' ' . $material->unit : '—') }}</strong><small>{{ $material->isStocked() ? Bn::tk($t['value']) : 'মজুদ হয় না' }}</small></div>
        <div class="sl-sum"><span>গড় দর</span><strong>{{ Bn::tk($t['avg_cost']) }}</strong><small>প্রতি {{ $material->unit }}</small></div>
    </div>
    <form data-rm-dates action="{{ route('admin.purchases.raw.ledger', $material->id) }}" class="sl-filter">
        <span class="sl-dates"><input type="date" name="from" value="{{ $from }}" class="form-control" aria-label="শুরুর তারিখ"><span>থেকে</span><input type="date" name="to" value="{{ $to }}" class="form-control" aria-label="শেষ তারিখ"></span>
        <button class="btn btn-primary">দেখুন</button>
        <button type="button" class="btn btn-light" data-sl-copy-table="#rawMoves">কপি</button>
    </form>
    <div class="sl-card">
        <table class="sl-table" id="rawMoves">
            <thead><tr><th>তারিখ</th><th>কী হয়েছে</th><th class="n">এসেছে</th><th class="n">গেছে</th><th class="n">মজুদ</th><th class="n">দর</th><th class="n">টাকা</th><th class="no-print"><span class="visually-hidden">কাজ</span></th></tr></thead>
            <tbody>
                @if($from)<tr class="sl-open"><td class="sl-what" colspan="4">{{ Bn::date($from) }} তারিখের আগের মজুদ</td><td class="n">{{ \App\Support\Bn::text($qty($ledger['opening'])) }}</td><td class="sl-blank"></td><td class="sl-blank"></td><td class="sl-blank no-print"></td></tr>@endif
                @forelse($ledger['rows'] as $row)
                    @php $m = $row['move']; $s = $m->signedQty(); @endphp
                    <tr>
                        <td class="sl-date" data-label="তারিখ">{{ Bn::date($m->moved_at) }}</td>
                        <td class="sl-what">{{ \App\Models\RawMaterialMove::TYPES[$m->type] ?? $m->type }}@if($m->purchase): <a href="{{ route('admin.purchases.show', $m->purchase_id) }}">{{ $m->purchase->purchase_no }}</a>@elseif($m->book || $m->job): {{ $m->book?->title ?? $m->job }}@endif
                            <small>{{ implode(', ', array_filter([$m->note, $m->creator?->name])) }}</small></td>
                        <td class="n" @if($s > 0) data-label="এসেছে" @endif>{{ \App\Support\Bn::text($s > 0 ? $qty($s) : '') }}</td>
                        <td class="n" @if($s < 0) data-label="গেছে" @endif>{{ \App\Support\Bn::text($s < 0 ? $qty(-$s) : '') }}</td>
                        <td class="n sl-due" data-label="মজুদ"><span class="{{ $row['balance'] < 0 ? 'is-late' : '' }}">{{ \App\Support\Bn::text($qty($row['balance'])) }}</span></td>
                        <td class="n" data-label="দর">{{ Bn::tk($m->unit_cost) }}</td>
                        <td class="n" data-label="টাকা">{{ Bn::tk(abs((float) $m->amount)) }}</td>
                        <td class="sl-act no-print">@if($canDelete && ! $m->purchase_id)<form method="POST" action="{{ route('admin.purchases.raw.moves.destroy', $m->id) }}" data-confirm="{{ \App\Models\RawMaterialMove::TYPES[$m->type] ?? '' }} {{ $qty(abs($s)) }} {{ $material->unit }}, {{ Bn::date($m->moved_at) }}। মুছলে মজুদ আবার হিসাব হবে।" data-confirm-title="এন্ট্রিটি মুছবেন?" data-confirm-btn="হ্যাঁ, মুছুন">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">মুছুন</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="sl-empty">এই সময়ে কোনো লেনদেন নেই।</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
