@extends('layouts.admin')

@section('title', 'বইয়ের অনুরোধ')
@section('heading', 'বইয়ের অনুরোধ')

@section('breadcrumb')
    <li class="breadcrumb-item active" aria-current="page">বইয়ের অনুরোধ</li>
@endsection

@section('actions')
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm rounded-pill px-3.5 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addRequestModal">
            নতুন অনুরোধ
        </button>
        <a href="{{ route('admin.purchases.create') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
            <i class="fa-solid fa-cart-plus me-1.5"></i> ক্রয়াদেশ
        </a>
    </div>
@endsection

@section('content')

{{-- ========================================================================= --}}
{{-- 1. REAL-TIME METRICS & STATS CARDS                                        --}}
{{-- ========================================================================= --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl">
        <a href="{{ route('admin.book-requests.index') }}" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100 transition-hover border-start border-4 border-primary">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">মোট অনুরোধ</span>
                        <h3 class="fw-bold text-dark mb-0 mt-1">{{ \App\Support\Bn::text(number_format($stats['total'])) }}</h3>
                    </div>
                    <div class="rounded-circle bg-primary-subtle text-primary p-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fa-solid fa-book-open fs-5"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl">
        <a href="{{ route('admin.book-requests.index', ['status' => 'pending']) }}" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100 transition-hover border-start border-4 border-warning">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">অপেক্ষমাণ</span>
                        <h3 class="fw-bold text-warning mb-0 mt-1">{{ \App\Support\Bn::text(number_format($stats['pending'])) }}</h3>
                    </div>
                    <div class="rounded-circle bg-warning-subtle text-warning p-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fa-solid fa-clock fs-5"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-xl">
        <a href="{{ route('admin.book-requests.index', ['status' => 'processing']) }}" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100 transition-hover border-start border-4 border-info">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">কাজ চলছে</span>
                        <h3 class="fw-bold text-info mb-0 mt-1">{{ \App\Support\Bn::text(number_format($stats['processing'])) }}</h3>
                    </div>
                    <div class="rounded-circle bg-info-subtle text-info p-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fa-solid fa-spinner fs-5"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-6 col-xl">
        <a href="{{ route('admin.book-requests.index', ['status' => 'available']) }}" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100 transition-hover border-start border-4 border-success">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">বই তৈরি আছে</span>
                        <h3 class="fw-bold text-success mb-0 mt-1">{{ \App\Support\Bn::text(number_format($stats['available'])) }}</h3>
                    </div>
                    <div class="rounded-circle bg-success-subtle text-success p-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fa-solid fa-circle-check fs-5"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>

    <div class="col-12 col-md-6 col-xl">
        <a href="{{ route('admin.book-requests.index', ['status' => 'closed']) }}" class="text-decoration-none">
            <div class="card border-0 shadow-sm rounded-4 p-3 bg-white h-100 transition-hover border-start border-4 border-secondary">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold">শেষ হয়েছে</span>
                        <h3 class="fw-bold text-secondary mb-0 mt-1">{{ \App\Support\Bn::text(number_format($stats['closed'])) }}</h3>
                    </div>
                    <div class="rounded-circle bg-secondary-subtle text-secondary p-3 d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fa-solid fa-circle-xmark fs-5"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 2. SMART SEARCH & MULTI-FILTER BAR                                        --}}
{{-- ========================================================================= --}}
<div class="card border-0 shadow-sm rounded-4 mb-4 bg-white">
    <div class="card-body p-3.5">
        <form action="{{ route('admin.book-requests.index') }}" method="GET" class="row g-2.5 align-items-center">
            
            {{-- Search Input --}}
            <div class="col-12 col-md-4">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0 bg-light" 
                           placeholder="বই, লেখক, গ্রাহক বা ফোন দিয়ে খুঁজুন" value="{{ $search }}">
                    @if($search)
                        <a href="{{ route('admin.book-requests.index', array_filter(['status' => $status, 'date_from' => $dateFrom, 'date_to' => $dateTo])) }}" class="input-group-text bg-light text-muted text-decoration-none">
                            <i class="fa-solid fa-times"></i>
                        </a>
                    @endif
                </div>
            </div>

            {{-- Status Filter --}}
            <div class="col-6 col-md-2">
                <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                    <option value="">সব অবস্থা</option>
                    <option value="pending" @selected($status === 'pending')>অপেক্ষমাণ</option>
                    <option value="processing" @selected($status === 'processing')>কাজ চলছে</option>
                    <option value="available" @selected($status === 'available')>আছে</option>
                    <option value="closed" @selected($status === 'closed')>বন্ধ</option>
                </select>
            </div>

            {{-- Date Range --}}
            <div class="col-6 col-md-2">
                <input type="date" name="date_from" class="form-control bg-light" value="{{ $dateFrom }}" placeholder="কবে থেকে" onchange="this.form.submit()">
            </div>
            <div class="col-6 col-md-2">
                <input type="date" name="date_to" class="form-control bg-light" value="{{ $dateTo }}" placeholder="কবে পর্যন্ত" onchange="this.form.submit()">
            </div>

            {{-- Actions --}}
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100 rounded-3 fw-semibold">
                    বাছাই
                </button>
                @if($search || $status || $dateFrom || $dateTo)
                    <a href="{{ route('admin.book-requests.index') }}" class="btn btn-light border rounded-3 text-danger" title="বাছাই মুছুন">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 3. MAIN TABLE & BULK ACTIONS                                              --}}
{{-- ========================================================================= --}}
<div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4">
    
    {{-- Bulk Action Bar (Hidden by default, shown when items selected) --}}
    <form id="bulkForm" action="{{ route('admin.book-requests.bulk-action') }}" method="POST">
        @csrf
        
        <div id="bulkActionBar" class="p-2.5 bg-primary-subtle border-bottom d-flex align-items-center justify-content-between px-3" style="display: none;">
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary rounded-pill px-2.5" id="selectedCountBadge">0</span>
                <span class="small fw-bold text-primary">টি অনুরোধ বাছাই করা</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <select name="bulk_action" class="form-select form-select-sm rounded-pill" style="width: 170px;" required>
                    <option value="">কাজ বাছুন</option>
                    <option value="pending">অবস্থা: অপেক্ষমাণ</option>
                    <option value="processing">অবস্থা: কাজ চলছে</option>
                    <option value="available">অবস্থা: বই আছে</option>
                    <option value="closed">অবস্থা: শেষ</option>
                    <option value="delete">বাছাই করাগুলো মুছুন</option>
                </select>
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold" onclick="handleBulkActionSubmit()">
                    প্রয়োগ করুন
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="requestsTable">
                <thead class="table-light text-muted small text-uppercase">
                    <tr>
                        <th class="ps-3" style="width: 40px;">
                            <input type="checkbox" class="form-check-input" id="selectAllCheckbox" onchange="toggleSelectAll(this)">
                        </th>
                        <th style="min-width: 220px;">বই ও লেখক</th>
                        <th style="min-width: 180px;">গ্রাহকের তথ্য</th>
                        <th style="min-width: 180px;">গ্রাহকের কথা</th>
                        <th style="min-width: 160px;">অফিসের নোট</th>
                        <th style="min-width: 140px;">অবস্থা</th>
                        <th style="min-width: 110px;">তারিখ</th>
                        <th class="text-end pe-3" style="min-width: 130px;">কাজ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $req)
                        @php
                            $cleanPhone = $req->clean_phone;
                            $waText = urlencode("Dear customer, regarding your requested book '{$req->book_title}' at Idea Prakashan.");
                        @endphp
                        <tr id="reqRow-{{ $req->id }}">
                            {{-- Checkbox --}}
                            <td class="ps-3">
                                <input type="checkbox" name="selected_ids[]" value="{{ $req->id }}" class="form-check-input row-checkbox" onchange="onRowCheckboxChange()">
                            </td>

                            {{-- Book Title & Author --}}
                            <td>
                                <div class="fw-bold text-dark fs-6 mb-0.5">
                                    <span class="text-primary fw-bold font-monospace small me-1">#{{ $req->id }}</span>
                                    {{ $req->book_title }}
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                                    @if($req->author_name)
                                        <span><i class="fa-solid fa-user-pen me-1 text-secondary"></i>{{ $req->author_name }}</span>
                                    @endif
                                    @if($req->edition)
                                        <span class="badge bg-light text-dark border"><i class="fa-solid fa-bookmark me-1 text-warning"></i>{{ $req->edition }}</span>
                                    @endif
                                </div>
                                {{-- Quick Link to check in catalog / purchase --}}
                                <div class="mt-1">
                                    <a href="{{ route('admin.books', ['search' => $req->book_title]) }}" target="_blank" rel="noopener" class="text-decoration-none small text-muted hover-primary" style="font-size: 12px;">
                                        তালিকায় দেখুন
                                    </a>
                                    <span class="text-muted mx-1">•</span>
                                    <a href="{{ route('admin.purchases.create') }}" class="text-decoration-none small text-success hover-underline" style="font-size: 12px;">
                                        <i class="fa-solid fa-cart-plus me-0.5"></i>ক্রয় লিখুন
                                    </a>
                                </div>
                            </td>

                            {{-- Customer Info --}}
                            <td>
                                <div class="fw-semibold text-dark">{{ $req->customer_name ?: 'Unnamed Customer' }}</div>
                                @if($req->customer_phone)
                                    <div class="d-flex align-items-center gap-1.5 mt-0.5">
                                        <span class="small font-monospace text-muted">{{ $req->customer_phone }}</span>
                                        <a href="tel:{{ $req->customer_phone }}" class="badge bg-primary-subtle text-primary p-1 rounded-circle text-decoration-none" title="সরাসরি কল">
                                            <i class="fa-solid fa-phone" style="font-size: 12px;"></i>
                                        </a>
                                        <a href="https://wa.me/{{ $cleanPhone }}?text={{ $waText }}" target="_blank" rel="noopener" class="badge bg-success-subtle text-success p-1 rounded-circle text-decoration-none" title="হোয়াটসঅ্যাপে লিখুন">
                                            <i class="fab fa-whatsapp" style="font-size: 12px;"></i>
                                        </a>
                                    </div>
                                @endif
                                @if($req->customer_email)
                                    <div class="small text-muted text-truncate" style="max-width: 160px;" title="{{ $req->customer_email }}">
                                        <i class="fa-solid fa-envelope me-1" style="font-size: 12px;"></i>{{ $req->customer_email }}
                                    </div>
                                @endif
                            </td>

                            {{-- Additional Info --}}
                            <td>
                                @if($req->additional_info)
                                    <div class="small text-muted line-clamp-2" style="font-size: 0.8rem; line-height: 1.4;" title="{{ $req->additional_info }}">
                                        {{ $req->additional_info }}
                                    </div>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>

                            {{-- Admin Notes --}}
                            <td>
                                <div class="d-flex align-items-center gap-1">
                                    <div class="small text-dark font-monospace line-clamp-2" style="font-size: 0.78rem;" id="notesText-{{ $req->id }}" title="{{ $req->admin_notes }}">
                                        {{ $req->admin_notes ?: 'নোট নেই' }}
                                    </div>
                                    <button type="button" class="btn btn-xs btn-light border-0 p-1 text-muted" onclick="openNotesModal({{ $req->id }}, '{{ addslashes($req->admin_notes ?? '') }}')" title="নোট বদলান">
                                        <i class="fa-solid fa-pen" style="font-size: 12px;"></i>
                                    </button>
                                </div>
                            </td>

                            {{-- Status Dropdown --}}
                            <td>
                                <select class="form-select form-select-sm rounded-pill fw-semibold {{ $req->status_badge_class }}" 
                                        style="font-size: 0.76rem;" 
                                        onchange="updateRequestStatus({{ $req->id }}, this.value, this)">
                                    <option value="pending" @selected($req->status === 'pending')>অপেক্ষমাণ</option>
                                    <option value="processing" @selected($req->status === 'processing')>কাজ চলছে</option>
                                    <option value="available" @selected($req->status === 'available')>আছে</option>
                                    <option value="closed" @selected($req->status === 'closed')>বন্ধ</option>
                                </select>
                            </td>

                            {{-- Created Date --}}
                            <td>
                                <div class="small text-dark">{{ \App\Support\Bn::text($req->created_at->format('d M, Y')) }}</div>
                                <small class="text-muted" style="font-size: 12px;">{{ \App\Support\Bn::text($req->created_at->diffForHumans()) }}</small>
                            </td>

                            {{-- Actions --}}
                            <td class="text-end pe-3">
                                <div class="d-flex align-items-center justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-light border p-1 rounded-circle shadow-xs" 
                                            onclick="openViewModal({{ json_encode($req) }})" title="বিস্তারিত দেখুন">
                                        <i class="fa-solid fa-eye text-primary" style="font-size: 12px;"></i>
                                    </button>

                                    <form action="{{ route('admin.book-requests.destroy', $req->id) }}" method="POST" 
                                          data-confirm="আপনি কি নিশ্চিত যে এই বইয়ের অনুরোধটি মুছে ফেলতে চান?" data-confirm-title="অনুরোধ ডিলিট" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-light border p-1 rounded-circle shadow-xs text-danger" title="মুছুন">
                                            <i class="fa-solid fa-trash-can" style="font-size: 12px;"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <div class="p-4">
                                    <i class="fa-solid fa-book-open fs-1 opacity-25 mb-3 d-block"></i>
                                    <h6 class="fw-bold text-dark">কোনো বইয়ের অনুরোধ নেই</h6>
                                    <p class="small text-muted mb-3">পাঠক অনুরোধ পাঠালে এখানে দেখা যাবে।</p>
                                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3.5" data-bs-toggle="modal" data-bs-target="#addRequestModal">
                                        নতুন অনুরোধ
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    {{-- Pagination Footer --}}
    @if($requests->hasPages())
        <div class="card-footer bg-white border-top py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="text-muted small">
                দেখানো হচ্ছে <strong>{{ \App\Support\Bn::text($requests->firstItem()) }} - {{ \App\Support\Bn::text($requests->lastItem()) }}</strong> of <strong>{{ \App\Support\Bn::text($requests->total()) }}</strong> টি অনুরোধ
            </div>
            <div>
                {{ $requests->links() }}
            </div>
        </div>
    @endif
