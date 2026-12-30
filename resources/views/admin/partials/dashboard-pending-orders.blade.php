{{--
    Rows of the dashboard's "Pending Orders" pane. Rendered with the page and again by
    AdminController::dashboardPendingData (orders_html) when a new order arrives, so the list refreshes by itself.
--}}
@if(!auth()->user()?->hasPermission('orders.view'))
    <div class="p-4 text-center text-muted bg-white rounded-3 border">অর্ডার দেখার অনুমতি আপনার নেই।</div>
@else
    @forelse($orders as $pOrder)
        @php $pNo = $pOrder->order_number ?? $pOrder->id; @endphp
        <div class="dord-row pending-row-item" id="pendingRow-order-{{ $pOrder->id }}" data-dord-row="{{ $pOrder->id }}">
            <div class="dord-row__main">
                <div class="dord-row__top">
                    <a href="{{ route('admin.ecommerce-orders', ['search' => $pNo]) }}" class="dord-no" title="অর্ডার তালিকায় খুলুন">#{{ $pNo }}</a>
                    <span class="dord-chip" data-dord-chip="{{ $pOrder->id }}" data-tone="{{ $pOrder->status_badge }}">{{ $pOrder->statusWord() }}</span>
                    <strong class="dord-name">{{ $pOrder->customer_name ?: ($pOrder->user?->name ?: 'গ্রাহক') }}</strong>
                    <span class="dord-amt">৳{{ \App\Support\Bn::text(number_format((float) $pOrder->total_amount, 2)) }}</span>
                    <span class="dord-pay">{{ $pOrder->payment_method_label }}</span>
                </div>
                <div class="dord-row__meta">
                    <span><i class="fa-solid fa-phone" aria-hidden="true"></i>{{ $pOrder->customer_phone ?: ($pOrder->user?->phone ?: '—') }}</span>
                    <span><i class="fa-solid fa-location-dot" aria-hidden="true"></i>{{ \Illuminate\Support\Str::limit($pOrder->customer_address ?: ($pOrder->full_address ?: '—'), 35) }}</span>
                    <span><i class="fa-solid fa-book" aria-hidden="true"></i>{{ \App\Support\Bn::text($pOrder->quantity ?? 1) }} কপি{{ $pOrder->book ? ' · ' . \Illuminate\Support\Str::limit($pOrder->book->title, 30) : '' }}</span>
                    @if($pOrder->created_at)<span><i class="fa-regular fa-clock" aria-hidden="true"></i>{{ \App\Support\Bn::text($pOrder->created_at->diffForHumans()) }}</span>@endif
                </div>
            </div>
            @include('admin.partials.dashboard-order-actions', ['order' => $pOrder])
        </div>
    @empty
        <div class="p-4 text-center text-muted bg-white rounded-3 border">কোনো অপেক্ষমাণ অর্ডার নেই।</div>
    @endforelse
@endif
