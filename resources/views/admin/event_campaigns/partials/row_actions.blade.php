{{-- The buttons at the end of a row. Needs $campaign, $reg, $canManage. --}}
@php
    $kind = $campaign->isScholarship() ? 'scholarship' : ($campaign->isLibrary() ? 'library' : 'event');
    $viva = $reg->form_data['viva_total'] ?? null;
    $won = $reg->status === 'selected' || !empty($reg->form_data['is_scholarship_awarded']);
    $rt = 'admin.event-campaigns.registrations.';
    $toggle = route($rt . 'toggle-approval', $reg->id);
    $who = $reg->displayName();
@endphp
<div class="cp-act">
    @if($canManage)
        @if($kind === 'scholarship')
            <button type="button" class="cp-key {{ $won ? 'cp-key--on' : 'cp-key--yes' }}" data-cp="award" data-url="{{ route($rt . 'toggle-scholarship', $reg->id) }}" data-name="{{ $who }}" data-won="{{ $won ? 1 : 0 }}">{{ $won ? 'বাছাই হয়েছে' : 'বাছাই করুন' }}</button>
            <button type="button" class="cp-key" data-cp="dialog" data-which="viva" data-id="{{ $reg->id }}">ভাইভা{{ $viva !== null ? ' ' . \App\Support\Bn::num($viva, fmod((float) $viva, 1) ? 1 : 0) : '' }}</button>
        @elseif($reg->isApproved())
            <button type="button" class="cp-key cp-key--on" data-cp="status" data-to="pending" data-url="{{ $toggle }}" data-name="{{ $who }}" title="চাপলে আবার অপেক্ষমাণ হবে">{{ $reg->status === 'attended' ? 'উপস্থিত' : 'অনুমোদিত' }}</button>
        @else
            <button type="button" class="cp-key cp-key--yes" data-cp="status" data-to="confirmed" data-url="{{ $toggle }}" data-name="{{ $who }}">অনুমোদন</button>
            @if($reg->status !== 'rejected')
                <button type="button" class="cp-key cp-key--no" data-cp="status" data-to="rejected" data-url="{{ $toggle }}" data-name="{{ $who }}">বাতিল</button>
            @endif
        @endif
    @endif
    <button type="button" class="cp-key" data-cp="dialog" data-which="details" data-id="{{ $reg->id }}">দেখুন</button>
    <div class="dropdown">
        <button type="button" class="cp-key cp-key--more" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ $who }}: আরও কাজ" title="আরও কাজ"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
        <ul class="dropdown-menu dropdown-menu-end cp-menu">
            @if($canManage)
                <li><button type="button" class="dropdown-item" data-cp="dialog" data-which="edit" data-id="{{ $reg->id }}"><i class="fa-solid fa-pen" aria-hidden="true"></i>সম্পাদনা</button></li>
                <li><button type="button" class="dropdown-item" data-cp="dialog" data-which="sms" data-id="{{ $reg->id }}"><i class="fa-solid fa-comment-sms" aria-hidden="true"></i>এসএমএস</button></li>
            @endif
            <li><a class="dropdown-item" href="{{ route($rt . 'print', $reg->id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ $kind === 'event' ? 'কার্ড / ফরম প্রিন্ট' : 'ফরম প্রিন্ট' }}</a></li>
            <li><a class="dropdown-item" href="{{ route($rt . 'pdf', $reg->id) }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>পিডিএফ নামান</a></li>
            @if($kind === 'library')
                <li><a class="dropdown-item" href="{{ route('admin.libraries.print', $reg->id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i>অনুদানের স্লিপ</a></li>
            @elseif($kind === 'event')
                <li><a class="dropdown-item" href="{{ route($rt . 'coupon', $reg->id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-ticket" aria-hidden="true"></i>খাবার ও ড্র কুপন</a></li>
            @endif
            @if($canManage)
                @if($kind === 'event' && $reg->isLittleMagEditor())
                    <li><button type="button" class="dropdown-item" data-cp="writer" data-url="{{ route($rt . 'convert-to-writer', $reg->id) }}" data-name="{{ $who }}"><i class="fa-solid fa-feather" aria-hidden="true"></i>সম্পাদক থেকে লেখক</button></li>
                @endif
                @if($kind !== 'scholarship' && $reg->isApproved())
                    <li><button type="button" class="dropdown-item" data-cp="status" data-to="rejected" data-url="{{ $toggle }}" data-name="{{ $who }}"><i class="fa-solid fa-ban" aria-hidden="true"></i>নিবন্ধন বাতিল</button></li>
                @endif
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item text-danger" data-cp="delete" data-url="{{ route($rt . 'destroy', $reg->id) }}" data-name="{{ $who }}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i>মুছে ফেলুন</button></li>
            @endif
        </ul>
    </div>
</div>
