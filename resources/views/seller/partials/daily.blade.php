{{-- This month day by day: what was sold, how far the target is, and the commission it has brought. $daily: SellerScore::daily(), $payPlan, $pay --}}
@php
    use App\Support\Bn;
    $on = $payPlan?->hasCommission();
    $rate = $on ? Bn::digits(rtrim(rtrim(number_format($pay['percent'] ?: $payPlan->commission_percent, 2), '0'), '.')) . '%' : '';
    $team ??= null;
    $waits = $on && $pay['target'] > 0 && !$pay['met'] && $payPlan->target_rule === 'required';   // nothing is earned before the target
    $rows = array_reverse($daily['days']);
@endphp
<section class="s3d-card sd-daily" style="--c:#0f766e" id="dailySales">
    <h3>এ মাসের বিক্রি{{ $on && $pay['target'] > 0 ? ' ও টার্গেট' : '' }}</h3>
    <div class="s3d-stats">
        <div class="s3d-stat"><small>আজ মোট বিক্রি</small><b>৳{{ Bn::num($daily['today']) }}</b></div>
        <div class="s3d-stat"><small>এ মাসে মোট বিক্রি</small><b>৳{{ Bn::num($daily['total']) }}</b></div>
        @if($on)
            @if($waits)
                <div class="s3d-stat s3d-stat--amber"><small>টার্গেট পূরণ হলে জমা হবে ({{ $rate }})</small><b>৳{{ Bn::num($pay['held']) }}</b></div>
            @else
                <div class="s3d-stat s3d-stat--green"><small>{{ $payPlan->target_rule === 'required' ? 'বোনাস' : 'কমিশন' }} জমা হয়েছে ({{ $rate }})</small><b>৳{{ Bn::num($pay['commission'] + $pay['bonus']) }}</b></div>
            @endif
        @endif
    </div>
    @if($team)<div class="mt-3">@include('seller.partials.team-target')</div>@endif
    @if($on && $pay['target'] > 0)
        <div class="mt-3">
            <div class="d-flex justify-content-between small fw-semibold"><span>{{ $team ? 'আপনার নিজের মাসিক' : 'মাসিক' }} টার্গেট ৳{{ Bn::num($pay['target']) }}</span><span>{{ Bn::num($pay['progress']) }}%</span></div>
            <div class="s3d-progress" role="progressbar" aria-valuenow="{{ $pay['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="টার্গেট অগ্রগতি"><i style="width: {{ $pay['progress'] }}%"></i></div>
            <div class="small text-muted">
                @if($pay['target_base'] >= $pay['target']) টার্গেট পূরণ হয়েছে।
                @elseif($pay['met']) সবার মিলে টার্গেট পূরণ হয়েছে, তাই কমিশন জমা হচ্ছে।
                @elseif($team) দুটির যেকোনো একটি পূরণ হলেই কমিশন জমা হবে।
                @else টার্গেটে ধরা হয়েছে ৳{{ Bn::num($pay['target_base']) }}, আর ৳{{ Bn::num($pay['target'] - $pay['target_base']) }} হলে টার্গেট পূরণ হবে।@if($waits) তার আগে কমিশন যোগ হবে না। @endif
                @endif
            </div>
        </div>
    @endif
    @if($rows)
        @foreach([array_slice($rows, 0, 7), array_slice($rows, 7)] as $part)
            @continue(!$part)
            @if($loop->index)<details class="mt-2"><summary class="small fw-semibold">আগের {{ Bn::num(count($part)) }} দিন</summary>@endif
            <table class="sd-daily-table">
                <thead><tr><th scope="col">তারিখ</th><th scope="col">সেদিনের বিক্রি</th><th scope="col">মাসের মোট</th>@if($on)<th scope="col">{{ $waits ? 'সম্ভাব্য' : 'জমা' }} কমিশন</th>@endif</tr></thead>
                <tbody>
                    @foreach($part as $row)
                        <tr><td>{{ $row['date'] === now()->toDateString() ? 'আজ' : preg_replace('/\s+\S+$/u', '', Bn::date($row['date'])) }}</td><td><b>৳{{ Bn::num($row['sales']) }}</b></td><td>৳{{ Bn::num($row['running']) }}</td>@if($on)<td>৳{{ Bn::num($row['commission']) }}</td>@endif</tr>
                    @endforeach
                </tbody>
            </table>
            @if($loop->index)</details>@endif
        @endforeach
    @endif
</section>
