<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Bn;
use App\Support\OrderEffects;
use App\Support\OrderLines;
use App\Support\SchemaCache;
use App\Support\ShopCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Lists a buyer keeps for the monthly shopping. Nothing is ordered by itself: a reminder is sent, the buyer decides. */
class ShoppingListController extends Controller
{
    public const EVERY = [7 => 'প্রতি সপ্তাহে', 15 => '১৫ দিন পরপর', 30 => 'প্রতি মাসে'];

    private const MOST = 10;

    /** @return array{lists: array, last: ?array} what the shop page shows a signed-in buyer */
    public static function mine(User $user, string $type): array
    {
        $rows = SchemaCache::has('shopping_lists') ? DB::table('shopping_lists')->where('user_id', $user->id)->orderByDesc('id')->get() : collect();
        $rows->each(fn ($r) => $r->items = json_decode((string) $r->items, true) ?: []);
        $products = Product::whereIn('id', $rows->flatMap(fn ($r) => array_column($r->items, 'id'))->unique()->all())->get()->keyBy('id');
        $lists = $rows->map(function ($r) use ($products) {
            $cart = $gone = [];
            foreach ($r->items as $i) {
                $p = $products->get($i['id']);
                if ($p && $p->isBuyable()) {
                    $cart[] = self::line($p, (int) $i['qty']);
                } else {
                    $gone[] = $p?->title ?? 'একটি পণ্য';
                }
            }

            return ['id' => (int) $r->id, 'name' => $r->name, 'every' => (int) $r->every_days, 'next' => $r->next_on, 'cart' => $cart, 'gone' => $gone,
                'total' => array_sum(array_map(fn ($c) => $c['price'] * $c['quantity'], $cart))];
        })->all();

        $last = null;
        $orders = Order::where('user_id', $user->id)->whereNotIn('status', OrderEffects::DEAD)->latest('id')->limit(6)->get();
        foreach ($orders->isEmpty() ? [] : OrderLines::of($orders) as $id => $lines) {
            $lines = array_filter($lines, fn ($l) => ($l['cart']['type'] ?? '') === $type);
            $ids = array_map(fn ($l) => (int) $l['cart']['id'], $lines);
            $can = $ids ? Product::whereIn('id', $ids)->get()->filter->isBuyable()->keyBy('id') : collect();
            $cart = array_values(array_map(fn ($l) => self::line($can[$l['cart']['id']], (int) $l['cart']['quantity']), array_filter($lines, fn ($l) => $can->has($l['cart']['id']))));
            if ($cart) {
                $order = $orders->firstWhere('id', $id);
                $last = ['cart' => $cart, 'on' => $order->created_at, 'gone' => count($lines) - count($cart), 'total' => array_sum(array_map(fn ($c) => $c['price'] * $c['quantity'], $cart))];
                break;
            }
        }

        return ['lists' => $lists, 'last' => $last];
    }

    private static function line(Product $p, int $qty): array
    {
        $c = ShopCatalog::forCart($p);

        return ['id' => $c['id'], 'title' => $c['title'], 'price' => $c['price'], 'image' => $c['image'], 'type' => $c['type'], 'quantity' => max($c['min'], min($c['max'], $qty))];
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(SchemaCache::has('shopping_lists'), 404);
        $data = $request->validate(['name' => 'nullable|string|max:80', 'items' => 'required|string|max:60000', 'every_days' => 'nullable|integer|in:0,' . implode(',', array_keys(self::EVERY))]);
        $want = [];
        foreach ((array) json_decode($data['items'], true) as $i) {
            if (is_array($i) && isset(Product::TYPES[(string) ($i['type'] ?? '')]) && (int) ($i['id'] ?? 0) > 0) {
                $want[(int) $i['id']] = max(1, min(99, (int) ($i['quantity'] ?? $i['qty'] ?? 1)));
            }
        }
        $ids = Product::active()->whereIn('id', array_slice(array_keys($want), 0, 100))->pluck('id')->all();
        if (! $ids) {
            return back()->with('error', 'কার্টে দোকানের কোনো পণ্য নেই। আগে পণ্য নিন, তারপর তালিকা রাখুন।');
        }
        if (DB::table('shopping_lists')->where('user_id', $request->user()->id)->count() >= self::MOST) {
            return back()->with('error', 'সর্বোচ্চ ' . Bn::num(self::MOST) . 'টি তালিকা রাখা যায়। পুরোনো একটি মুছে আবার রাখুন।');
        }
        $every = (int) ($data['every_days'] ?? 0) ?: null;
        DB::table('shopping_lists')->insert([
            'user_id' => $request->user()->id, 'name' => trim((string) ($data['name'] ?? '')) ?: 'মাসের বাজার',
            'items' => json_encode(array_map(fn ($id) => ['id' => (int) $id, 'qty' => $want[$id]], $ids)),
            'every_days' => $every, 'next_on' => $every ? now()->addDays($every)->toDateString() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'তালিকা রাখা হয়েছে। পরে এক চাপেই সব কার্টে নিতে পারবেন।');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['every_days' => 'nullable|integer|in:0,' . implode(',', array_keys(self::EVERY))]);
        $every = (int) ($data['every_days'] ?? 0) ?: null;
        $row = DB::table('shopping_lists')->where(['id' => $id, 'user_id' => $request->user()->id]);
        abort_unless((clone $row)->exists(), 404);
        $row->update(['every_days' => $every, 'next_on' => $every ? now()->addDays($every)->toDateString() : null, 'updated_at' => now()]);

        return back()->with('success', $every ? self::EVERY[$every] . ' ই-মেইলে মনে করিয়ে দেব। অর্ডার আপনিই করবেন।' : 'মনে করানো বন্ধ করা হয়েছে।');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        abort_unless(DB::table('shopping_lists')->where(['id' => $id, 'user_id' => $request->user()->id])->delete(), 404);

        return back()->with('success', 'তালিকাটি মোছা হয়েছে।');
    }
}
