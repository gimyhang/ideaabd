<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\SellerCustomer;
use App\Models\SellerDayClose;
use App\Models\SellerDocument;
use App\Models\SellerMessage;
use App\Models\SellerStockEntry;
use App\Models\SellerTask;
use App\Models\User;

final class SellerAlerts
{
    /** Discount above this share of the allowed one is worth a look. */
    private const NEAR = 0.95;

    /** What the seller should look at today. @return array<int, array{0:string,1:string,2:string}> [text, address, colour] */
    public static function of(User $seller): array
    {
        if (!SellerRules::ready()) {
            return [];
        }
        $id = $seller->id;
        $today = today()->toDateString();
        $rules = SellerRules::of($id);
        $of = auth()->user()?->isAdmin() ? ['seller_id' => $id] : [];
        $out = [];
        $add = function (int|float $n, string $text, string $route, string $tone = 'amber', array $more = []) use (&$out, $of) {
            if ($n > 0) {
                $out[] = [$text, route($route, $of + $more), $tone];
            }
        };
        $cash = SellerLedger::cashInHand($id);
        if (is_numeric($rules['cash_limit']) && $cash > (float) $rules['cash_limit']) {
            $add(1, 'হাতে নগদ ৳' . Bn::num($cash) . ', সীমা ৳' . Bn::num($rules['cash_limit']) . '। অফিসে জমা দিন।', 'subadmin.money', 'rose');
        }
        $add($n = SellerStockEntry::live()->where('user_id', $id)->where('type', 'issue')->whereNull('received_at')->count(), Bn::num($n) . 'টি বইয়ের চালান বুঝে নেওয়া বাকি', 'subadmin.stock');
        $low = count(array_filter(SellerLedger::stock($id), fn ($r) => $r['remaining'] <= (int) $rules['low_stock']));
        $add($low, Bn::num($low) . 'টি বইয়ের স্টক শেষের দিকে', 'subadmin.stock');
        $add($n = SellerCustomer::where('seller_id', $id)->whereNotNull('contact_on')->where('contact_on', '<=', $today . ' 23:59:59')->count(), 'আজ ' . Bn::num($n) . ' জন ক্রেতার সঙ্গে যোগাযোগ করার কথা', 'subadmin.customers', 'blue', ['view' => 'today']);
        $add($n = SellerTask::where('user_id', $id)->whereNull('done_at')->whereNotNull('due_on')->where('due_on', '<=', $today . ' 23:59:59')->count(), Bn::num($n) . 'টি কাজের দিন এসেছে', 'subadmin.field', 'blue');
        $add($n = SellerMessage::where('seller_id', $id)->where('from_office', true)->whereNull('read_at')->count(), 'অফিসের ' . Bn::num($n) . 'টি নতুন বার্তা', 'subadmin.office', 'blue');
        foreach (SellerDocument::where('user_id', $id)->where('expires_on', '<=', today()->addDays(30)->toDateString() . ' 23:59:59')->orderBy('expires_on')->limit(3)->get() as $doc) {
            $gone = $doc->expires_on->lt(today());
            $add(1, "{$doc->name}: মেয়াদ " . ($gone ? 'শেষ হয়ে গেছে' : Bn::date($doc->expires_on) . ' পর্যন্ত'), 'subadmin.office', $gone ? 'rose' : 'amber');
        }

        return $out;
    }

    /** Bills and habits that deserve a second look by the administrator, newest first. @return array<int, array> */
    public static function unusual(int $days = 30): array
    {
        $from = today()->subDays($days);
        $sellers = User::where('role', User::ROLE_SELLER)->pluck('name', 'id');
        $limits = $sellers->map(fn ($_, $id) => SellerMoney::maxDiscount($id));
        $out = [];
        $add = function ($sellerId, string $why, string $what, $when, ?string $link = null) use (&$out, $sellers) {
            $out[] = ['seller_id' => (int) $sellerId, 'seller' => $sellers[$sellerId] ?? '#' . $sellerId, 'why' => $why, 'what' => $what, 'when' => $when, 'link' => $link];
        };
        $average = Bill::sales()->whereIn('seller_id', $sellers->keys())->where('bill_date', '>=', today()->subDays(180)->toDateString())->toBase()->selectRaw('seller_id, AVG(total) AS a, COUNT(*) AS n')->groupBy('seller_id')->get()->keyBy('seller_id');
        foreach (Bill::sales()->whereIn('seller_id', $sellers->keys())->where('created_at', '>=', $from)->latest('id')->limit(3000)->get(['id', 'bill_no', 'seller_id', 'subtotal', 'discount', 'allowed_off', 'total', 'bill_date', 'created_at', 'customer_name']) as $b) {
            $link = route('subadmin.bills.show', $b->id);
            $percent = $b->subtotal > 0 ? ((float) $b->discount - $b->allowed_off) / (float) $b->subtotal * 100 : 0;
            if ($percent > 0 && $limits[$b->seller_id] > 0 && $percent > $limits[$b->seller_id] * self::NEAR) {
                $add($b->seller_id, 'বেশি ছাড়', "{$b->bill_no}: " . Bn::num($percent, 1) . '% ছাড়', $b->created_at, $link);
            }
            $avg = $average[$b->seller_id] ?? null;
            if ($avg && $avg->n >= 10 && (float) $b->total > 5 * (float) $avg->a) {
                $add($b->seller_id, 'অনেক বড় বিল', "{$b->bill_no}: ৳" . Bn::num($b->total) . ' (গড় ৳' . Bn::num($avg->a) . ')', $b->created_at, $link);
            }
            if ($b->bill_date && $b->bill_date->copy()->addDays(3)->lt($b->created_at->copy()->startOfDay())) {
                $add($b->seller_id, 'পুরোনো তারিখে বিল', "{$b->bill_no}: তারিখ " . Bn::date($b->bill_date), $b->created_at, $link);
            }
        }
        foreach (Bill::onlyTrashed()->sales()->whereIn('seller_id', $sellers->keys())->where('deleted_at', '>=', $from)->latest('deleted_at')->limit(200)->get(['id', 'bill_no', 'seller_id', 'total', 'deleted_at', 'customer_name']) as $b) {
            $add($b->seller_id, 'বিল মোছা', "{$b->bill_no}: ৳" . Bn::num($b->total) . ' · ' . $b->customer_name, $b->deleted_at);
        }
        foreach (SellerDayClose::whereIn('user_id', $sellers->keys())->where('day', '>=', $from->toDateString())->get() as $c) {
            if ($c->expected - $c->counted > 0.5) {
                $add($c->user_id, 'ক্যাশে কম', '৳' . Bn::num($c->expected - $c->counted) . ' কম' . ($c->note ? ' · ' . $c->note : ''), $c->updated_at, route('subadmin.money', ['seller_id' => $c->user_id]));
            }
        }
        foreach ($sellers as $id => $_) {
            $limit = SellerRules::get($id, 'cash_limit');
            if (is_numeric($limit) && ($cash = SellerLedger::cashInHand($id)) > (float) $limit) {
                $add($id, 'হাতে বেশি নগদ', '৳' . Bn::num($cash) . ' (সীমা ৳' . Bn::num($limit) . ')', now(), route('admin.seller-ledger.show', $id));
            }
        }
        usort($out, fn ($a, $b) => $b['when'] <=> $a['when']);

        return array_slice($out, 0, 200);
    }
}
