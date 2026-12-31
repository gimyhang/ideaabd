@extends('layouts.admin')

@section('title', $user->name . ' — আবেদনের বিস্তারিত')
@section('heading', 'নিবন্ধন')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.registrations.index') }}" class="text-decoration-none">নিবন্ধন</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ $user->name }}</li>
@endsection

@section('actions')
    <div class="d-flex gap-2 align-items-center flex-wrap">
        @include('admin.registrations.print-actions')
        @if($user->reg_status === 'approved' && \App\Support\AccountRole::has($user, 'author') && auth()->user()->hasPermission('users.manage'))
            @php
                $authorRec = $user->getAuthorRecord();
            @endphp
            <form action="{{ route('admin.registrations.sync-author', $user) }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-bold shadow-xs">
                    <i class="fa-solid fa-arrows-rotate me-1"></i> তালিকায় যোগ করুন
                </button>
            </form>
            @if($authorRec && $authorRec->slug)
                <a href="{{ route('authors.show', $authorRec->slug) }}" target="_blank" rel="noopener" class="btn btn-outline-info btn-sm rounded-pill px-3 fw-semibold">
                    তালিকা দেখুন
                </a>
            @endif
        @endif
        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-outline-primary rounded-pill px-3 btn-sm">
            প্রোফাইল সম্পাদনা
        </a>
        <a href="{{ route('admin.registrations.index') }}" class="btn btn-outline-secondary rounded-pill px-3 btn-sm">
            অনুরোধে ফিরুন
        </a>
    </div>
@endsection

@section('content')
@php
    $mainRole = \App\Support\AccountRole::main($user);
    $canManage = auth()->user()->hasPermission('users.manage');
    $held = array_map(\App\Support\AccountRole::label(...), array_diff(\App\Support\AccountRole::granted($user), [$mainRole]));
    $letterOpen = $user->reg_status === 'pending' && $user->appointmentLetter?->released_at;
    $menu = ['pending' => 'অপেক্ষমাণ'] + (\App\Support\Appointment::appliesTo($user) ? ['preliminary' => 'নিয়োগপত্র পাঠান'] : []) + ['approved' => 'অনুমোদিত'];
