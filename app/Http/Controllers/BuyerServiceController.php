<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Affiliate;
use App\Models\Product;
use App\Models\Subscriber;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Bn;
use App\Support\CartQuote;
use App\Support\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Book\Models\Book;

/** Small things a visitor asks of the shop: help, news, "tell me when it is back", a wish list, their commission. */
class BuyerServiceController extends Controller
{
    public function openTicket(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => 'required|string|max:150', 'message' => 'required|string|max:3000',
            'department' => 'required|in:general,orders,payments,technical',
        ]);
        self::ticket($request->user(), $data['subject'], $data['message'], $data['department']);

        return redirect()->route('my-account', ['tab' => 'customerService'])->with('success', 'আপনার কথা পেয়েছি। উত্তর এখানেই দেখতে পাবেন।');
    }

    public function replyTicket(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['message' => 'required|string|max:3000']);
        $ticket = SupportTicket::where('user_id', $request->user()->id)->findOrFail($id);
        TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'message' => $data['message'], 'is_admin_reply' => false]);
        $ticket->update(['status' => 'open']);

        return redirect()->route('my-account', ['tab' => 'customerService'])->with('success', 'পাঠানো হয়েছে।');
    }

    /** Asks for the commission; the money itself is paid and recorded by an admin. */
    public function withdraw(Request $request): RedirectResponse
    {
        $phone = PhoneNormalizer::toLocal((string) $request->input('number'));
        $back = redirect()->route('my-account', ['tab' => 'payments']);
        if (! preg_match('/^01[3-9]\d{8}$/', $phone)) {
            return $back->with('error', 'সঠিক ১১ ডিজিটের বিকাশ নম্বর দিন।');
        }
        $partner = Affiliate::where('user_id', $request->user()->id)->where('status', 'active')->firstOrFail();
        if ((float) $partner->balance < Affiliate::MIN_PAYOUT) {
            return $back->with('error', 'অন্তত ৳' . Bn::num(Affiliate::MIN_PAYOUT) . ' জমলে টাকা তোলা যাবে।');
        }
        $subject = 'অ্যাফিলিয়েট কমিশনের টাকা চাই';
        if (SupportTicket::where('user_id', $request->user()->id)->where('subject', $subject)->whereIn('status', ['open', 'in_progress'])->exists()) {
            return $back->with('error', 'আপনার আগের আবেদনটি দেখা হচ্ছে।');
        }
        $partner->update(['payout_method' => 'bkash', 'payout_details' => $phone]);
        self::ticket($request->user(), $subject, 'পাওনা: ৳' . number_format((float) $partner->balance, 2) . "\nবিকাশ: {$phone}\nকোড: {$partner->affiliate_code}", 'payments');

        return $back->with('success', 'আবেদন পেয়েছি। টাকা পাঠালে হিসাবে দেখা যাবে।');
    }

    public function wishProduct(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $product = Product::findOrFail($id);
        $row = ['user_id' => $request->user()->id, 'product_id' => $product->id];
        $on = DB::table('product_wishlists')->where($row)->delete() === 0;
        if ($on) {
            DB::table('product_wishlists')->insertOrIgnore($row + ['created_at' => now(), 'updated_at' => now()]);
        }
        $msg = $on ? 'পছন্দের তালিকায় রাখা হয়েছে।' : 'পছন্দের তালিকা থেকে সরানো হয়েছে।';

        return $request->expectsJson() ? response()->json(['on' => $on, 'message' => $msg]) : back()->with('success', $msg);
    }

    public function stockAlert(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['item_type' => 'required|in:book,product', 'item_id' => 'required|integer', 'phone' => 'required|string|max:25']);
        $phone = PhoneNormalizer::toLocal($data['phone']);
        $item = $data['item_type'] === 'book' ? Book::find($data['item_id']) : Product::find($data['item_id']);
        abort_unless($item, 404);
        $bad = ! preg_match('/^01[3-9]\d{8}$/', $phone);
        if (! $bad && CartQuote::left($item) === 0) {
            DB::table('stock_requests')->updateOrInsert(
                ['item_type' => $data['item_type'], 'item_id' => $item->id, 'phone' => $phone, 'notified_at' => null],
                ['user_id' => $request->user()?->id, 'created_at' => now(), 'updated_at' => now()]
            );
        }
        $msg = $bad ? 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।' : 'আবার স্টকে এলে এসএমএস করে জানাব।';

        return $request->expectsJson() ? response()->json(['success' => ! $bad, 'message' => $msg], $bad ? 422 : 200) : back()->with($bad ? 'error' : 'success', $msg);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'list' => 'nullable|in:newsletter,webzine'], [
            'email.*' => 'সঠিক ই-মেইল ঠিকানা দিন।',
        ]);
        $list = $data['list'] ?? 'newsletter';
        $row = Subscriber::firstOrNew(['email' => mb_strtolower(trim($data['email']))]);
        $lists = $row->exists && ! $row->unsubscribed_at ? explode(',', $row->lists) : [];
        $row->fill(['lists' => implode(',', array_unique([...$lists, $list])), 'unsubscribed_at' => null, 'token' => $row->token ?: Str::random(40)])->save();

        return back()->with('success', 'ধন্যবাদ! নতুন খবর আপনার ই-মেইলে যাবে।');
    }

    public function unsubscribe(string $token): RedirectResponse
    {
        Subscriber::where('token', $token)->update(['unsubscribed_at' => now()]);

        return redirect()->route('home')->with('success', 'আপনাকে আর ই-মেইল পাঠানো হবে না।');
    }

    private static function ticket(User $user, string $subject, string $message, string $department): SupportTicket
    {
        return DB::transaction(function () use ($user, $subject, $message, $department) {
            $ticket = SupportTicket::create([
                'ticket_number' => 'TKT-' . now()->format('ymd') . '-' . strtoupper(Str::random(5)), 'user_id' => $user->id,
                'customer_name' => $user->name, 'customer_email' => (string) $user->email, 'customer_phone' => $user->phone,
                'subject' => $subject, 'priority' => 'medium', 'department' => $department, 'status' => 'open',
            ]);
            TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $user->id, 'message' => $message, 'is_admin_reply' => false]);

            return $ticket;
        });
    }
}
