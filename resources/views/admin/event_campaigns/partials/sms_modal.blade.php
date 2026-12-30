{{-- SMS to one person. The ready texts are this campaign's own. Needs $campaign, $reg. --}}
@php
    $texts = ['অনুমোদন' => \App\Support\CampaignSms::approval($reg), 'বাতিল' => \App\Support\CampaignSms::rejection($reg)];
    if ($campaign->isScholarship()) {
        $texts = ['বৃত্তির জন্য বাছাই' => \App\Support\CampaignSms::selected($reg)] + $texts;
    }
@endphp
<div class="modal fade" id="smsModal{{ $reg->id }}" tabindex="-1" aria-labelledby="smsTitle{{ $reg->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content cp-win" action="{{ route('admin.event-campaigns.registrations.send-sms', $reg->id) }}" method="POST" data-cp-form>
            @csrf
            <div class="modal-header">
                <div><h2 class="modal-title" id="smsTitle{{ $reg->id }}">এসএমএস পাঠান</h2><small>{{ $reg->name }} · {{ $reg->phone ?: 'মোবাইল নম্বর নেই' }}</small></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body">
                <span class="form-label">তৈরি লেখা</span>
                <div class="cp-chips">
                    @foreach($texts as $label => $text)<button type="button" class="cp-key" data-fill="smsText{{ $reg->id }}" data-text="{{ $text }}">{{ $label }}</button>@endforeach
                </div>
                <label class="form-label" for="smsText{{ $reg->id }}">বার্তা</label>
                <textarea class="form-control" id="smsText{{ $reg->id }}" name="message" rows="5" maxlength="1000" required data-sms-count="smsCount{{ $reg->id }}"></textarea>
                <p class="cp-hint" id="smsCount{{ $reg->id }}" aria-live="polite">কিছু লেখা হয়নি</p>
                <p class="cp-err" role="alert" hidden></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary" @disabled(!$reg->phone)>পাঠান</button></div>
        </form>
    </div>
</div>
