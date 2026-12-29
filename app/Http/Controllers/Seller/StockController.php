<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerRequest;
use App\Models\SellerStockEntry;
use App\Models\User;
use App\Support\Bn;
use App\Support\SellerAsk;
use App\Support\SellerLedger;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Book\Models\Book;

/** The books in a seller's care: what is left, asking for more, giving back, passing on, counting. */
class StockController extends Controller
{
    use PicksSeller;

    private const TYPES = ['stock_need', 'stock_return', 'stock_lost', 'stock_transfer', 'stock_count'];

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $rows = collect(SellerLedger::stock($seller->id));
        $books = Book::withoutGlobalScopes()->whereIn('id', $rows->keys()->all() ?: [0])->get(['id', 'price', 'hardcover_price', 'stock_quantity'])->keyBy('id');
        $low = (int) SellerRules::get($seller->id, 'low_stock');
        $rows = $rows->map(fn ($r, $id) => $r + ['id' => $id, 'price' => $p = (float) (($books[$id]->price ?? 0) ?: ($books[$id]->hardcover_price ?? 0)), 'worth' => max(0, $r['remaining']) * $p,
            'low' => $r['remaining'] <= $low, 'office' => (int) ($books[$id]->stock_quantity ?? 0)])->sortBy('remaining');
        $helper = $request->attributes->has('seller_assistant');

        return view('seller.stock', ['seller' => $seller, 'rows' => $rows, 'low' => $low, 'helper' => $helper,
            'incoming' => SellerStockEntry::live()->where('user_id', $seller->id)->where('type', 'issue')->whereNull('received_at')->orderBy('id')->get(),
            'asks'     => SellerRequest::where('user_id', $seller->id)->whereIn('type', self::TYPES)->latest('id')->limit(30)->get(),
            'sellers'  => $helper ? collect() : User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->where('id', '<>', $seller->id)->orderBy('name')->pluck('name', 'id')]);
    }

    public function ask(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate([
            'type'    => ['required', Rule::in(array_diff(self::TYPES, ['stock_count']))],
            'items'   => ['required', 'array', 'max:100'], 'items.*.book_id' => ['nullable', 'integer'], 'items.*.qty' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'to'      => ['nullable', 'required_if:type,stock_transfer', 'integer'],
            'message' => ['nullable', 'required_if:type,stock_lost', 'string', 'max:500'],
        ], ['to.required_if' => 'কোন সেলারকে দেবেন বেছে নিন।', 'message.required_if' => 'কীভাবে নষ্ট বা হারাল লিখুন।']);
        $want = [];
        foreach ($data['items'] as $i) {
            if (!empty($i['book_id']) && !empty($i['qty'])) {
                $want[(int) $i['book_id']] = ($want[(int) $i['book_id']] ?? 0) + (int) $i['qty'];
            }
        }
        $titles = Book::withoutGlobalScopes()->whereIn('id', array_keys($want) ?: [0])->pluck('title', 'id');
        if ($titles->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'তালিকা থেকে অন্তত একটি বই ও সংখ্যা দিন।']);
        }
        $held = $data['type'] === 'stock_need' ? [] : SellerLedger::stock($seller->id);
        $items = [];
        foreach ($titles as $id => $title) {
            if ($data['type'] !== 'stock_need' && $want[$id] > ($held[$id]['remaining'] ?? 0)) {
                throw ValidationException::withMessages(['items' => "“{$title}” আপনার হাতে আছে " . Bn::num(max(0, $held[$id]['remaining'] ?? 0)) . ' কপি।']);
            }
            $items[] = ['book_id' => $id, 'title' => $title, 'qty' => $want[$id]];
        }
        $more = [];
        if ($data['type'] === 'stock_transfer') {
            $to = User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->where('id', '<>', $seller->id)->find($data['to'])
                ?? throw ValidationException::withMessages(['to' => 'এই সেলারকে এখন বই দেওয়া যাবে না।']);
            $more = ['to' => $to->id, 'to_name' => $to->name];
        }
        SellerAsk::open($seller, $data['type'], ['items' => $items] + $more, null, $data['message'] ?? null);

        return back()->with('success', SellerRequest::TYPES[$data['type']] . ' পাঠানো হলো। অ্যাডমিন অনুমোদন দিলে স্টকে বসবে।');
    }

    /** The books really arrived. A shortage is written as an objection, the entry itself is the administrator's. */
    public function receive(Request $request, SellerStockEntry $entry)
    {
        $seller = $this->seller($request);
        abort_unless($entry->user_id === $seller->id && $entry->type === 'issue' && !$entry->voided_at, 404);
        $got = (int) $request->validate(['got' => 'required|integer|min:0|max:' . $entry->quantity], ['got.max' => 'পাঠানো হয়েছে ' . Bn::num($entry->quantity) . ' কপি।'])['got'];
        if (!SellerStockEntry::whereKey($entry->id)->whereNull('received_at')->update(['received_at' => now()])) {
            return back()->with('error', 'আগেই বুঝে নেওয়া হয়েছে।');
        }
        if ($got < $entry->quantity) {
            SellerAsk::open($seller, 'stock_lost', ['items' => [['book_id' => $entry->book_id, 'title' => $entry->title, 'qty' => $entry->quantity - $got]]], null,
                'পাঠানো হয়েছিল ' . Bn::num($entry->quantity) . ' কপি, পেয়েছি ' . Bn::num($got) . ' কপি (ইস্যু ' . Bn::date($entry->entry_date) . ')।');
        }

        return back()->with('success', $got < $entry->quantity ? 'লেখা হলো। কম পাওয়ার কথা অফিসে জানানো হলো।' : 'বুঝে পেয়েছেন লেখা হলো।');
    }

    public function count(Request $request)
    {
        $seller = $this->seller($request);
        $counted = $request->validate(['counted' => 'required|array|max:2000', 'counted.*' => 'nullable|integer|min:0|max:100000'])['counted'];
        if (SellerRequest::where('user_id', $seller->id)->where('type', 'stock_count')->where('status', 'open')->exists()) {
            return back()->with('error', 'আগের গোনার হিসাব এখনো অনুমোদনের অপেক্ষায় আছে।');
        }
        $items = [];
        $checked = 0;
        foreach (SellerLedger::stock($seller->id) as $id => $r) {
            if (isset($counted[$id])) {
                $checked++;
                if ((int) $counted[$id] !== $r['remaining']) {
                    $items[] = ['book_id' => $id, 'title' => $r['title'], 'expected' => $r['remaining'], 'counted' => (int) $counted[$id]];
                }
            }
        }
        if (!$checked) {
            return back()->with('error', 'অন্তত একটি বই গুনে সংখ্যা লিখুন।');
        }
        if (!$items) {
            \App\Services\SecurityAuditService::log('SELLER_STOCK_COUNT_OK', ['seller_id' => $seller->id, 'books' => $checked]);

            return back()->with('success', Bn::num($checked) . 'টি বই গোনা হলো, সব মিলে গেছে।');
        }
        SellerAsk::open($seller, 'stock_count', ['items' => $items], null, Bn::num($checked) . 'টি বই গোনা হয়েছে');

        return back()->with('success', Bn::num(count($items)) . 'টি বইয়ে গরমিল পাওয়া গেছে। অ্যাডমিন দেখে ঠিক করবেন।');
    }
}
