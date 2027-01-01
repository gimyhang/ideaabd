<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\IdeaInvoice;
use App\Models\Order;
use App\Services\SecurityAuditService;
use App\Support\Bn;
use App\Support\OrderPayment;
use App\Support\Paper;
use App\Support\PreOrders;
use App\Support\TwinSales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The pre-order register, and the clean bill, invoice and challan of any sale. */
class PreOrderController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request)
    {
        $ready = PreOrders::ready();
        $all = PreOrders::rows();
        [$rows, $tab, $search, $book] = $this->chosen($request, $all);
        $page = max(1, $request->integer('page', 1));

        return view('admin.accounting.pre-orders', [
            'ready'   => $ready, 'tab' => $tab, 'search' => $search, 'book' => $book,
            'rows'    => new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
            'money'   => PreOrders::money($all),
            'counts'  => collect(PreOrders::TABS)->map(fn ($word, $key) => $all->filter(fn ($r) => PreOrders::inTab($r, $key))->count()),
            'books'   => PreOrders::books($all),
            'suggest' => PreOrders::suggestions(),
            'twins'   => TwinSales::find(),
            'methods' => OrderPayment::methods(),
        ]);
    }

    /** @return array{0: Collection, 1: string, 2: string, 3: string} */
    private function chosen(Request $request, Collection $all): array
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';
        $tab = isset(PreOrders::TABS[$text('tab')]) ? $text('tab') : 'open';
        $search = mb_substr($text('q'), 0, 100);
        $book = $text('book');
        if ($search !== '') {
            $tab = $text('tab') !== '' ? $tab : 'all';      // somebody looked for by name may have been served already
        }
        $needle = mb_strtolower(Bn::latin($search));
        $rows = $all->filter(fn ($r) => PreOrders::inTab($r, $tab)
            && ($book === '' || PreOrders::has($r, $book))
            && ($needle === '' || str_contains(mb_strtolower(Bn::latin(implode(' ', [$r->name, $r->phone, $r->no, $r->address, ...array_column($r->lines, 'title')]))), $needle)))->values();

        return [$rows, $tab, $search, $book];
    }

    public function export(Request $request)
    {
        [$rows] = $this->chosen($request, PreOrders::rows());

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $put = fn (array $cells) => fputcsv($out, array_map(\App\Support\Csv::cell(...), $cells));
            $put(['নম্বর', 'কোথা থেকে', 'তারিখ', 'নাম', 'মোবাইল', 'ঠিকানা', 'বই', 'কপি', 'মোট', 'পাওয়া', 'বাকি', 'দেওয়ার তারিখ', 'ডেলিভারি', 'অবস্থা']);
            foreach ($rows as $r) {
                $put([$r->no, PreOrders::SOURCE_WORDS[$r->source], $r->date, $r->name, $r->phone, $r->address,
                    collect($r->lines)->map(fn ($l) => $l['title'] . ' x' . $l['qty'])->implode('; '), $r->copies, $r->total, $r->paid, $r->due, $r->expected, $r->delivered, PreOrders::STATES[$r->state]]);
            }
            fclose($out);
        }, 'pre-orders-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** These sales are (or are not) pre-orders, and when the goods are promised for. */
    public function mark(Request $request)
    {
        abort_unless(PreOrders::ready(), 409, 'আগে ডেটাবেজ আপডেট দিন।');
        $data = $request->validate(['keys' => 'required|array|min:1|max:200', 'keys.*' => ['string', 'regex:/^(order|invoice|bill|pos)-\d+$/'],
            'answer' => 'required|in:yes,no', 'expected_on' => 'nullable|date|after:2020-01-01|before:2100-01-01'], ['keys.required' => 'অন্তত একটি অর্ডার বা বিল বাছুন।', 'expected_on.*' => 'সঠিক তারিখ দিন।']);
        $yes = $data['answer'] === 'yes';
        $done = 0;
        foreach (array_unique($data['keys']) as $key) {
            if (($sale = PreOrders::find($key)) && ($yes || !$sale instanceof \App\Models\PosSale)) {   // a counter pre-order is only ended by delivery or cancelling
                $this->note($sale, ['is_preorder' => $yes] + ($yes ? array_filter(['expected_on' => $data['expected_on'] ?? null]) : ['expected_on' => null]));
                $done++;
            }
        }
        SecurityAuditService::log('PRE_ORDER_MARKED', ['staff_id' => auth()->id(), 'answer' => $data['answer'], 'keys' => $data['keys'], 'expected_on' => $data['expected_on'] ?? null]);

        return back()->with($done ? 'success' : 'error', $done
            ? Bn::num($done) . 'টি ' . ($yes ? 'প্রি-অর্ডারের তালিকায় রাখা হলো।' : 'সাধারণ বিক্রি হিসেবে রাখা হলো।') : 'অর্ডার বা বিলটি পাওয়া যায়নি।');
    }

    /** The goods have been handed over, or that was a mistake. */
    public function deliver(Request $request, string $key)
    {
        abort_unless(PreOrders::ready(), 409, 'আগে ডেটাবেজ আপডেট দিন।');
        abort_unless($sale = PreOrders::find($key), 404);
        $data = $request->validate(['undo' => 'nullable|boolean', 'delivered_on' => 'nullable|date|after:2020-01-01|before_or_equal:today'], ['delivered_on.*' => 'ডেলিভারির তারিখ আজ বা তার আগের হতে হবে।']);
        $undo = $request->boolean('undo');
        $day = $undo ? null : ($data['delivered_on'] ?? today()->toDateString());

        if ($sale instanceof \App\Models\PosSale) {
            try {
                \App\Support\PosCounter::deliver($sale->id, $undo, null, false, $day);
            } catch (\DomainException $e) {
                return back()->with('error', $e->getMessage());
            }
        } elseif (!$sale instanceof Order) {
            $this->note($sale, ['delivered_on' => $day]);
        } elseif ($no = DB::transaction(function () use ($sale, $undo, $day) {
            $order = Order::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($no = OrderPayment::moveRefusal($order, $undo ? 'shipped' : 'delivered')) {
                return $no;
            }
            $order->fill(['status' => $undo ? 'shipped' : 'delivered', 'delivered_on' => $day])->save();

            return null;
        })) {
            return back()->with('error', $no);
        }
        SecurityAuditService::log($undo ? 'PRE_ORDER_DELIVERY_UNDONE' : 'PRE_ORDER_DELIVERED', ['staff_id' => auth()->id(), 'key' => $key, 'day' => $day]);
        $row = PreOrders::row($this->source($sale), $sale->fresh());

        return back()->with('success', $undo ? "{$row->name} — ডেলিভারি বাকি হিসেবে ফেরানো হলো।"
            : "{$row->name} — ডেলিভারি লেখা হলো।" . ($row->due > 0.004 ? ' এখনও বাকি ' . Bn::tk($row->due) . '।' : ' পুরো টাকা পাওয়া হয়েছে।'));
    }

    /** Bill, invoice or challan on clean paper, one to three copies. */
    public function paper(Request $request, string $source, int $id)
    {
        $class = PreOrders::SOURCES[$source] ?? abort(404);
        if ($source === 'pos') {
            return redirect()->route('admin.pos.receipt', $id);
        }
        /** @var Model $sale */
        $sale = $class::findOrFail($id);
        $paper = Paper::of($sale);
        $doc = (string) $request->query('doc');
        $proposal = in_array($paper['type'], ['quotation', 'tender'], true);
        $doc = $proposal ? $paper['type'] : (isset(Paper::DOCS[$doc]) || $doc === 'set' ? $doc : ($paper['type'] === 'challan' ? 'challan' : 'invoice'));

        return view('admin.accounting.paper', [
            'paper' => $paper, 'doc' => $doc, 'proposal' => $proposal, 'copies' => min(3, max(1, $request->integer('copies', 2))),
            'half' => $request->boolean('half'), 'collect' => $request->boolean('collect'),
            'biz' => IdeaAccountingController::getInvoiceSettings(),
            'back' => PreOrders::row($source, $sale)->url,
        ]);
    }

    public function orderPaper(Request $request, int $order)
    {
        return $this->paper($request, 'order', $order);
    }

    /** The mark is no change of the sale itself: money, stock and commission are left alone. */
    private function note(Model $sale, array $values): void
    {
        $sale->forceFill($values)->saveQuietly();
    }

    private function source(Model $sale): string
    {
        return array_search($sale::class, PreOrders::SOURCES, true);
    }
}
