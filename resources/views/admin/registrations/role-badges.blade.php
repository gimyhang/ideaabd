{{-- What this account is, the same on every page: its group, and while an application waits, what it is until then. --}}
@php
    $mainRole = \App\Support\AccountRole::main($user);
    $roleTone = \App\Support\AccountRole::COLOURS[$mainRole] ?? 'secondary';
@endphp
<span class="badge bg-{{ $roleTone }}-subtle text-{{ $roleTone }}{{ $roleTone === 'info' ? '-emphasis' : '' }} border border-{{ $roleTone }}-subtle rounded-pill">{{ $mainRole === 'staff' ? $user->getRoleDisplayName() : \App\Support\AccountRole::label($mainRole) }}</span>
@foreach (array_diff(\App\Support\AccountRole::extras($user), [$mainRole]) as $extra)
    <span class="badge bg-light text-dark border rounded-pill">+ {{ \App\Support\AccountRole::label($extra) }}</span>
@endforeach
@if ($user->reg_status !== 'approved' && in_array($mainRole, \App\Support\AccountRole::PORTAL, true))
    <span class="small text-muted">এখন {{ \App\Support\AccountRole::label(\App\Support\AccountRole::current($user)) }} · আবেদন {{ \App\Support\AccountRole::label($mainRole) }}</span>
@endif
