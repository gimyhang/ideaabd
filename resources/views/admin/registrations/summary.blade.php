@php
    // Application facts, then everything the applicant submitted (App\Support\RegistrationSheet decides what is shown).
    // The NID number is in full only for staff allowed to open the NID copy.
    $rows = \App\Support\RegistrationSheet::meta($user);
    foreach (\App\Support\RegistrationSheet::sections($user, $fields ?? null, (bool) auth()->user()?->hasPermission('users.manage')) as $section) {
        $rows += $section;
    }
@endphp
<dl class="registration-summary row g-2 mb-0">
    @foreach ($rows as $label => $value)
        @if (filled($value))
            <div class="col-sm-6">
                <dt class="small text-muted">{{ $label }}</dt>
                <dd class="mb-2 text-break">{{ $value }}</dd>
            </div>
        @endif
    @endforeach
    @if ($user->rejection_reason)
        <div class="col-12"><dt>প্রত্যাখ্যানের কারণ</dt><dd>{{ $user->rejection_reason }}</dd></div>
    @endif
</dl>