@endphp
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
                <div class="mb-2">@include('admin.registrations.role-badges')</div>
                <p class="text-muted small mb-2"><i class="fa-regular fa-envelope me-1"></i>{{ $user->email }}</p>
                <p class="text-muted small mb-3 font-monospace"><i class="fa-solid fa-phone me-1"></i>{{ $user->phone }}</p>

                @if($user->reg_status === 'pending')
                    <span class="badge bg-warning text-dark px-3 py-2 mb-3 rounded-pill">অপেক্ষমাণ</span>
                @elseif($user->reg_status === 'approved')
                    <span class="badge bg-success px-3 py-2 mb-3 rounded-pill">অনুমোদিত</span>
                @else
                    <span class="badge bg-danger px-3 py-2 mb-3 rounded-pill">বাতিল হয়েছে</span>
                @endif

                <small class="text-muted d-block">নিবন্ধনের তারিখ:<br>{{ $user->created_at ? \App\Support\Bn::digits($user->created_at->locale('bn')->translatedFormat('j F Y')) : '—' }}</small>
            </div>
        </div>

        @if(\App\Support\AccountRole::has($user, 'seller'))
            <div class="col-12 order-last">{!! \App\Support\SellerOffice::html($user) !!}</div>
        @endif

        {{-- Details card --}}
        <div class="col-md-8">
            <div class="card border-0 shadow-sm h-100 rounded-4 bg-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                        <h6 class="fw-bold text-muted text-uppercase mb-0" style="font-size:.75rem;letter-spacing:.05em">আবেদনের তথ্য</h6>
                        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-sm btn-outline-secondary py-0.5 px-2.5 rounded-pill" style="font-size: 12px;">
                            সম্পাদনা
                        </a>
                    </div>
                    
                    @include('admin.registrations.summary')

                    @if($canManage)
                    <hr class="my-4">
                    <h6 class="fw-bold text-dark mb-3">অনুমোদন ও কাজ</h6>
                    <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
                        {{-- A seller is approved from the status menu, here as on the list; the others with one button --}}
                        @if($mainRole === 'seller')
                            <form method="POST" action="{{ route('admin.registrations.status', $user) }}" class="flex-grow-1">
                                @csrf
                                <div class="input-group">
                                    <select name="status" class="form-select" aria-label="অনুমোদনের অবস্থা">
                                        @if($user->reg_status === 'rejected')<option value="" selected disabled>বাতিল</option>@endif
                                        @foreach($menu as $value => $label)
                                            <option value="{{ $value }}" @selected($user->reg_status !== 'rejected' && $value === ($letterOpen && isset($menu['preliminary']) ? 'preliminary' : $user->reg_status))>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-success fw-bold">অবস্থা বদলান</button>
                                </div>
                                @include('admin.registrations.keep-roles')
                            </form>
                        @elseif($user->reg_status !== 'approved')
                            <form method="POST" action="{{ route('admin.registrations.approve', $user) }}" class="flex-grow-1">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-success w-100 rounded-pill fw-bold"><i class="fa-solid fa-check me-1"></i>অনুমোদন করে জানান</button>
                                @include('admin.registrations.keep-roles')
                            </form>
                        @endif

                        {{-- Reject Button (Collapse trigger) --}}
                        @if($mainRole === 'buyer')
                            <a href="{{ route('admin.ecommerce-orders', ['customer' => $user->id]) }}" class="btn btn-primary flex-grow-1 rounded-pill fw-semibold"><i class="fa-solid fa-bag-shopping me-1"></i>অর্ডার দেখুন</a>
                        @else
                        <button type="button" class="btn {{ $user->reg_status === 'rejected' ? 'btn-outline-danger' : 'btn-danger' }} flex-grow-1 rounded-pill fw-semibold" data-bs-toggle="collapse" data-bs-target="#rejectForm">
                            <i class="fa-solid fa-times me-1"></i>{{ $user->reg_status === 'rejected' ? 'বাতিলের কারণ বদলান' : 'অনুরোধ বাতিল' }}
                        </button>
                        @endif

                        {{-- Edit Button --}}
                        <a href="{{ route('admin.registrations.edit', $user) }}" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold">
                            সম্পাদনা
                        </a>

                        {{-- Delete Button --}}
                        @if(auth()->user()->isAdmin())
                        <form method="POST" action="{{ route('admin.registrations.cancel', $user) }}" 
                              data-confirm="{{ $user->name }} এর আবেদন ও অ্যাকাউন্ট মুছবেন? বিল, অর্ডার, বই বা লেখা থাকলে অ্যাকাউন্ট বন্ধ হবে, কিন্তু সেই রেকর্ড থাকবে।" data-confirm-title="অ্যাকাউন্ট মুছুন">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger rounded-pill px-4">
                                চিরতরে মুছুন
                            </button>
                        </form>
                        @endif
                    </div>

                    {{-- Collapsible Rejection Form --}}
                    <div id="rejectForm" class="collapse">
                        <form method="POST" action="{{ route('admin.registrations.reject', $user) }}" class="p-3 bg-light rounded-4 border border-danger-subtle">
                            @csrf @method('PATCH')
                            <label class="form-label fw-bold small text-danger">বাতিলের কারণ <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control mb-2 rounded-3" rows="3" required maxlength="500" placeholder="কেন বাতিল করা হচ্ছে লিখুন। কারণটি আবেদনকারীকে ইমেইলে জানানো হবে।">{{ $user->rejection_reason ?? '' }}</textarea>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#rejectForm">ফিরে যান</button>
                                <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4 fw-bold">বাতিল নিশ্চিত করুন</button>
                            </div>
                        </form>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
