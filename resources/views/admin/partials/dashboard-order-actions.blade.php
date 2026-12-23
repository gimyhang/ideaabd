{{--
    The buttons for one order on the dashboard (pending-orders pane and the Recent Orders table).
    The next step comes from App\Support\OrderPayment::NEXT, the same table the orders page uses, so the two pages
    never offer different steps. public/js/admin-dashboard-orders.js redraws these from the server's answer.
    Each button shows only when the signed-in staff member has the right for it (the server checks again).
    $compact = true: the Recent Orders table (icons only, no delete).
--}}
@php
    $u        = auth()->user();
    $canMove  = (bool) $u?->hasPermission('orders.manage');
    $canStop  = (bool) $u?->hasPermission('orders.cancel_refund');
    $canPrint = (bool) $u?->hasPermission('orders.invoice_generate');
    $st       = \App\Http\Controllers\AdminController::dashboardOrderState($order);
    $compact  = $compact ?? false;
@endphp
<div class="dord {{ $compact ? 'dord--compact' : '' }}" data-dash-order="{{ $order->id }}" data-status="{{ $order->status }}" data-no="{{ $order->order_number ?? $order->id }}">
    @if($canMove)
        <button type="button" class="dord-btn dord-btn--next" data-act="process" data-to="{{ $st['next']['status'] ?? '' }}" @if(!$st['next']) hidden @endif>
            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i><span>{{ $st['next']['label'] ?? '' }}</span>
        </button>
    @endif
    @if($canPrint)
        <a class="dord-btn dord-btn--ghost" href="{{ route('admin.ecommerce-orders.invoice', $order->id) }}" target="_blank" rel="noopener" title="ইনভয়েস দেখুন ও প্রিন্ট করুন" aria-label="ইনভয়েস">
            <i class="fa-solid fa-file-invoice" aria-hidden="true"></i>
        </a>
    @endif
    @if($canStop)
        <button type="button" class="dord-btn dord-btn--warn" data-act="reject" title="অর্ডার বাতিল করুন" aria-label="বাতিল" @if(!$st['open']) hidden @endif>
            <i class="fa-solid fa-ban" aria-hidden="true"></i>@unless($compact)<span>বাতিল</span>@endunless
        </button>
        @unless($compact)
            <button type="button" class="dord-btn dord-btn--danger" data-act="delete" title="স্থায়ীভাবে মুছে ফেলুন" aria-label="মুছুন">
                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
            </button>
        @endunless
    @endif
    @if(!$canMove && !$canStop && !$canPrint)
        <span class="text-muted small">—</span>
    @endif
</div>
