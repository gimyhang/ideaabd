{{-- Little magazine editors, by magazine name. Fetched when the "পত্রিকা" tab is opened. --}}
@php
    use App\Support\Bn;
    $canManage = auth()->user()?->hasPermission('users.manage') ?? false;
@endphp
<div class="cp-tabhead">
    <div>
        <h2>লিটিলম্যাগ ও সম্পাদক</h2>
        <p>পত্রিকার নামের ক্রমে মোট {{ Bn::num($littleMagList->count()) }} জন</p>
    </div>
    <div class="cp-tools">
        <label class="cp-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="visually-hidden">পত্রিকা, সম্পাদক বা জেলা খুঁজুন</span><input type="search" data-cp-filter="mag" placeholder="পত্রিকা, সম্পাদক বা জেলা" autocomplete="off"></label>
        <a class="cp-key" href="{{ route('admin.event-campaigns.print-all', ['campaign' => $campaign->id, 'type' => 'littlemag', 'status' => 'all']) }}" target="_blank" rel="noopener">তালিকা প্রিন্ট</a>
        <a class="cp-key" href="{{ route('admin.event-campaigns.export', ['campaign' => $campaign->id, 'type' => 'littlemag']) }}">সিএসভি</a>
    </div>
</div>
<div class="cp-scroll">
    <table class="cp-table" id="littleMagTable">
        <thead><tr><th>পত্রিকা</th><th>সম্পাদক</th><th>যোগাযোগ</th><th>জায়গা</th><th>অবস্থা</th><th class="cp-stick">কাজ</th></tr></thead>
        <tbody data-cp-group>
            @forelse($littleMagList as $reg)
                @php $reg->setRelation('campaign', $campaign); @endphp
                <tr id="lmRow{{ $reg->id }}" data-id="{{ $reg->id }}" data-text="{{ mb_strtolower(implode(' ', [$reg->magazine_name, $reg->name, $reg->phone, $reg->registration_number, $reg->resolved_district, $reg->resolved_thana, $reg->email])) }}">
                    <td class="cp-place"><strong>{{ $reg->magazine_name ?: 'নাম লেখা নেই' }}</strong>@if($reg->magazine_issue_count)<small>{{ Bn::digits($reg->magazine_issue_count) }}{{ preg_match('/সংখ্যা/u', $reg->magazine_issue_count) ? '' : ' সংখ্যা' }}</small>@endif</td>
                    <td class="cp-place"><span>{{ $reg->name }}</span><small>{{ $reg->registration_number }}</small></td>
                    <td class="cp-place"><a href="tel:{{ $reg->phone }}">{{ $reg->phone }}</a>@if($reg->email)<small>{{ $reg->email }}</small>@endif</td>
                    <td class="cp-place"><span>{{ $reg->resolved_district }}</span>@if($reg->resolved_thana)<small>{{ $reg->resolved_thana }}</small>@endif</td>
                    <td>@include('admin.event_campaigns.partials.status_badge')</td>
                    <td class="cp-stick">@include('admin.event_campaigns.partials.row_actions')</td>
                </tr>
            @empty
                <tr class="cp-none"><td colspan="6"><strong>এখনো কোনো পত্রিকার সম্পাদক নিবন্ধন করেননি</strong><span>ফরমে পত্রিকার নাম দিলে এখানে দেখা যাবে।</span></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<p class="cp-none cp-none--box" data-cp-nomatch hidden><strong>এই নামে কিছু নেই</strong><span>বানান বদলে দেখুন।</span></p>
