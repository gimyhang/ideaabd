{{-- Status and account switch of one row. For a seller the status is a menu; the server sends this again after a change. --}}
@php
    $mainRole = \App\Support\AccountRole::main($user);
    $sellerRow = $mainRole === 'seller';
    $canManage = auth()->user()->hasPermission('users.manage');
    $held = implode(', ', array_map(\App\Support\AccountRole::label(...), array_diff(\App\Support\AccountRole::granted($user), ['seller'])));
    $state = in_array($user->reg_status, ['pending', 'approved'], true) ? $user->reg_status : 'rejected';
    $look = ['pending' => ['warning', 'dark', 'hourglass-half', 'অপেক্ষমাণ'], 'approved' => ['success', 'white', 'circle-check', 'অনুমোদিত'], 'rejected' => ['danger', 'white', 'circle-xmark', 'বাতিল'], 'preliminary' => ['info', 'dark', 'file-signature', 'পত্র পাঠানো হয়েছে']];
    // a representative between pending and approved: the letter is open for reading and signing
    $employee = \App\Support\Appointment::appliesTo($user);
    if ($employee && $state === 'pending' && $user->appointmentLetter?->released_at) {
        $state = 'preliminary';
    }
    $look = $look[$state];
    $choices = ['pending' => 'অপেক্ষমাণ'] + ($employee ? ['preliminary' => $state === 'preliminary' ? 'পত্র পাঠানো হয়েছে' : 'নিয়োগপত্র পাঠান'] : []) + ['approved' => 'অনুমোদিত', 'rejected' => 'বাতিল'];
@endphp
<div class="d-inline-flex flex-column align-items-center justify-content-center" data-status="{{ $state }}">
    @if ($sellerRow && $canManage)
        <select class="form-select form-select-sm w-auto rounded-pill fw-semibold mb-1 bg-{{ $look[0] }} text-{{ $look[1] }} border-{{ $look[0] }}"
                style="font-size: 0.85rem; padding: .3rem 2.1rem .3rem .9rem !important; background-position: right .7rem center;" id="statusSelect-{{ $user->id }}" data-held="{{ $held }}" data-status="{{ $state }}"
                aria-label="{{ $user->name }} — অনুমোদনের অবস্থা"
                @if ($state === 'rejected') title="{{ $user->rejection_reason ?? 'বাতিল' }}" @endif
                onchange="changeSellerStatus({{ $user->id }}, @js($user->name), this)">
            @foreach ($choices as $value => $label)
                <option value="{{ $value }}" class="bg-white text-dark" @selected($state === $value)>{{ $label }}</option>
            @endforeach
        </select>
    @elseif ($mainRole !== 'buyer' || $state !== 'approved')
        {{-- an ordinary customer needs no approval: only the switch below --}}
        <span class="badge bg-{{ $look[0] }} text-{{ $look[1] }} px-2.5 py-1 rounded-pill shadow-xs mb-1" style="font-size: 12px;"
              @if ($state === 'rejected') title="{{ $user->rejection_reason ?? 'বাতিল' }}" @endif>
            <i class="fa-solid fa-{{ $look[2] }} me-1"></i> {{ $look[3] }}
        </span>
    @endif

    <div class="form-check form-switch cursor-pointer mb-0 d-flex align-items-center gap-1.5" style="font-size: 0.75rem;">
        <input class="form-check-input mt-0 cursor-pointer" type="checkbox" role="switch"
               id="activeSwitch-{{ $user->id }}"
               @checked($user->is_active) @disabled(!$canManage || ($user->reg_status === 'rejected' && !$user->is_active))
               onchange="toggleUserActiveStatus({{ $user->id }}, this)"
               title="{{ $user->is_active ? 'অ্যাকাউন্ট চালু আছে' : 'অ্যাকাউন্ট বন্ধ আছে' }}">
        <label class="form-check-label text-muted fw-semibold" for="activeSwitch-{{ $user->id }}" id="activeLabel-{{ $user->id }}">
            {{ $user->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়' }}
        </label>
    </div>
    @if ($state === 'rejected' && filled($user->rejection_reason))
        <span class="reg-reason text-danger small mt-1">কারণ: {{ \Illuminate\Support\Str::limit($user->rejection_reason, 90) }}</span>
    @endif
    @if ($sellerRow && $state === 'approved' && $employee && \App\Support\Appointment::past($user->appointmentLetter?->consented_at ? $user->appointmentLetter->lastDay() : null))
        <a class="badge bg-danger text-decoration-none mt-1" href="{{ route('admin.registrations.appointment', $user) }}">নিয়োগের মেয়াদ শেষ</a>
    @elseif ($sellerRow && $user->appointmentLetter?->consented_at)
        <span class="badge bg-success-subtle text-success border border-success-subtle mt-1">{{ $state === 'approved' || $user->appointmentLetter->issuer_signature ? 'স্বাক্ষর হয়েছে' : 'কর্তৃপক্ষের স্বাক্ষর বাকি' }}</span>
    @elseif ($sellerRow && $user->appointmentLetter?->request_at)
        <a class="badge bg-danger text-decoration-none mt-1" href="{{ route('admin.registrations.appointment', $user) }}">পত্র নিয়ে প্রশ্ন আছে</a>
    @endif
</div>
