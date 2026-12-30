{{-- One message to many. The server counts first, then asks, then sends. Needs $campaign, $counts, $isWriter, $isEvent. --}}
@php
    $facts = \App\Support\CampaignSms::common($campaign);
    $texts = ['অনুমোদনের খবর' => "{name}, '{event_title}'-এ আপনার " . ($isScholarship ? 'আবেদন' : 'নিবন্ধন') . " (#{reg_no}) অনুমোদিত হয়েছে। " . ($isEvent ? 'কার্ড' : 'ফরম') . ": {card_url}"];
    if ($isEvent && $facts['{venue}'] !== '' && $facts['{date}'] !== '') {
        $texts['সময় ও স্থান'] = "{name}, '{event_title}' অনুষ্ঠিত হবে {date}, {venue}। আপনার নিবন্ধন নম্বর {reg_no}।";
    }
    $groups = ['confirmed' => ['অনুমোদিত সবাই', 'confirmed'], 'pending' => ['অপেক্ষমাণ সবাই', 'pending'], 'all' => ['নিবন্ধন করা সবাই', 'total']];
    if ($isScholarship) {
        $groups = ['selected' => ['বৃত্তির জন্য নির্বাচিত', 'selected']] + $groups;
    }
    $tagNames = ['{name}' => 'নাম', '{reg_no}' => 'নিবন্ধন নম্বর', '{card_url}' => $isEvent ? 'কার্ডের লিংক' : 'ফরমের লিংক', '{event_title}' => 'কর্মসূচির নাম'];
    foreach (['{venue}' => 'স্থান', '{date}' => 'তারিখ'] as $t => $l) {
        if ($facts[$t] !== '') {
            $tagNames[$t] = $l;
        }
    }
@endphp
<div class="modal fade" id="cpSms" tabindex="-1" aria-labelledby="cpSmsHead" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content cp-win" id="cpSmsForm" action="{{ route('admin.event-campaigns.broadcast-sms', $campaign->id) }}" method="POST">
            @csrf
            <div class="modal-header"><div><h2 class="modal-title" id="cpSmsHead">একসঙ্গে এসএমএস</h2><small>পাঠানোর আগে কতজন আর কত এসএমএস, তা দেখানো হবে</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                <fieldset><legend>কাদের পাঠাবেন</legend>
                    <div class="cp-groups">
                        @foreach($groups as $key => [$label, $count])
                            <label><input class="form-check-input" type="radio" name="target_group" value="{{ $key }}" @checked($key === 'confirmed')> {{ $label }} <b data-count="{{ $count }}">{{ \App\Support\Bn::num($counts[$count]) }}</b></label>
                        @endforeach
                        <label data-group-filter hidden><input class="form-check-input" type="radio" name="target_group" value="filtered"> তালিকায় এখন যাঁরা আছেন <b data-count="shown">০</b></label>
                        <label data-group-picked hidden><input class="form-check-input" type="radio" name="target_group" value="custom_ids"> টিক দেওয়া <b id="cpSmsPicked">০</b></label>
                    </div>
                </fieldset>
                <fieldset><legend>বার্তা</legend>
                    <div class="cp-chips">@foreach($texts as $label => $text)<button type="button" class="cp-key" data-fill="cpSmsText" data-text="{{ $text }}">{{ $label }}</button>@endforeach</div>
                    <textarea class="form-control" id="cpSmsText" name="message" rows="5" maxlength="1000" required aria-label="বার্তা" data-sms-count="cpSmsCount"></textarea>
                    <p class="cp-hint" id="cpSmsCount" aria-live="polite">কিছু লেখা হয়নি</p>
                    <span class="form-label">প্রত্যেকের নিজের তথ্য বসান</span>
                    <div class="cp-chips">@foreach($tagNames as $tag => $label)<button type="button" class="cp-key" data-tag="{{ $tag }}" data-into="cpSmsText">{{ $label }}</button>@endforeach</div>
                    <label class="cp-check"><input type="hidden" name="avoid_duplicate_phone" value="0"><input class="form-check-input" type="checkbox" name="avoid_duplicate_phone" value="1" checked> এক নম্বরে একবারই পাঠান</label>
                </fieldset>
                <p class="cp-err" role="alert" hidden></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">হিসাব দেখে পাঠান</button></div>
        </form>
    </div>
</div>
