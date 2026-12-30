{{-- The rows of a campaign's list. Also sent alone while the search box is being typed in. --}}
@php
    use App\Support\Bn;
    $cols = \App\Support\CampaignTable::shown($campaign);
    $canManage = auth()->user()?->hasPermission('users.manage') ?? false;
    $isWriter = $campaign->isWriter();
    $isLibrary = $campaign->isLibrary();
    $custom = collect($campaign->custom_fields ?? [])->filter(fn ($f) => is_array($f))->mapWithKeys(fn ($f, $i) => ['custom_' . ($f['name'] ?? $i + 1) => $f['name'] ?? null]);
    $empty = '<span class="cp-dim">—</span>';
@endphp
@forelse($registrations as $reg)
    @php
        $reg->setRelation('campaign', $campaign);
        $fd = $reg->form_data ?? [];
        $photo = $reg->photoUrl();
        $clash = $conflictMap[$reg->id] ?? null;
        $title = $reg->displayName();
        $wa = preg_replace('/\D/', '', (string) $reg->phone);
        $wa = str_starts_with($wa, '0') ? '88' . $wa : $wa;
    @endphp
    <tr class="participant-row {{ $clash ? 'cp-clash' : '' }}" id="regRow_{{ $reg->id }}" data-id="{{ $reg->id }}">
        @foreach($cols as $key => $label)
            @switch($key)
                @case('select')
                    <td class="cp-tick"><input class="form-check-input participant-select-check" type="checkbox" value="{{ $reg->id }}" aria-label="{{ $title }} বেছে নিন"></td>
                    @break
                @case('reg_no')
                    <td><button type="button" class="cp-no copy-btn" data-copy="{{ $reg->registration_number }}" title="চাপলে কপি হবে">{{ $reg->registration_number }}</button></td>
                    @break
                @case('participant')
                    <td class="cp-who">
                        @if($photo)
                            <button type="button" class="cp-face" data-cp="photo" data-src="{{ $photo }}" data-name="{{ $title }}" data-no="{{ $reg->registration_number }}" title="ছবি বড় করে দেখুন"><img src="{{ $photo }}" alt="{{ $title }}-এর ছবি" loading="lazy" width="38" height="38"></button>
                        @else
                            <span class="cp-face cp-face--letter" aria-hidden="true">@if($isLibrary)<i class="fa-solid fa-book-open"></i>@else{{ mb_substr($title, 0, 1) }}@endif</span>
                        @endif
                        <div>
                            <strong>{{ $title }}</strong>
                            @if($title !== $reg->name)<small>{{ $reg->name }}</small>@endif
                            @if(!empty($fd['pen_name']))<small>কলমি নাম: {{ $fd['pen_name'] }}</small>@endif
                            @if($isWriter && !empty($fd['magazine_name']))<small>পত্রিকা: {{ $fd['magazine_name'] }}</small>@endif
                        </div>
                    </td>
                    @break
                @case('contact')
                    <td>
                        <span class="cp-phone"><a href="tel:{{ $reg->phone }}">{{ $reg->phone }}</a>
                            @if($wa)<a class="cp-wa" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" aria-label="{{ $title }}: হোয়াটসঅ্যাপ" title="হোয়াটসঅ্যাপে লিখুন"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a>@endif</span>
                        @if($reg->email)<small class="cp-mail" title="{{ $reg->email }}">{{ $reg->email }}</small>@endif
                        @if($clash)
                            <span class="cp-flags">
                                @if($clash['geo_conflict'])
                                    @if($canManage && $clash['expected_div'])
                                        <button type="button" class="cp-flag" data-cp="geo-fix" data-url="{{ route('admin.event-campaigns.registrations.resolve-geo-conflict', $reg->id) }}" data-to="{{ $clash['expected_div'] }}" title="{{ $clash['geo_conflict_details'] }}">বিভাগ মেলে না: ঠিক করুন</button>
                                    @else
                                        <span class="cp-flag" title="{{ $clash['geo_conflict_details'] }}">জেলা চেনা যায়নি</span>
                                    @endif
                                @endif
                                @if($clash['duplicate_phone'])
                                    <button type="button" class="cp-flag" data-cp="find" data-q="{{ $reg->phone }}" title="{{ collect($clash['other_regs_with_phone'])->map(fn ($o) => $o['reg_no'] . ' ' . $o['name'])->implode(', ') }}">একই নম্বরে {{ Bn::num(count($clash['other_regs_with_phone']) + 1) }}টি</button>
                                @endif
                                @if($clash['user_mismatch'])
                                    @if($canManage)
                                        <button type="button" class="cp-flag" data-cp="phone-sync" data-url="{{ route('admin.event-campaigns.registrations.sync-user-phone', $reg->id) }}" data-form="{{ $reg->phone }}" data-account="{{ $clash['user_phone'] }}">অ্যাকাউন্টের নম্বর আলাদা</button>
                                    @else
                                        <span class="cp-flag">অ্যাকাউন্টের নম্বর আলাদা</span>
                                    @endif
                                @endif
                                @if($clash['duplicate_email'])
                                    <button type="button" class="cp-flag" data-cp="find" data-q="{{ $reg->email }}">একই ই-মেইল একাধিক</button>
                                @endif
                            </span>
                        @endif
                    </td>
                    @break
                @case('division')
                    <td class="text-nowrap">{{ $reg->resolved_division }}</td>
                    @break
                @case('district')
                    <td class="text-nowrap">{{ $reg->resolved_district }}</td>
                    @break
                @case('location')
                    <td class="cp-place">
                        @unless(isset($cols['district']))<span>{{ $reg->resolved_district }}@unless(isset($cols['division'])), {{ $reg->resolved_division }}@endunless</span>@endunless
                        @if($reg->resolved_thana)<span>{{ $reg->resolved_thana }}</span>@endif
                        @if($reg->address)<small title="{{ $reg->address }}">{{ $reg->address }}</small>@elseif(!$reg->resolved_thana && isset($cols['district'])){!! $empty !!}@endif
                    </td>
                    @break
                @case('institution')
                    <td class="cp-place">
                        @php
                            $lines = $isWriter
                                ? [$reg->resolved_category, implode(', ', array_filter((array) ($fd['genres'] ?? []), 'is_scalar')), ($b = $fd['published_books_count'] ?? $fd['published_book_count'] ?? null) ? 'বই: ' . Bn::digits($b) : null]
                                : ($isLibrary
                                    ? [$fd['library_type'] ?? null, !empty($fd['reader_count']) ? 'পাঠক: ' . Bn::digits((string) $fd['reader_count']) : null, $reg->books_allocated ? 'বরাদ্দ: ' . Bn::num($reg->books_allocated) . 'টি বই' : null]
                                    : [$reg->institution_or_org, $reg->designation_or_class]);
                            $lines = array_values(array_filter($lines));
                        @endphp
                        @forelse($lines as $i => $line)@if($i)<small>{{ $line }}</small>@else<span>{{ $line }}</span>@endif @empty{!! $empty !!}@endforelse
                    </td>
                    @break
                @case('fee')
                    <td class="text-nowrap">{{ Bn::tk($reg->amount_paid) }}@if($reg->transaction_id)<button type="button" class="cp-no cp-no--small copy-btn" data-copy="{{ $reg->transaction_id }}" title="লেনদেন নম্বর: চাপলে কপি হবে">{{ $reg->transaction_id }}</button>@endif</td>
                    @break
                @case('payment')
                    <td><span class="cp-state cp-state--{{ $reg->payment_status === 'verified' ? 'confirmed' : ($reg->payment_status === 'pending' ? 'pending' : 'plain') }}">{{ $reg->paymentLabel() }}</span></td>
                    @break
                @case('status')
                    <td>@include('admin.event_campaigns.partials.status_badge')
                        @if($reg->status === 'attended' && !empty($fd['attended_at']))<small class="cp-dim">{{ Bn::date($fd['attended_at'], true) }}</small>@endif</td>
                    @break
                @case('date')
                    <td class="cp-date" title="{{ Bn::date($reg->created_at, true) }}">{{ Bn::date($reg->created_at) }}</td>
                    @break
                @case('actions')
                    <td class="cp-stick">@include('admin.event_campaigns.partials.row_actions')</td>
                    @break
                @default
                    @php $val = $custom[$key] ?? null ? ($fd[$custom[$key]] ?? null) : null; @endphp
                    <td class="cp-place">@if($val !== null && $val !== ''){{ is_array($val) ? implode(', ', array_filter($val, 'is_scalar')) : $val }}@else{!! $empty !!}@endif</td>
            @endswitch
        @endforeach
    </tr>
@empty
    <tr class="cp-none">
        <td colspan="{{ count($cols) }}">
            @if(\App\Support\CampaignFilter::query(request()))
                <strong>এই বাছাইয়ে কেউ নেই</strong>
                <span>অন্য কিছু লিখে দেখুন, নয়তো বাছাই মুছুন।</span>
                <button type="button" class="cp-key" data-cp="clear">বাছাই মুছুন</button>
            @else
                <strong>এখনো কেউ নিবন্ধন করেননি</strong>
                <span>ফরমের লিংকটি পাঠান: <button type="button" class="cp-no copy-btn" data-copy="{{ $campaign->public_url }}">{{ $campaign->public_url }}</button></span>
            @endif
        </td>
    </tr>
@endforelse
