<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuthorPayoutRequest;
use App\Models\Order;
use App\Support\Bn;
use App\Support\OrderFilters;
use App\Support\OrderPayment;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GatewayReportController extends Controller
{
    /** How much money came in by which way, and the orders behind it. */
    public function index(Request $request): View|StreamedResponse
    {
        $words = preg_split('/\s+/u', Bn::latin($request->string('search')->trim()->value()), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $gateway = $request->string('gateway')->value();
        // links kept from before the page changed still work
        $only = new Request(['payment' => ['success' => 'paid', 'pending' => 'due'][$request->string('status')->value()] ?? $request->string('status')->value(),
            'from' => $request->input('from_date'), 'to' => $request->input('to_date')]);
        $period = new Request(['from' => $only->input('from'), 'to' => $only->input('to')]);

        $query = OrderFilters::apply(Order::query(), $only, $words)
            ->when($gateway === 'cod', fn ($q) => $q->where(fn ($w) => $w->where('payment_method', 'cod')->orWhereNull('payment_method')))
            ->when(in_array($gateway, ['card', 'sslcommerz'], true), fn ($q) => $q->whereIn('payment_method', ['card', 'sslcommerz']))
            ->when($gateway !== '' && ! in_array($gateway, ['cod', 'card', 'sslcommerz'], true), fn ($q) => $q->where('payment_method', $gateway))
            ->latest('id');

        if ($request->boolean('export')) {
            return $this->download($query);
        }

        $paid = Order::paidSql();
        $ways = [];
        foreach (OrderFilters::apply(Order::counted(), $period, [])->selectRaw("payment_method, COUNT(*) as n, SUM({$paid}) as got, SUM(total_amount - ({$paid})) as due")->groupBy('payment_method')->get() as $r) {
            $key = $r->payment_method === 'sslcommerz' ? 'card' : ($r->payment_method ?: 'cod');
            $w = $ways[$key] ?? ['n' => 0, 'got' => 0.0, 'due' => 0.0];
            $ways[$key] = ['n' => $w['n'] + (int) $r->n, 'got' => $w['got'] + (float) $r->got, 'due' => $w['due'] + max(0.0, (float) $r->due)];
        }
        uasort($ways, fn ($a, $b) => $b['got'] <=> $a['got'] ?: $b['due'] <=> $a['due']);

        return view('admin.gateways.index', ['orders' => $query->paginate(25)->withQueryString(), 'ways' => $ways, 'gateway' => $gateway === 'sslcommerz' ? 'card' : $gateway,
            'state' => (string) $only->input('payment')]);
    }

    /** The whole list as it is filtered, not just the page on the screen. */
    private function download(\Illuminate\Database\Eloquent\Builder $query): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['তারিখ', 'অর্ডার নম্বর', 'নাম', 'মোবাইল', 'কোন পথে', 'TrxID', 'যে নম্বর থেকে', 'মোট', 'পাওয়া', 'বাকি', 'টাকার অবস্থা', 'অর্ডারের অবস্থা']);
            foreach ($query->lazy(300) as $o) {
                fputcsv($out, array_map([OrderToolsController::class, 'cell'], [$o->created_at?->format('Y-m-d H:i'), $o->order_number, $o->customer_name, $o->customer_phone,
                    OrderPayment::word($o->payment_method), $o->transaction_id, $o->payment_phone, $o->total_amount, $o->amountPaid(), $o->amountDue(), OrderPayment::STATES[OrderPayment::state($o)], $o->statusWord()]));
            }
            fclose($out);
        }, 'payments-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Display Royalty Payout Gateway Logs & Author Disbursal Transactions.
     */
    public function royaltyPayoutLogs(Request $request): View
    {
        $channel  = $request->input('channel');
        $status   = $request->input('status');
        $fromDate = $request->input('from_date');
        $toDate   = $request->input('to_date');
        $search   = $request->input('search');

        $query = AuthorPayoutRequest::with(['author', 'user', 'processor'])->latest('id');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_ref', 'like', "%{$search}%")
                  ->orWhere('account_details', 'like', "%{$search}%")
                  ->orWhereHas('author', fn($a) => $a->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        if ($channel) {
            $query->where('gateway_channel', $channel);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($fromDate) {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        $payoutLogs = (clone $query)->paginate(25)->withQueryString();

        // Gateway Disbursal Aggregations
        $stats = [
            'total_disbursed' => AuthorPayoutRequest::where('status', 'paid')->sum('net_payable_amount'),
            'bkash_payout'    => AuthorPayoutRequest::where('status', 'paid')->where(fn($q) => $q->where('payment_method', 'bkash')->orWhere('gateway_channel', 'bkash_api'))->sum('net_payable_amount'),
            'nagad_payout'    => AuthorPayoutRequest::where('status', 'paid')->where(fn($q) => $q->where('payment_method', 'nagad')->orWhere('gateway_channel', 'nagad_api'))->sum('net_payable_amount'),
            'bank_payout'     => AuthorPayoutRequest::where('status', 'paid')->where(fn($q) => $q->where('payment_method', 'bank')->orWhere('gateway_channel', 'bank_api'))->sum('net_payable_amount'),
            'total_fees'      => AuthorPayoutRequest::where('status', 'paid')->sum('gateway_fee'),
            'total_tax'       => AuthorPayoutRequest::where('status', 'paid')->sum('tax_deduction_amount'),
        ];

        return view('admin.gateways.royalty_payout_logs', compact('payoutLogs', 'stats'));
    }
}
