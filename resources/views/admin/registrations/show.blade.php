@extends('layouts.admin')

@section('title', $user->name . ' — Registration Details')
@section('heading', 'নিবন্ধন')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.registrations.index') }}" class="text-decoration-none">Registrations</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $user->name }}</li>
@endsection

@section('actions')
    <div class="d-flex gap-2 align-items-center flex-wrap">
        @include('admin.registrations.print-actions')
        @if($user->role === 'author' || $user->reg_type === 'author')
            @php
                $authorRec = $user->getAuthorRecord();
            @endphp
            <form action="{{ route('admin.registrations.sync-author', $user) }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-bold shadow-xs">
                    <i class="fa-solid fa-arrows-rotate me-1"></i> Sync to Directory
                </button>
            </form>
            @if($authorRec && $authorRec->slug)
                <a href="{{ route('authors.show', $authorRec->slug) }}" target="_blank" class="btn btn-outline-info btn-sm rounded-pill px-3 fw-semibold">
                    Directory View
                </a>
            @endif
        @endif
        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-outline-primary rounded-pill px-3 btn-sm">
            Edit Profile
        </a>
        <a href="{{ route('admin.registrations.index') }}" class="btn btn-outline-secondary rounded-pill px-3 btn-sm">
            Back to Requests
        </a>
    </div>
@endsection

@section('content')
<div style="max-width:900px">
    <div class="row g-4">
        {{-- Profile card --}}
        <div class="col-md-4">
            <div class="card border-0 shadow-sm text-center p-4 rounded-4 bg-white">
                @php
                    $userAvatar = $user->avatar ?: ($user->reg_data['avatar'] ?? null);
                    $avatarUrl = $userAvatar ? (str_starts_with($userAvatar, 'http') ? $userAvatar : asset('storage/' . ltrim($userAvatar, '/'))) : null;
                @endphp
                @if($avatarUrl)
                    <div class="rounded-circle overflow-hidden shadow-sm border border-3 border-white mx-auto mb-3" style="width:88px;height:88px;">
                        <img src="{{ $avatarUrl }}" alt="{{ $user->name }}" class="w-100 h-100 object-fit-cover">
                    </div>
                @else
                    <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mx-auto mb-3" style="width:88px;height:88px">
                        <i class="fa-solid fa-user fa-2x text-muted"></i>
                    </div>
                @endif
                <h5 class="fw-bold mb-1 text-dark">{{ $user->name }}</h5>
                <p class="text-muted small mb-2"><i class="fa-regular fa-envelope me-1"></i>{{ $user->email }}</p>
                <p class="text-muted small mb-3 font-monospace"><i class="fa-solid fa-phone me-1"></i>{{ $user->phone }}</p>

                @if($user->reg_status === 'pending')
                    <span class="badge bg-warning text-dark px-3 py-2 mb-3 rounded-pill">Pending</span>
                @elseif($user->reg_status === 'approved')
                    <span class="badge bg-success px-3 py-2 mb-3 rounded-pill">Approved</span>
                @else
                    <span class="badge bg-danger px-3 py-2 mb-3 rounded-pill">Rejected</span>
                @endif

                <small class="text-muted d-block">Registered On:<br>{{ $user->created_at ? $user->created_at->format('d M Y, h:i A') : 'N/A' }}</small>
            </div>
        </div>

        @if($user->role === 'seller' || $user->reg_type === 'seller')
            <div class="col-12 order-last">@include('admin.partials.seller-office', ['seller' => $user])</div>
        @endif

        {{-- Details card --}}
        <div class="col-md-8">
            <div class="card border-0 shadow-sm h-100 rounded-4 bg-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                        <h6 class="fw-bold text-muted text-uppercase mb-0" style="font-size:.75rem;letter-spacing:.05em">Submitted Application Data</h6>
                        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-sm btn-outline-secondary py-0.5 px-2.5 rounded-pill" style="font-size: 12px;">
                            Edit
                        </a>
                    </div>
                    
                    @include('admin.registrations.summary')

                    <hr class="my-4">
                    <h6 class="fw-bold text-dark mb-3">Administrative Actions & Approval Control</h6>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        {{-- Approve Button --}}
                        <form method="POST" action="{{ route('admin.registrations.approve', $user) }}" class="flex-grow-1">
                            @csrf @method('PATCH')
                            <button type="submit" class="btn {{ $user->reg_status === 'approved' ? 'btn-outline-success' : 'btn-success' }} w-100 rounded-pill fw-bold">
                                <i class="fa-solid fa-check me-1"></i>{{ $user->reg_status === 'approved' ? 'Approved (Re-approve)' : 'Approve & Notify User' }}
                            </button>
                        </form>

                        {{-- Reject Button (Collapse trigger) --}}
                        <button type="button" class="btn {{ $user->reg_status === 'rejected' ? 'btn-outline-danger' : 'btn-danger' }} flex-grow-1 rounded-pill fw-semibold" data-bs-toggle="collapse" data-bs-target="#rejectForm">
                            <i class="fa-solid fa-times me-1"></i>{{ $user->reg_status === 'rejected' ? 'Update Rejection Reason' : 'Decline / Reject Request' }}
                        </button>

                        {{-- Edit Button --}}
                        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold">
                            Edit
                        </a>

                        {{-- Delete Button --}}
                        <form method="POST" action="{{ route('admin.registrations.cancel', $user) }}" 
                              data-confirm="Are you sure you want to permanently delete the registration and account for {{ addslashes($user->name) }}?" data-confirm-title="Delete Account">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger rounded-pill px-4">
                                Delete Permanently
                            </button>
                        </form>
                    </div>

                    {{-- Collapsible Rejection Form --}}
                    <div id="rejectForm" class="collapse">
                        <form method="POST" action="{{ route('admin.registrations.reject', $user) }}" class="p-3 bg-light rounded-4 border border-danger-subtle">
                            @csrf @method('PATCH')
                            <label class="form-label fw-bold small text-danger">Rejection Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control mb-2 rounded-3" rows="3" required placeholder="State reason for declining registration (user will be notified)...">{{ $user->rejection_reason ?? '' }}</textarea>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#rejectForm">Cancel</button>
                                <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4 fw-bold">Confirm Decline</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
