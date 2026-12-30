{{-- People by division and district. Fetched when the "জায়গা" tab is opened. --}}
@php
    use App\Support\Bn;
    use App\Support\CampaignAnalysis as A;
    $file = fn (string $format, ?string $div = null) => route('admin.event-campaigns.export', array_filter(['campaign' => $campaign->id, 'type' => 'geo', 'format' => $format, 'division' => $div === A::NO_DIVISION ? null : $div]));
@endphp
<div class="cp-tabhead">
    <div>
        <h2>কোন জেলা থেকে কতজন</h2>
        <p>{{ Bn::num($totalGeoDivisions) }}টি বিভাগের {{ Bn::num($totalGeoDistricts) }}টি জেলা থেকে মোট {{ Bn::num($totalRegistrations) }} জন</p>
    </div>
    <div class="cp-tools">
        <label class="cp-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="visually-hidden">নাম, মোবাইল বা জেলা খুঁজুন</span><input type="search" data-cp-filter="geo" placeholder="নাম, মোবাইল বা জেলা" autocomplete="off"></label>
        <button type="button" class="cp-key" data-cp="fold" data-open="1">সব খুলুন</button>
        <button type="button" class="cp-key" data-cp="fold" data-open="0">সব বন্ধ</button>
        <a class="cp-key" href="{{ $file('excel') }}">এক্সেল</a>
        <a class="cp-key" href="{{ $file('csv') }}">সিএসভি</a>
    </div>
</div>
@forelse($geoDatabase as $division => $districts)
    <details class="cp-div" @if($loop->first) open @endif>
        <summary><strong>{{ $division }}{{ $division !== A::NO_DIVISION ? ' বিভাগ' : '' }}</strong><span>{{ Bn::num($divisionStats[$division] ?? 0) }} জন, {{ Bn::num(count($districts)) }} জেলা</span></summary>
        @if($division !== A::NO_DIVISION)
            <div class="cp-tools cp-tools--in">
                <a class="cp-key" href="{{ $file('excel', $division) }}">এই বিভাগের এক্সেল</a>
                <a class="cp-key" href="{{ route('admin.event-campaigns.print-all', ['campaign' => $campaign->id, 'division' => $division, 'status' => 'all']) }}" target="_blank" rel="noopener">এই বিভাগের তালিকা প্রিন্ট</a>
            </div>
        @endif
        @foreach($districts as $district => $people)
            <section class="cp-dist" data-cp-group>
                <h3>{{ $district }} <span>{{ Bn::num($people->count()) }} জন</span>
                    @if($district !== A::NO_DISTRICT)<button type="button" class="cp-link" data-cp="district" data-division="{{ $division === A::NO_DIVISION ? '' : $division }}" data-district="{{ $district }}">তালিকায় দেখুন</button>@endif</h3>
                <ul class="cp-people">
                    @foreach($people as $p)
                        <li data-text="{{ mb_strtolower($p->name . ' ' . $p->phone . ' ' . $p->registration_number . ' ' . $p->resolved_thana . ' ' . $p->magazine_name . ' ' . $district) }}">
                            <span class="cp-people__name"><strong>{{ $p->name }}</strong><small>{{ $p->registration_number }}{{ $p->magazine_name ? ' · ' . $p->magazine_name : '' }}</small></span>
                            <span><a href="tel:{{ $p->phone }}">{{ $p->phone }}</a><small>{{ $p->resolved_thana ?: 'থানা লেখা নেই' }}</small></span>
                            <span class="cp-people__end">@include('admin.event_campaigns.partials.status_badge', ['reg' => $p->setRelation('campaign', $campaign)])
                                <button type="button" class="cp-key" data-cp="dialog" data-which="details" data-id="{{ $p->id }}">দেখুন</button></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </details>
@empty
    <p class="cp-none cp-none--box"><strong>এখনো কেউ নিবন্ধন করেননি</strong><span>নিবন্ধন এলে এখানে জেলা ধরে সাজানো থাকবে।</span></p>
@endforelse
<p class="cp-none cp-none--box" data-cp-nomatch hidden><strong>এই নামে কেউ নেই</strong><span>বানান বদলে দেখুন।</span></p>
