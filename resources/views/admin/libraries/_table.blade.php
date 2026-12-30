{{-- Table + pagination for the library registry; rendered on page load and by the AJAX refresh. --}}
<div class="card border-0 shadow-2xs rounded-4 bg-white overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-lib-custom">
            <thead>
                <tr>
                    <th class="ps-3" style="width: 40px;"><input type="checkbox" class="form-check-input" id="libCheckAll" aria-label="সব বাছুন"></th>
                    <th>লাইব্রেরি</th>
                    <th>প্রতিনিধি</th>
                    <th>অবস্থান</th>
                    <th>পাঠক / বই</th>
                    <th>বরাদ্দ</th>
                    <th>রসিদ</th>
                    <th>অনুমোদন</th>
                    <th class="pe-3 text-end" style="width: 140px;">কাজ</th>
                </tr>
            </thead>
            <tbody>
                @forelse($libraries as $lib)
                    @php
                        $fd = $lib->form_data ?? [];
                        $isApproved = in_array($lib->status, ['confirmed', 'selected', 'approved'], true);
                        $allocated = intval($fd['books_allocated'] ?? 0);
                        $dispatchedDate = $fd['dispatched_date'] ?? null;
                        $receivedCount = intval($fd['received_books_count'] ?? 0);
                        $receivedDate = $fd['received_date'] ?? null;
                        $ackStatus = $lib->acknowledgment_status;
                        $libName = $lib->institution_or_org ?: ($fd['library_name'] ?? 'Library');
                        $libType = $fd['library_type'] ?? ($lib->designation_or_class ?: 'Public Library');
                        $bookItems = $fd['allocated_books_list'] ?? [];
                    @endphp
                    <tr id="row-lib-{{ $lib->id }}">
                        <td class="ps-3"><input type="checkbox" class="form-check-input lib-row-check" value="{{ $lib->id }}" aria-label="Select {{ $lib->institution_or_org }}"></td>

                        {{-- Library Name & Type --}}
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-3 bg-success-subtle text-success p-2 flex-shrink-0 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                    <i class="fa-solid fa-landmark"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark" style="font-size: 14px;">{{ $libName }}</div>
                                    <div class="d-flex align-items-center gap-1.5 flex-wrap mt-0.5">
                                        <span class="badge bg-light text-secondary border px-1.5 py-0.5" style="font-size: 12px;">{{ $libType }}</span>
                                        @if(!empty($fd['established_year']))
                                            <span class="badge bg-light text-muted border px-1.5 py-0.5" style="font-size: 12px;">প্রতিষ্ঠা: {{ $fd['established_year'] }}</span>
                                        @endif
                                        <span class="text-muted small font-monospace" style="font-size: 12px;">#{{ $lib->registration_number }}</span>
                                    </div>
                                </div>
                            </div>
                        </td>

                        {{-- Representative & Contact --}}
                        <td>
                            <div class="fw-semibold text-dark">{{ $lib->name }}</div>
                            <div class="small">
                                <a href="tel:{{ $lib->phone }}" class="text-decoration-none text-muted hover-success fw-medium">
                                    <i class="fa-solid fa-phone me-1 text-success small"></i>{{ $lib->phone }}
                                </a>
                            </div>
                            @if($lib->email)
                                <div class="text-muted small" style="font-size: 12px;">{{ $lib->email }}</div>
                            @endif
                        </td>

                        {{-- Location & Address --}}
                        <td>
                            <div class="fw-semibold text-dark small">
                                {{ $lib->district ?? '—' }}{{ $lib->thana ? ', ' . $lib->thana : '' }}
                            </div>
                            <div class="text-muted small text-truncate" style="max-width: 180px; font-size: 12px;" title="{{ $lib->address }}">
                                {{ !empty($fd['division']) ? $fd['division'] . ' • ' : '' }}{{ $lib->address }}
                            </div>
                        </td>

                        {{-- Readers / Current Books --}}
                        <td>
                            <div class="small">
                                <span class="text-muted">পাঠক:</span> <span class="fw-semibold text-dark">{{ \App\Support\Bn::text($fd['reader_count'] ?? '—') }}</span>
                            </div>
                            <div class="small text-muted" style="font-size: 12px;">
                                এখন বই আছে: <span class="fw-medium text-dark">{{ \App\Support\Bn::text($fd['current_book_count'] ?? '—') }}</span>
                            </div>
                            @php
                                $hasPrev = ($fd['has_previous_books'] ?? '') === 'হ্যাঁ' || ($fd['has_previous_books'] ?? '') === 'yes' || (!empty($lib->has_previous_books) && $lib->has_previous_books !== 'না');
                            @endphp
                            <div class="mt-1">
                                @if($hasPrev)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-1.5 py-0.5" style="font-size: 12px;" title="আগের বছর বই পেয়েছে">
                                        আগে পাওয়া বই: <strong>{{ \App\Support\Bn::text($fd['previous_books_count'] ?? ($lib->previous_books_count ?? '—')) }}</strong> ({{ $fd['previous_books_year'] ?? ($lib->previous_books_year ?? '') }})
                                    </span>
                                @else
                                    <span class="badge bg-light text-muted border px-1.5 py-0.5" style="font-size: 12px;">
                                        আগে বই নেয়নি
                                    </span>
                                @endif
                            </div>
                        </td>

                        {{-- Allocation & Dispatch Info --}}
                        <td>
                            @if($allocated > 0)
                                <div class="fw-bold text-success fs-6">
                                    {{ $allocated }} <span class="small fw-normal text-muted">বই</span>
                                    @if(count($bookItems) > 0)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill ms-1" style="font-size: 12px;">{{ \App\Support\Bn::text(count($bookItems)) }} টি শিরোনাম</span>
                                    @endif
                                </div>
                                <div class="text-muted small" style="font-size: 12px;">
                                    <i class="fa-regular fa-calendar-check me-1"></i>{{ \App\Support\Bn::text($dispatchedDate ? date('d M, Y', strtotime($dispatchedDate)) : 'No date') }}
                                </div>
                                @if(!empty($fd['dispatch_tracking_no']))
                                    <span class="badge bg-light text-muted border px-1.5 py-0.5 mt-0.5" style="font-size: 12px;">ট্র্যাকিং: {{ $fd['dispatch_tracking_no'] }}</span>
                                @endif
                            @else
                                <span class="badge bg-light text-muted border">বরাদ্দ হয়নি</span>
                            @endif
                        </td>

                        {{-- Acknowledgment Info --}}
                        <td>
                            @if($ackStatus === 'acknowledged')
                                <span class="badge-ack-received d-inline-flex align-items-center gap-1 mb-1">
                                    <i class="fa-solid fa-circle-check text-success"></i> পেয়েছে ({{ \App\Support\Bn::text($receivedCount ?: $allocated) }} বই)
                                </span>
                                @if($receivedDate)
                                    <div class="text-muted small" style="font-size: 12px;">
                                        {{ \App\Support\Bn::text(date('d M, Y', strtotime($receivedDate))) }}
                                    </div>
                                @endif
                            @elseif($allocated > 0)
                                <span class="badge-ack-dispatched d-inline-flex align-items-center gap-1">
                                    <i class="fa-solid fa-truck-fast"></i> পাঠানো হয়েছে (প্রাপ্তি বাকি)
                                </span>
                            @else
                                <span class="badge-ack-pending">বরাদ্দ বাকি</span>
                            @endif
                        </td>

                        {{-- Approval Status --}}
                        <td>
                            <button type="button" class="btn btn-sm rounded-pill px-2.5 py-1 fw-semibold {{ $isApproved ? 'btn-success-subtle text-success border-success-subtle' : 'btn-warning-subtle text-warning border-warning-subtle' }}"
                                    onclick="toggleApproval('{{ $lib->id }}', this)" title="চাপ দিলে অবস্থা বদলাবে">
                                <i class="fa-solid {{ $isApproved ? 'fa-circle-check' : 'fa-hourglass-half' }} me-1"></i>
                                <span>{{ $isApproved ? 'অনুমোদিত' : 'অপেক্ষমাণ' }}</span>
                            </button>
                        </td>

                        {{-- Action Buttons --}}
                        <td class="pe-3 text-end">
                            <div class="d-inline-flex align-items-center gap-1">
                                {{-- 1. Dispatch Modal Button (Itemized Books Entry) --}}
                                <button type="button" class="btn btn-sm btn-outline-success btn-action-icon" title="বই বরাদ্দ ও তালিকা"
                                        onclick='openDispatchModal("{{ $lib->id }}", "{{ addslashes($libName) }}", "{{ $allocated }}", "{{ $dispatchedDate }}", "{{ addslashes($fd['dispatch_tracking_no'] ?? '') }}", "{{ addslashes($fd['dispatch_notes'] ?? '') }}", {{ json_encode($bookItems) }})'>
                                    <i class="fa-solid fa-boxes-stacked"></i>
                                </button>

                                {{-- 2. Acknowledgment Button --}}
                                <button type="button" class="btn btn-sm btn-outline-primary btn-action-icon" title="প্রাপ্তি যাচাই"
                                        onclick='openAckModal("{{ $lib->id }}", "{{ addslashes($libName) }}", "{{ $allocated }}", "{{ $receivedCount ?: $allocated }}", "{{ $receivedDate }}", "{{ addslashes($fd['acknowledgment_notes'] ?? '') }}")'>
                                    <i class="fa-solid fa-signature"></i>
                                </button>

                                {{-- 3. Print / Preview Application Form (PDF View) --}}
                                <a href="{{ route('admin.libraries.print', $lib->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success btn-action-icon" title="ফরম দেখুন ও প্রিন্ট">
                                    <i class="fa-solid fa-file-invoice"></i>
                                </a>

                                {{-- 4. Direct Download PDF --}}
                                <a href="{{ route('admin.libraries.pdf', $lib->id) }}" class="btn btn-sm btn-outline-danger btn-action-icon" title="ফরমের PDF নামান">
                                    <i class="fa-solid fa-file-pdf"></i>
                                </a>

                                {{-- 5. Details Modal --}}
                                <button type="button" class="btn btn-sm btn-light border btn-action-icon" title="পুরো প্রোফাইল ও বইয়ের তালিকা"
                                        onclick="openDetailsModal({{ json_encode($lib) }})">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-book-open-reader fs-1 text-secondary mb-3 d-block opacity-50"></i>
                            <div class="fw-semibold fs-6">এই বাছাইয়ে কোনো পাঠাগার নেই।</div>
                            <small class="text-muted">একটি বাছাই মুছুন বা অন্য শব্দে খুঁজুন।</small>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($libraries->hasPages())
        <div class="card-footer bg-white border-top p-3 d-flex align-items-center justify-content-between">
            <div class="small text-muted">
                দেখানো হচ্ছে {{ \App\Support\Bn::text($libraries->firstItem()) }} to {{ \App\Support\Bn::text($libraries->lastItem()) }} of {{ \App\Support\Bn::text($libraries->total()) }} টি পাঠাগার
            </div>
            <div>{{ $libraries->withPath(route('admin.libraries.index'))->links('pagination::bootstrap-5') }}</div>
        </div>
    @endif
</div>
