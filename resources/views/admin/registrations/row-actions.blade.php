{{-- The buttons of one row: the common two in the open, the rest named in a menu. Sent again after a status change. --}}
@php
    $sellerRow = $user->role === 'seller' || $user->reg_type === 'seller';
    $item = 'dropdown-item d-flex align-items-center gap-2 py-2';
@endphp
<button type="button" class="btn btn-sm btn-outline-primary reg-btn" onclick="openRegDetailsModal({{ $user->id }})">
    <i class="fa-solid fa-eye" aria-hidden="true"></i> দেখুন
</button>
{{-- a seller is approved from the status menu beside it, so there is one place only --}}
@if (!$sellerRow && $user->reg_status !== 'approved')
    <button type="button" id="btnApprove-{{ $user->id }}" class="btn btn-sm btn-success reg-btn"
            onclick="ajaxApproveUser({{ $user->id }}, @js($user->name), this)">
        <i class="fa-solid fa-check" aria-hidden="true"></i> অনুমোদন
    </button>
@endif
<div class="dropdown">
    <button type="button" class="btn btn-sm btn-light border reg-btn dropdown-toggle" data-bs-toggle="dropdown"
            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">আরও</button>
    <div class="dropdown-menu dropdown-menu-end shadow">
        @include('admin.registrations.print-actions', ['itemClass' => $item])
        @if ($sellerRow && auth()->user()->isAdmin())<a href="{{ route('admin.seller-ledger.show', $user) }}" class="{{ $item }}"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> আয়-ব্যয়</a>@endif
        <div class="dropdown-divider"></div>
        <a href="{{ route('admin.registrations.edit', $user) }}" class="{{ $item }}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> তথ্য সম্পাদনা</a>
        <button type="button" class="{{ $item }}"
                onclick="openRegAssignRoleModal({{ $user->id }}, @js($user->name), @js($user->role), @js($user->custom_role_id ?? ''), @js($user->reg_status), {{ $user->is_active ? 'true' : 'false' }}, {{ $sellerRow ? 'true' : 'false' }})">
            <i class="fa-solid fa-user-gear" aria-hidden="true"></i> ভূমিকা ও পদবি
        </button>
        @if ($user->role === 'author' || $user->reg_type === 'author')
            <button type="button" id="btnSyncAuthor-{{ $user->id }}" class="{{ $item }}" onclick="ajaxSyncAuthor({{ $user->id }}, this)">
                <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> লেখক তালিকায় হালনাগাদ
            </button>
        @endif
        <div class="dropdown-divider"></div>
        <button type="button" id="btnReject-{{ $user->id }}" class="{{ $item }} text-danger" onclick="openRejectModal({{ $user->id }}, @js($user->name))">
            <i class="fa-solid fa-ban" aria-hidden="true"></i> {{ $user->reg_status === 'rejected' ? 'বাতিলের কারণ বদলান' : 'আবেদন বাতিল' }}
        </button>
        <button type="button" class="{{ $item }} text-danger" onclick="ajaxDeleteUser({{ $user->id }}, @js($user->name))">
            <i class="fa-solid fa-trash-can" aria-hidden="true"></i> স্থায়ীভাবে মুছুন
        </button>
    </div>
</div>
