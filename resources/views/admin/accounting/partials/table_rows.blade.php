@php
    // The short codes the controller hands over, in the words the admin reads
    $words = ['SELLER' => 'সেলার', 'INC' => 'আয়', 'EXP' => 'খরচ', 'CASH' => 'নগদ খাতা', 'EXPENSE' => 'খরচ', 'ORD' => 'অর্ডার', 'ONLINE' => 'অনলাইন', 'POS' => 'কাউন্টার', 'STALL' => 'স্টল', 'BILL' => 'বিল', 'STORE' => 'সেলার বিল', 'PUR' => 'ক্রয়', 'SUPPLIER' => 'সরবরাহকারী', 'QUOT' => 'কোটেশন', 'QUOTATION' => 'কোটেশন', 'CHAL' => 'চালান', 'CHALLAN' => 'চালান', 'TEND' => 'টেন্ডার', 'TENDER' => 'টেন্ডার', 'INV' => 'ইনভয়েস', 'INVOICE' => 'ইনভয়েস'];
@endphp
@forelse ($records as $item)
    @php
        $hasDue = (float)$item->due_amount > 0.001;
        $isPaid = ($item->payment_status === 'paid');
        $isPartial = ($item->payment_status === 'partial');
    @endphp
    <tr class="align-middle record-row {{ $hasDue ? 'has-due' : '' }}" id="row-{{ $item->global_id }}" style="border-bottom: 1px solid #f1f5f9;">
        {{-- 1. Date & Channel --}}
        <td class="ps-4 py-3.5" style="width: 140px;">
            <div class="fw-bold text-dark font-monospace" style="font-size: 13px;">
                {{ \App\Support\Bn::text($item->date ? $item->date->format('d M, Y') : '—') }}
            </div>
            <div class="mt-1 d-flex align-items-center gap-1.5 flex-wrap">
                <span class="badge {{ $item->channel_badge_class }} rounded-pill px-2 py-0.5" style="font-size: 12px; border: 1px solid rgba(0,0,0,0.06);">
                    <i class="{{ $item->doc_icon }} me-1"></i>{{ $words[$item->channel_label] ?? $item->channel_label }}
                </span>
            </div>
        </td>

        {{-- 2. Document # & Ref --}}
        <td class="py-3.5 px-3" style="width: 175px;">
            <div class="d-flex align-items-center gap-1.5">
                @if($item->view_url)
                    <a href="{{ $item->view_url }}" class="fw-bold text-primary font-monospace text-decoration-none hover-underline" style="font-size: 13px;" title="বিস্তারিত দেখুন">
                        {{ $item->doc_no }}
                    </a>
                @else
                    <span class="fw-bold text-dark font-monospace" style="font-size: 13px;">{{ $item->doc_no }}</span>
                @endif
            </div>

            <div class="small text-muted mt-0.5 d-flex align-items-center gap-1 flex-wrap" style="font-size: 12px;">
                <span class="badge {{ $item->stream_badge_class }} px-1.5 py-0.5 rounded-pill fw-semibold" style="border: 1px solid rgba(0,0,0,0.06);">{{ $words[$item->stream_label] ?? $item->stream_label }}</span>
                @if($item->reference_no)
                    <span class="text-truncate d-inline-block align-middle" style="max-width: 110px;" title="Ref: {{ $item->reference_no }}">
                        সূত্র: {{ $item->reference_no }}
                    </span>
                @endif
            </div>

            {{-- Synced Online Order Badge --}}
            @if($item->is_online_order && $item->is_synced && $item->stream !== 'online')
                <div class="mt-1">
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5" style="font-size: 12px; border: 1px solid #bbf7d0;" title="অনলাইন অর্ডার মেলানো">
                        <i class="fa-solid fa-link me-1"></i>অর্ডার নম্বর {{ $item->online_order_number }}
                    </span>
                </div>
            @endif
        </td>

        {{-- 3. Client / Party / Stakeholder --}}
        <td class="py-3.5 px-3" style="min-width: 200px;">
            <div class="fw-bold text-dark fs-6">
                {{ $item->party_name }}
            </div>
            @if($item->party_org)
                <div class="text-muted small text-truncate mt-0.5" style="font-size: 12px; max-width: 220px;" title="{{ $item->party_org }}">
                    <i class="fa-regular fa-building me-1 opacity-75"></i>{{ $item->party_org }}
                </div>
            @endif
            @if($item->party_phone)
                <div class="text-muted small font-monospace mt-0.5" style="font-size: 12px;">
                    <i class="fa-solid fa-phone me-1 text-success opacity-75"></i><a href="tel:{{ $item->party_phone }}" class="text-muted text-decoration-none">{{ $item->party_phone }}</a>
                </div>
            @endif
        </td>

        {{-- 4. Description / Item Summary --}}
        <td class="py-3.5 px-3" style="min-width: 180px;">
            <div class="text-dark small fw-medium d-flex align-items-center gap-1.5" style="font-size: 12.5px;">
                <span class="badge bg-light text-dark border rounded-pill px-2 py-0.5" style="font-size: 12px; border: 1px solid #cbd5e1;">
                    {{ $item->category_label }}
                </span>
                <span class="text-muted" style="font-size: 12px;">({{ \App\Support\Bn::text($item->items_count) }}টি)</span>
            </div>
            <div class="text-muted small text-truncate mt-1" style="max-width: 240px; font-size: 12px;" title="{{ $item->items_summary }}">
                {{ $item->items_summary }}
            </div>
            @if($tag = in_array($item->channel, ['online', 'online_invoiced', 'institutional', 'offline_bill'], true) ? \App\Support\PreOrders::tag($item->channel === 'online_invoiced' ? \App\Support\PreOrders::find('invoice-' . $item->id) : $item->raw_model) : null)
                <a href="{{ route('admin.accounting.pre-orders.index', ['tab' => 'all', 'q' => $item->channel === 'online_invoiced' ? $item->raw_model->reference_no : $item->doc_no]) }}" class="badge bg-info-subtle text-info-emphasis border border-info-subtle text-decoration-none mt-1">{{ $tag }}</a>
            @endif
            @if($item->notes)
                <div class="text-secondary small fst-italic text-truncate mt-0.5" style="max-width: 240px; font-size: 12px;" title="{{ $item->notes }}">
                    <i class="fa-regular fa-comment-dots me-1"></i>{{ $item->notes }}
                </div>
            @endif
        </td>

        {{-- 5. Grand Total (৳) --}}
        <td class="py-3.5 px-3 text-end font-monospace fw-bold fs-6 {{ $item->stream === 'expense' ? 'text-danger' : 'text-dark' }}" style="width: 120px;">
            <span class="currency-symbol">৳</span>{{ \App\Support\Bn::text(number_format($item->total_amount, 2)) }}
        </td>

        {{-- 6. Paid (৳) --}}
        <td class="py-3.5 px-3 text-end font-monospace fw-bold text-success" style="width: 115px;" id="paid-{{ $item->global_id }}">
            @if($item->proposal_status)
                <span class="text-muted small">—</span>
            @else
                <span class="currency-symbol">৳</span>{{ \App\Support\Bn::text(number_format($item->paid_amount, 2)) }}
            @endif
        </td>

        {{-- 7. Due (৳) --}}
        <td class="py-3.5 px-3 text-end font-monospace fw-bold {{ $hasDue ? 'text-danger' : 'text-muted' }}" style="width: 115px;" id="due-{{ $item->global_id }}">
            @if($hasDue)
                <span class="currency-symbol">৳</span>{{ \App\Support\Bn::text(number_format($item->due_amount, 2)) }}
            @else
                <span class="text-muted small">—</span>
            @endif
        </td>

        {{-- 8. Payment Status & Method --}}
        <td class="py-3.5 px-3 text-center" style="width: 130px;" id="status-{{ $item->global_id }}">
            @if($item->proposal_status)
                @php
                    $proposalBadge = match($item->proposal_status) {
                        'sent' => 'bg-primary-subtle text-primary border-primary-subtle',
                        'accepted' => 'bg-success-subtle text-success border-success-subtle',
                        'rejected' => 'bg-danger-subtle text-danger border-danger-subtle',
                        'expired' => 'bg-secondary-subtle text-secondary border-secondary-subtle',
                        'converted' => 'bg-info-subtle text-info border-info-subtle',
                        default => 'bg-light text-dark border-secondary-subtle',
                    };
                    $proposalLabel = match($item->proposal_status) {
                        'sent' => 'পাঠানো হয়েছে',
                        'accepted' => 'গৃহীত',
                        'rejected' => 'বাতিল',
                        'expired' => 'মেয়াদ শেষ',
                        'converted' => 'বিল হয়েছে',
                        default => 'খসড়া',
                    };
                @endphp
                <span class="badge {{ $proposalBadge }} border rounded-pill px-2.5 py-1">{{ $proposalLabel }}</span>
            @elseif(in_array($item->payment_status, ['cancelled', 'refunded', 'voided'], true))
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2.5 py-1">{{ $item->payment_status === 'refunded' ? 'টাকা ফেরত' : 'বাতিল' }}</span>
            @elseif($isPaid)
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1" style="border: 1px solid #bbf7d0;">
                    <i class="fa-solid fa-circle-check me-1"></i>পরিশোধিত
                </span>
            @elseif($isPartial)
                <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2.5 py-1" style="border: 1px solid #fed7aa;">
                    <i class="fa-solid fa-clock-rotate-left me-1"></i>আংশিক
                </span>
            @else
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1" style="border: 1px solid #fecdd3 !important;">
                    <i class="fa-solid fa-circle-exclamation me-1"></i>অপরিশোধিত
                </span>
            @endif
            @php
                $methodKey = strtolower((string) $item->payment_method);
                $methodEn = match($methodKey) {
                    'cash' => 'নগদ টাকা',
                    'bkash' => 'বিকাশ',
                    'nagad' => 'নগদ (Nagad)',
                    'bank', 'bank transfer' => 'ব্যাংক',
                    'cod' => 'COD',
                    'cheque' => 'চেক',
                    default => ($item->payment_method ?: 'নগদ টাকা'),
                };
            @endphp
            @unless($item->proposal_status)
                <div class="small text-muted mt-1 font-monospace" style="font-size: 12px;">{{ $methodEn }}</div>
            @endunless
        </td>

        {{-- 9. Actions --}}
        <td class="py-3.5 pe-4 text-center" style="width: 140px;">
            <div class="btn-group btn-group-sm rounded-pill p-0.5 bg-light border shadow-2xs" style="border: 1px solid #e2e8f0;">
                {{-- Quick Pay Trigger (if due > 0) --}}
                @if($hasDue && !$item->proposal_status && ($item->channel === 'institutional' || $item->channel === 'offline_bill' || $item->channel === 'online' || $item->channel === 'online_invoiced'))
                    @php
                        $targetType = ($item->channel === 'offline_bill') ? 'bill' : (($item->channel === 'online') ? 'order' : 'invoice');
                    @endphp
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2 py-1" 
                            onclick="openUniversalQuickPayModal('{{ $targetType }}', {{ $item->id }}, '{{ $item->doc_no }}', {{ $item->due_amount }}, '{{ addslashes($item->party_name) }}')" 
                            title="টাকা নিন" aria-label="টাকা নিন" style="border: 1px solid #86efac;">
                        <i class="fa-solid fa-hand-holding-dollar"></i>
                    </button>
                @endif

                {{-- Sync to Invoice for Unsynced Online Order --}}
                @if($item->can_sync_invoice && $item->sync_url)
                    <form action="{{ $item->sync_url }}" method="POST" class="d-inline" data-confirm="এই অনলাইন অর্ডারের বিল বানাবেন?">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill px-2 py-1" title="বিল বানান" aria-label="বিল বানান" style="border: 1px solid #93c5fd;">
                            <i class="fa-solid fa-file-circle-plus text-primary"></i>
                        </button>
                    </form>
                @endif

                {{-- View Details --}}
                @if($item->view_url)
                    <a href="{{ $item->view_url }}" class="btn btn-sm btn-outline-primary rounded-pill px-2 py-1" title="দেখুন" aria-label="দেখুন" style="border: 1px solid #93c5fd;">
                        <i class="fa-solid fa-eye"></i>
                    </a>
                @endif

                {{-- Clean bill, invoice and challan, with duplicates --}}
                @if($source = ['online' => 'order', 'online_invoiced' => 'invoice', 'institutional' => 'invoice', 'quotation' => 'invoice', 'offline_bill' => 'bill'][$item->channel] ?? null)
                    <a href="{{ route('admin.accounting.paper', ['source' => $source, 'id' => $item->id]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark rounded-pill px-2 py-1" title="বিল, ইনভয়েস, চালান ও ডুপ্লিকেট ছাপুন" aria-label="বিল, ইনভয়েস, চালান ও ডুপ্লিকেট ছাপুন">
                        <i class="fa-solid fa-print"></i>
                    </a>
                @endif

                {{-- Universal Slip --}}
                @if(!empty($item->slip_url))
                    <a href="{{ $item->slip_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1" title="স্লিপ" aria-label="স্লিপ" style="border: 1px solid #cbd5e1;">
                        <i class="fa-solid fa-receipt"></i>
                    </a>
                @endif

                {{-- Print / Document View --}}
                @if(!$source && !empty($item->print_url) && $item->print_url !== ($item->slip_url ?? null))
                    <a href="{{ $item->print_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1" title="প্রিন্ট" style="border: 1px solid #cbd5e1;">
                        <i class="fa-solid fa-print"></i>
                    </a>
                @endif

                {{-- Delete (for ledger entries) --}}
                @if($item->channel === 'ledger' && $item->delete_url)
                    <form action="{{ $item->delete_url }}" method="POST" class="d-inline" data-confirm="এই লেনদেনটি মুছে ফেলবেন?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1" title="মুছুন" aria-label="মুছুন" style="border: 1px solid #fca5a5;">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </form>
                @endif
            </div>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="9" class="text-center py-5 text-muted">
            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center p-4 mb-3" style="width: 75px; height: 75px; border: 1px solid #e2e8f0;">
                <i class="fa-solid fa-magnifying-glass fs-2 text-muted opacity-50"></i>
            </div>
            <h6 class="fw-bold text-dark mb-0">এই বাছাইয়ে কোনো লেনদেন নেই</h6>
        </td>
    </tr>
@endforelse