</div>

{{-- ========================================================================= --}}
{{-- 4. MODAL 1: ADD NEW BOOK REQUEST MANUALLY                                 --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="addRequestModal" tabindex="-1" aria-labelledby="addRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-3 px-4">
                <h5 class="modal-title fw-bold" id="addRequestModalLabel">
                    নতুন বইয়ের অনুরোধ
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form action="{{ route('admin.book-requests.admin-store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">বইয়ের নাম <span class="text-danger">*</span></label>
                        <input type="text" name="book_title" class="form-control rounded-3" placeholder="বইয়ের পুরো নাম" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">লেখকের নাম</label>
                            <input type="text" name="author_name" class="form-control rounded-3" placeholder="লেখকের নাম">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">সংস্করণ বা বছর</label>
                            <input type="text" name="edition" class="form-control rounded-3">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">গ্রাহকের নাম</label>
                            <input type="text" name="customer_name" class="form-control rounded-3" placeholder="গ্রাহকের নাম">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">ফোন নম্বর <span class="text-danger">*</span></label>
                            <input type="text" name="customer_phone" class="form-control rounded-3 font-monospace" placeholder="01710..." required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">ই-মেইল ঠিকানা</label>
                        <input type="email" name="customer_email" class="form-control rounded-3" placeholder="customer@gmail.com">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">গ্রাহকের কথা</label>
                        <textarea name="additional_info" rows="2" class="form-control rounded-3" placeholder="বিশেষ চাহিদা বা মন্তব্য"></textarea>
                    </div>

                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">অবস্থা</label>
                            <select name="status" class="form-select rounded-3">
                                <option value="pending">অপেক্ষমাণ</option>
                                <option value="processing">কাজ চলছে</option>
                                <option value="available">আছে</option>
                                <option value="closed">বন্ধ</option>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold">অফিসের নোট</label>
                            <input type="text" name="admin_notes" class="form-control rounded-3" placeholder="অফিসের মন্তব্য">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2.5 px-4 border-top">
                    <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">বাতিল</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">অনুরোধ সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 5. MODAL 2: EDIT ADMIN NOTES                                              --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="notesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white py-2.5 px-3">
                <h6 class="modal-title fw-bold mb-0">অফিসের নোট</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <form id="notesForm" onsubmit="saveAdminNotes(event)">
                <div class="modal-body p-3">
                    <input type="hidden" id="notesReqId" value="">
                    <textarea id="notesTextarea" class="form-control rounded-3" rows="4" placeholder="নিজেদের জন্য নোট"></textarea>
                </div>
                <div class="modal-footer bg-light p-2 border-top">
                    <button type="button" class="btn btn-light btn-sm border rounded-pill px-3" data-bs-dismiss="modal">বন্ধ করুন</button>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">নোট সংরক্ষণ</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 6. MODAL 3: VIEW FULL REQUEST DETAILS                                     --}}
{{-- ========================================================================= --}}
<div class="modal fade" id="viewRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-light py-3 px-4 border-bottom">
                <h5 class="modal-title fw-bold text-dark mb-0">
                    অনুরোধের বিবরণ (#<span id="vReqId"></span>)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <span class="text-muted small fw-bold d-block">বইয়ের নাম:</span>
                    <h5 class="fw-bold text-dark mb-1" id="vBookTitle"></h5>
                    <div class="text-muted small" id="vAuthorName"></div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <span class="text-muted small d-block">গ্রাহকের নাম:</span>
                        <div class="fw-bold text-dark" id="vCustomerName"></div>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted small d-block">ফোন নম্বর:</span>
                        <div class="fw-bold text-dark font-monospace" id="vCustomerPhone"></div>
                    </div>
                    <div class="col-12" id="vEmailWrapper">
                        <span class="text-muted small d-block">ই-মেইল:</span>
                        <div class="text-dark" id="vCustomerEmail"></div>
                    </div>
                </div>

                <div class="mb-3">
                    <span class="text-muted small d-block">গ্রাহকের বাড়তি কথা:</span>
                    <div class="p-2.5 bg-light rounded-3 text-dark small" id="vAdditionalInfo"></div>
                </div>

                <div class="mb-2">
                    <span class="text-muted small d-block">অফিসের নোট:</span>
                    <div class="p-2.5 bg-warning-subtle rounded-3 text-dark small font-monospace" id="vAdminNotes"></div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2.5 px-4 border-top">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">বন্ধ করুন</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/extracted/admin-book-requests.js') }}"></script>

<link rel="stylesheet" href="{{ asset('css/extracted/admin-book-requests.css') }}">

@endsection
