<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SubAdmin\BillingController;
use App\Models\Bill;
use App\Models\SellerAssistant;
use App\Models\SellerDevice;
use App\Models\SellerDocument;
use App\Models\SellerGuide;
use App\Models\SellerMessage;
use App\Models\SellerNotice;
use App\Models\SellerPushKey;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\SellerPush;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Book\Models\Book;

/** Talking with the office, learning, and who may get into the account. */
class OfficeController extends Controller
{
    use PicksSeller;

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $admin = $request->user()->isAdmin();
        SellerMessage::where('seller_id', $seller->id)->where('from_office', !$admin)->whereNull('read_at')->update(['read_at' => now()]);

        return view('seller.office', ['seller' => $seller, 'admin' => $admin,
            'messages' => SellerMessage::with('sender:id,name')->where('seller_id', $seller->id)->latest('id')->limit(60)->get()->reverse()->values(),
            'notices' => SellerNotice::where('user_id', $seller->id)->latest('id')->limit(20)->get(),
            'tickets' => SupportTicket::with('messages')->where('user_id', $seller->id)->latest('id')->limit(10)->get(),
            'guides' => SellerGuide::where('is_active', true)->orderBy('sort')->orderBy('id')->get(), 'ideas' => $this->ideas($seller),
            'documents' => SellerDocument::where('user_id', $seller->id)->orderBy('expires_on')->get(),
            'assistants' => SellerAssistant::with('user:id,name,phone,email')->where('seller_id', $seller->id)->get(),
            'devices' => SellerDevice::where('user_id', $seller->id)->latest('id')->limit(20)->get(), 'pushKey' => SellerPush::publicKey()]);
    }

    /** New books, each with the seller's customers who have bought the same author or category before. */
    private function ideas(User $seller): array
    {
        $new = Book::where('is_active', true)->where('created_at', '>=', now()->subDays(120))->latest('id')->limit(6)->get(['id', 'title', 'slug', 'author_name', 'category_id', 'price', 'discount_price']);
        if ($new->isEmpty()) {
            return [];
        }
        $bought = [];
        foreach (Bill::sales()->where('seller_id', $seller->id)->where('bill_date', '>=', now()->subYear()->toDateString())->latest('id')->limit(1000)->get(['id', 'items', 'customer_name', 'customer_phone']) as $b) {
            foreach ((array) $b->items as $i) {
                if (!empty($i['book_id'])) {
                    $bought[(int) $i['book_id']][$b->customer_phone ?: $b->customer_name] = ['name' => $b->customer_name, 'phone' => $b->customer_phone];
                }
            }
        }
        $old = Book::withoutGlobalScopes()->whereIn('id', array_keys($bought) ?: [0])->get(['id', 'author_name', 'category_id']);

        return $new->map(function ($book) use ($old, $bought) {
            $people = [];
            foreach ($old as $o) {
                if ($o->id !== $book->id && (($o->author_name && $o->author_name === $book->author_name) || ($o->category_id && (int) $o->category_id === (int) $book->category_id))) {
                    $people += $bought[$o->id];
                }
            }

            return ['book' => $book, 'people' => array_slice($people, 0, 8), 'count' => count($people)];
        })->all();
    }

    public function message(Request $request)
    {
        $seller = $this->seller($request);
        $body = trim($request->validate(['body' => 'required|string|max:3000'], ['body.required' => 'কিছু লিখুন।'])['body']);
        $admin = $request->user()->isAdmin();
        SellerMessage::create(['seller_id' => $seller->id, 'sender_id' => $request->user()->id, 'from_office' => $admin, 'body' => $body]);
        if ($admin) {
            SellerNotice::tell($seller->id, 'অফিস থেকে নতুন বার্তা এসেছে।', '/seller/office');
        }

        return redirect()->to(url()->previous() . '#chat');
    }

    /* ---------------- papers ---------------- */

    public function document(Request $request)
    {
        $seller = $this->seller($request);
        $data = $request->validate(['name' => 'required|string|max:191', 'number' => 'nullable|string|max:100', 'expires_on' => 'required|date|before:' . now()->addYears(50)->toDateString()],
            ['name.required' => 'কাগজের নাম লিখুন।', 'expires_on.required' => 'মেয়াদ কবে শেষ লিখুন।']);
        SellerDocument::create($data + ['user_id' => $seller->id]);

        return back()->with('success', 'কাগজ যোগ হলো। মেয়াদ শেষের ৩০ দিন আগে জানানো হবে।');
    }

    public function documentDelete(Request $request, SellerDocument $document)
    {
        abort_unless($document->user_id === $this->seller($request)->id, 404);
        $document->delete();

        return back()->with('success', 'সরানো হলো।');
    }

    /* ---------------- assistants ---------------- */

    /** The helper gets an account of their own, an ordinary one: it opens nothing here until the administrator approves it. */
    public function assistant(Request $request)
    {
        $seller = $this->seller($request);
        SellerRules::need($request->user(), 'assistant');
        $request->merge(['phone' => \App\Support\SellerCustomers::phone($request->input('phone'))]);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', Rule::unique('users', 'phone')], 'email' => ['nullable', 'email', 'max:191', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()], 'abilities' => 'required|array', 'abilities.*' => Rule::in(array_keys(SellerAssistant::ABILITIES)),
        ], ['phone.unique' => 'এই মোবাইল নম্বরে আগেই একটি অ্যাকাউন্ট আছে।', 'phone.regex' => 'সঠিক ১১ সংখ্যার মোবাইল নম্বর দিন।', 'abilities.required' => 'সহকারী কী কী করতে পারবেন টিক দিন।']);
        if (SellerAssistant::where('seller_id', $seller->id)->count() >= 5) {
            return back()->with('error', 'সর্বোচ্চ ৫ জন সহকারী রাখা যায়।');
        }
        DB::transaction(function () use ($seller, $data) {
            $user = User::create(['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? ('helper-' . Str::lower(Str::random(12)) . '@no-mail.invalid'), 'password' => Hash::make($data['password']),
                'role' => User::ROLE_CUSTOMER, 'reg_type' => 'buyer', 'reg_status' => User::STATUS_APPROVED, 'is_active' => true]);
            SellerAssistant::create(['seller_id' => $seller->id, 'user_id' => $user->id, 'abilities' => array_values($data['abilities'])]);
            SecurityAuditService::log('SELLER_ASSISTANT_ADDED', ['seller_id' => $seller->id, 'assistant_id' => $user->id, 'by' => auth()->id()]);
        });

        return back()->with('success', 'সহকারী যোগ হলো। অ্যাডমিন অনুমোদন দিলে তিনি কাজ শুরু করতে পারবেন।');
    }

    public function assistantUpdate(Request $request, SellerAssistant $assistant)
    {
        abort_unless($assistant->seller_id === $this->seller($request)->id, 404);
        $data = $request->validate(['action' => 'required|in:toggle,save', 'abilities' => 'nullable|array', 'abilities.*' => Rule::in(array_keys(SellerAssistant::ABILITIES))]);
        $assistant->update($data['action'] === 'toggle' ? ['is_active' => !$assistant->is_active] : ['abilities' => array_values($data['abilities'] ?? [])]);
        SecurityAuditService::log('SELLER_ASSISTANT_CHANGED', ['assistant_id' => $assistant->user_id, 'active' => $assistant->is_active, 'abilities' => $assistant->abilities, 'by' => auth()->id()]);

        return back()->with('success', 'সংরক্ষণ হলো।');
    }

    /* ---------------- devices ---------------- */

    public function endDevice(Request $request, SellerDevice $device)
    {
        $seller = $this->seller($request);
        abort_unless($device->user_id === $seller->id, 404);
        $device->update(['ended_at' => $device->ended_at ?? now()]);
        // "remember me" on that device must not open the door again
        $seller->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        SecurityAuditService::log('SELLER_DEVICE_ENDED', ['seller_id' => $seller->id, 'device_id' => $device->id, 'by' => auth()->id()]);

        return back()->with('success', 'ডিভাইসটি বন্ধ করা হলো। নিজে না করে থাকলে পাসওয়ার্ডও বদলে ফেলুন।');
    }

    /* ---------------- push ---------------- */

    public function push(Request $request)
    {
        $url = (string) $request->validate(['endpoint' => 'required|url|max:1000'])['endpoint'];
        if ($request->boolean('off')) {
            SellerPushKey::where('endpoint_hash', hash('sha256', $url))->where('user_id', $request->user()->id)->delete();

            return response()->json(['ok' => true]);
        }
        abort_unless(SellerPush::allowed($url), 422, 'এই ব্রাউজারে নোটিফিকেশন চালু করা যাচ্ছে না।');
        SellerPushKey::updateOrCreate(['endpoint_hash' => hash('sha256', $url)], ['user_id' => $request->user()->id, 'endpoint' => $url]);

        return response()->json(['ok' => true]);
    }

    /** The push itself carries no words: the browser asks here, signed in, what is new. */
    public function latest(Request $request)
    {
        $note = SellerNotice::where('user_id', $request->user()->id)->whereNull('read_at')->latest('id')->first();

        return response()->json(['message' => $note?->message ?? 'নতুন খবর আছে।', 'link' => $note?->link ?: '/seller/dashboard']);
    }
}
