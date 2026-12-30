<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\Order;
use App\Models\User;
use Modules\Blog\Models\BlogPost;
use Modules\Blog\Models\BlogCategory;
use Modules\Book\Models\Wishlist;

class UserController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    public function dashboard(Request $request)
    {
        $user = auth()->user();
        $regData = is_array($user->reg_data) 
            ? $user->reg_data 
            : (is_string($user->reg_data) ? (json_decode($user->reg_data, true) ?: []) : []);

        // 1. Orders Query with Filtering
        $orderSearch = $request->string('order_search')->trim()->value();
        $orderStatus = $request->string('order_status')->trim()->value();

        $ordersQuery = Order::ownedBy($user)
            ->with(['book'])
            ->when($orderSearch, function ($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('order_number', 'like', $like)
                      ->orWhere('id', 'like', $like)
                      ->orWhere('items', 'like', '%' . trim(json_encode(trim($like, '%')), '"') . '%')
                      ->orWhereHas('book', fn($bq) => $bq->where('title', 'like', $like));
                });
            })
            ->when($orderStatus && $orderStatus !== 'all', fn ($q) => $q->where('status', $orderStatus));

        $myOrders = $ordersQuery->latest('id')->paginate(8, ['*'], 'orders_page')->withQueryString();

        // 2. Customer Summary KPIs (Single combined query)
        $orderAgg = Order::ownedBy($user)
            ->selectRaw("
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled', 'returned') THEN total_amount ELSE 0 END), 0) as total_spent,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' AND status NOT IN ('cancelled', 'returned') THEN points_earned ELSE 0 END), 0) as total_points
            ")->first();
        $totalOrdersCount = (int) ($orderAgg->total_orders ?? 0);
        $deliveredOrdersCount = (int) ($orderAgg->delivered_orders ?? 0);
        $totalSpentAmount = (float) ($orderAgg->total_spent ?? 0);
        $pointsEarnedTotal = (int) ($orderAgg->total_points ?? 0);

        // 3. Wishlist Books
        $wishlistItems = collect();
        if (class_exists(Wishlist::class)) {
            try {
                $wishlistItems = Wishlist::where('user_id', $user->id)->with('book')->latest('id')->get();
            } catch (\Throwable $e) {
                $wishlistItems = collect();
            }
        }

        $wishProducts = \App\Support\SchemaCache::has('product_wishlists')
            ? \App\Models\Product::active()->whereIn('id', \Illuminate\Support\Facades\DB::table('product_wishlists')->where('user_id', $user->id)->pluck('product_id'))->get()
            : collect();
        $tickets = \App\Models\SupportTicket::where('user_id', $user->id)->with(['messages' => fn ($q) => $q->orderBy('id')])->latest('id')->limit(20)->get();

        // 4. Affiliate Earnings
        $affiliateOrders = Order::where('affiliate_id', $user->id)->latest('id')->get();
        $partner = \App\Models\Affiliate::where('user_id', $user->id)->first();
        $totalCommissionEarned = (float) ($partner->total_earned ?? 0);
        $orderLines = \App\Support\OrderLines::of($myOrders);

        // 5. Author blog data
        $authorPosts = collect();
        $blogCategories = collect();
        $editPost = null;

        $author = method_exists($user, 'getAuthorRecord') ? $user->getAuthorRecord() : null;

        try {
            if (class_exists(BlogPost::class)) {
                $authorPostsQuery = BlogPost::where(function($q) use ($user, $author) {
                    $q->where('author_id', $user->id)
                      ->orWhere('submitted_by', $user->id);

                    if ($author) {
                        $q->orWhere('author_id', $author->id);
                    }

                    $phones = array_unique(array_filter([$user->phone ?? null, $author->phone ?? null]));
                    if (!empty($phones)) {
                        $q->orWhereIn('owner_phone', $phones);
                    }

                    $names = array_unique(array_filter([$user->name ?? null, $author->name ?? null]));
                    if (!empty($names)) {
                        $q->orWhereIn('owner_name', $names);
                    }
                });

                if ($user->isAuthor() || $author || (clone $authorPostsQuery)->exists()) {
                    $authorPosts = (clone $authorPostsQuery)
                        ->with('category')
                        ->latest('id')
                        ->get();

                    if (class_exists(BlogCategory::class)) {
                        $blogCategories = BlogCategory::where('is_active', true)->orderBy('name')->get();
                    }

                    if ($request->filled('edit_post_id')) {
                        $candidate = (clone $authorPostsQuery)
                            ->where('id', $request->edit_post_id)
                            ->first();
                        if ($candidate && ($candidate->status === 'draft' || $candidate->status === 'rejected' || $candidate->mod_status === 'rejected')) {
                            $editPost = $candidate;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $authorPosts = collect();
            $blogCategories = collect();
            $editPost = null;
        }

        // 6. Recent Orders (Top 3 for dashboard dual widget) & Default Shipping Info
        $recentOrders = Order::ownedBy($user)->with('book')->latest('id')->take(3)->get();
        $lastOrder = $recentOrders->first();
        $defaultAddress = [
            'name'     => $lastOrder?->customer_name ?: $user->name,
            'phone'    => $lastOrder?->customer_phone ?: $user->phone,
            'district' => $lastOrder?->district ?: ($regData['district'] ?? ''),
            'thana'    => $lastOrder?->thana ?: ($regData['thana'] ?? ''),
            'address'  => $lastOrder?->customer_address ?: ($regData['address'] ?? ''),
        ];

        // 7. User's E-Book Library (Strictly verified purchases and claimed free books)
        $myEbooks = $waitingEbooks = collect();
        if (\App\Support\SchemaCache::has('user_ebook_library')) {
            try {
                $myEbooks = \App\Support\EbookLicense::shelf($user);          // last read first
                $waitingEbooks = \App\Support\EbookLicense::waiting($user);   // ordered, payment not checked yet
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // 8. Recommended Books for Account Hub Carousel (Cached pool instead of slow ORDER BY RAND)
        $recommendedBooks = collect();
        if (class_exists(\Modules\Book\Models\Book::class)) {
            try {
                $pool = \Illuminate\Support\Facades\Cache::remember('account_recommended_books_pool', 300, function () {
                    return \Modules\Book\Models\Book::where('is_active', true)
                        ->orderByDesc('sales_count')
                        ->latest('id')
                        ->take(24)
                        ->get();
                });
                $recommendedBooks = $pool->count() > 8 ? $pool->random(8) : $pool;
            } catch (\Throwable $e) {
                $recommendedBooks = collect();
            }
        }

        // 9. Continue Reading (Most recently read/accessed eBook)
        $recentReading = $myEbooks->firstWhere('state', 'read');

        // 11. Author Published Books Count
        $publishedBooksCount = 0;
        if (class_exists(\Modules\Book\Models\Book::class)) {
            try {
                if ($author) {
                    $publishedBooksCount = \Modules\Book\Models\Book::where(function($q) use ($author, $user) {
                        $q->where('author_link_id', $author->id)
                          ->orWhere('author_name', $user->name);
                    })->count();
                } elseif ($user->isAuthor()) {
                    $publishedBooksCount = \Modules\Book\Models\Book::where('author_name', $user->name)->count();
                }
            } catch (\Throwable $e) {
                $publishedBooksCount = 0;
            }
        }

        // 12. KYC Checklist & Percentage Calculation
        // Role-aware: every item can be filled on the KYC panel, so 100% is reachable for every role
        $profile = \App\Support\ProfileCompletion::of($user);
        $kycItems = array_map(fn ($i) => $i['done'], $profile['items']);
        $kycMissing = $profile['missing'];
        $kycPercent = $profile['percent'];

        // 13. Wallet & Royalty Balance
        $walletBalance = (float) ($author?->wallet_balance ?? 0);

        $monthlyRoyalty = 0.0;
        if (class_exists(\App\Models\AuthorRoyalty::class)) {
            try {
                $monthlyRoyalty += (float) \App\Models\AuthorRoyalty::where(function ($q) use ($user, $author) {
                        $q->where('user_id', $user->id);
                        if ($author) {
                            $q->orWhere('author_id', $author->id);
                        }
                    })
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->sum('royalty_amount');
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }
        if (class_exists(\App\Models\AuthorHonorarium::class)) {
            try {
                $monthlyRoyalty += (float) \App\Models\AuthorHonorarium::where(function ($q) use ($user, $author) {
                        $q->where('author_user_id', $user->id);
                        if ($author) {
                            $q->orWhere('author_id', $author->id);
                        }
                    })
                    ->where('payment_status', 'completed')
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->sum('author_amount');
            } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }
        }

        // 14. Library Registrations & Book Grants
        $myLibraryRegistrations = collect();
        if (class_exists(\App\Models\EventRegistration::class)) {
            try {
                $libCampaignIds = \App\Models\EventCampaign::query()
                    ->get()
                    ->filter(fn ($c) => $c->isLibrary())
                    ->pluck('id')
                    ->all();

                $myLibraryRegistrations = \App\Models\EventRegistration::with('campaign')
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id)
                          ->orWhere('phone', $user->phone);
                    })
                    ->where(function ($q) use ($libCampaignIds) {
                        if (!empty($libCampaignIds)) {
                            $q->whereIn('event_campaign_id', $libCampaignIds)
                              ->orWhereNotNull('form_data->library_name')
                              ->orWhereNotNull('form_data->reader_count');
                        } else {
                            $q->whereNotNull('form_data->library_name')
                              ->orWhereNotNull('form_data->reader_count');
                        }
                    })
                    ->latest('id')
                    ->get();
            } catch (\Throwable $e) {
                $myLibraryRegistrations = collect();
            }
        }

        return view('frontend.pages.my-account', compact(
            'user',
            'myOrders',
            'orderSearch',
            'orderStatus',
            'recentOrders',
            'totalOrdersCount',
            'deliveredOrdersCount',
            'totalSpentAmount',
            'pointsEarnedTotal',
            'wishlistItems',
            'affiliateOrders',
            'partner',
            'wishProducts',
            'tickets',
            'orderLines',
            'totalCommissionEarned',
            'author',
            'authorPosts',
            'blogCategories',
            'editPost',
            'lastOrder',
            'defaultAddress',
            'myEbooks',
            'waitingEbooks',
            'recentReading',
            'recommendedBooks',
            'publishedBooksCount',
            'kycItems',
            'kycMissing',
            'kycPercent',
            'walletBalance',
            'monthlyRoyalty',
            'myLibraryRegistrations'
        ));
    }

    /**
     * Update customer profile name, email, phone, and avatar.
     */
    /**
     * Canonical local form of a phone number (01XXXXXXXXX for Bangladesh) plus every spelling it can be stored under,
     * so "+8801…", "8801…" and "01…" are always the same number.
     */
    private function phoneForms(string $raw): array
    {
        $n = \App\Support\PhoneNormalizer::normalize($raw);

        return [
            'canonical' => $n['local_phone'] ?? $n['formatted_phone'] ?? trim($raw),
            'variants'  => $n['query_phones'] ?? [trim($raw)],
        ];
    }

    private function phoneInUseByOther(array $forms, int $userId): bool
    {
        return User::where('id', '!=', $userId)->whereIn('phone', $forms['variants'])->exists();
    }

    /** Step 1 of a phone change: send a one-time code to the NEW number. */
    public function sendPhoneOtp(Request $request)
    {
        $user = auth()->user();
        $data = $request->validate(['phone' => 'required|string|max:20']);
        $forms = $this->phoneForms($data['phone']);

        if (!preg_match('/^\+?\d{10,15}$/', $forms['canonical'])) {
            return response()->json(['success' => false, 'message' => 'সঠিক মোবাইল নম্বর দিন।'], 422);
        }
        if ($this->phoneInUseByOther($forms, $user->id)) {
            return response()->json(['success' => false, 'message' => 'এই মোবাইল নম্বরটি অন্য অ্যাকাউন্টে ব্যবহৃত হচ্ছে।'], 422);
        }

        $code = (string) random_int(100000, 999999);
        \Illuminate\Support\Facades\Cache::put('phone_change:' . $user->id, [
            'phone' => $forms['canonical'], 'hash' => Hash::make($code), 'attempts' => 0,
        ], now()->addMinutes(10));

        try {
            $sms = \App\Services\SmsService::send($forms['canonical'], "Idea Prokashon: your phone change code is {$code}. Do not share it.", ['purpose' => 'otp']);
            if (empty($sms['success']) && !empty($sms['code'])) {
                \Illuminate\Support\Facades\Cache::forget('phone_change:' . $user->id);

                return response()->json(['success' => false, 'message' => $sms['message']], 429);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Phone-change SMS failed: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'কোড পাঠানো হয়েছে (১০ মিনিট মেয়াদ)।']);
    }

    public function updateProfile(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'phone'     => 'required|string|max:20',
            'phone_otp' => 'nullable|string|max:10',
            'email'     => 'nullable|email|max:255|unique:users,email,' . $user->id,
            'avatar'    => 'nullable|file|mimes:jpg,jpeg,png,webp,avif,gif|max:25600',
        ], [
            'name.required'  => 'আপনার পুরো নাম লিখুন।',
            'phone.required' => 'মোবাইল নম্বর দেওয়া বাধ্যতামূলক।',
            'email.email'    => 'সঠিক ফরম্যাটের ইমেইল দিন।',
            'email.unique'   => 'এই ইমেইলটি অন্য অ্যাকাউন্টে ব্যবহৃত হচ্ছে।',
        ]);

        $updates = ['name' => $validated['name']];

        // The phone number is an identity (login, SMS, recovery): changing it needs a code sent to the NEW number.
        $new = $this->phoneForms($validated['phone']);
        $current = $this->phoneForms((string) $user->phone);
        if ($new['canonical'] !== $current['canonical']) {
            if ($this->phoneInUseByOther($new, $user->id)) {
                return back()->withErrors(['phone' => 'এই মোবাইল নম্বরটি অন্য অ্যাকাউন্টে ব্যবহৃত হচ্ছে।'])->withInput();
            }

            $key = 'phone_change:' . $user->id;
            $pending = \Illuminate\Support\Facades\Cache::get($key);
            $otp = trim((string) ($validated['phone_otp'] ?? ''));

            if (!$pending || $pending['phone'] !== $new['canonical'] || $otp === '') {
                return back()->withErrors(['phone' => 'নতুন নম্বরে পাঠানো কোড দিয়ে নম্বর যাচাই করুন।'])->withInput();
            }
            if ($pending['attempts'] >= 5) {
                \Illuminate\Support\Facades\Cache::forget($key);
                return back()->withErrors(['phone' => 'অনেকবার ভুল কোড দেওয়া হয়েছে। নতুন কোড নিন।'])->withInput();
            }
            if (!Hash::check($otp, $pending['hash'])) {
                $pending['attempts']++;
                \Illuminate\Support\Facades\Cache::put($key, $pending, now()->addMinutes(10));
                return back()->withErrors(['phone' => 'কোডটি সঠিক নয়।'])->withInput();
            }

            \Illuminate\Support\Facades\Cache::forget($key);
            $updates['phone'] = $new['canonical'];
            $updates['phone_verified_at'] = now();
        }

        if (!empty($validated['email'])) {
            $updates['email'] = $validated['email'];
        }

        if ($request->hasFile('avatar')) {
            $updates['avatar'] = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar'), 'avatars', 'public', 85, 600, 600);
        }

        $user->update($updates);

        return redirect()->route('my-account', ['tab' => 'loginSecurity'])
            ->with('success', 'আপনার প্রোফাইল তথ্য সফলভাবে হালনাগাদ করা হয়েছে!');
    }

    /**
     * Update customer default shipping address.
     */
    public function updateAddress(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'phone'    => 'required|string|max:20',
            'district' => 'required|string|max:100',
            'thana'    => 'nullable|string|max:100',
            'address'  => 'required|string|max:500',
        ], [
            'name.required'     => 'প্রাপকের নাম প্রদান করুন।',
            'phone.required'    => 'যোগাযোগের মোবাইল নম্বর প্রদান করুন।',
            'district.required' => 'জেলা নির্বাচন করুন।',
            'address.required'  => 'পূর্ণাঙ্গ ঠিকানা লিখুন।',
        ]);

        $regData = is_array($user->reg_data) ? $user->reg_data : [];
        $regData['shipping_name']     = $validated['name'];
        $regData['shipping_phone']    = $validated['phone'];
        $regData['district']          = $validated['district'];
        $regData['thana']             = $validated['thana'] ?? '';
        $regData['address']           = $validated['address'];

        $user->reg_data = $regData;
        $user->save();

        return redirect()->route('my-account', ['tab' => 'addresses'])
            ->with('success', 'আপনার ডেলিভারি ঠিকানা সফলভাবে সংরক্ষণ করা হয়েছে!');
    }

    /**
     * Change customer password.
     */
    public function updatePassword(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'current_password' => 'required|string',
            'password'         => [
                'required',
                'confirmed',
                'string',
                'min:8',
                'max:25',
                'regex:/[!@#$%^&*(),.?":{}|<>_\-+=]/',
            ],
        ], [
            'current_password.required' => 'বর্তমান পাসওয়ার্ড প্রদান করুন।',
            'password.required'         => 'নতুন পাসওয়ার্ড প্রদান করুন।',
            'password.min'              => 'নতুন পাসওয়ার্ড সর্বনিম্ন ৮ অক্ষরের হতে হবে।',
            'password.regex'            => 'নতুন পাসওয়ার্ডে অন্তত একটি স্পেশাল ক্যারেক্টার (যেমন: @, #, $, %, !, *) থাকতে হবে।',
            'password.confirmed'        => 'নতুন পাসওয়ার্ড এবং নিশ্চিতকরণ পাসওয়ার্ড মেলেনি।',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return redirect()->route('my-account', ['tab' => 'loginSecurity'])
                ->with('error', 'আপনার বর্তমান পাসওয়ার্ডটি সঠিক নয়!');
        }

        $user->password = Hash::make($request->password);
        $user->save();

        return redirect()->route('my-account', ['tab' => 'loginSecurity'])
            ->with('success', 'পাসওয়ার্ড সফলভাবে পরিবর্তন করা হয়েছে!');
    }

    /**
     * Get single order details JSON for live tracking modal.
     */
    public function orderDetails($id)
    {
        $user = auth()->user();
        $order = Order::ownedBy($user)->with('book')->findOrFail($id);

        $bookCover = null;
        if ($order->book && $order->book->cover_image) {
            $bookCover = str_starts_with($order->book->cover_image, 'http')
                ? $order->book->cover_image
                : asset('storage/' . ltrim($order->book->cover_image, '/'));
        }

        return response()->json([
            'success' => true,
            'order'   => [
                'id'                   => $order->id,
                'order_number'         => $order->order_number ?: ('#' . $order->id),
                'created_at'           => $order->created_at ? $order->created_at->format('d M, Y h:i A') : '',
                'status'               => $order->status,
                'status_label'         => $order->status_label ?? ucfirst($order->status),
                'payment_method'       => $order->payment_method_label ?? ucfirst($order->payment_method ?? 'Cash on Delivery'),
                'payment_status'       => $order->payment_status_label ?? ucfirst($order->payment_status ?? 'Pending'),
                'customer_name'        => $order->customer_name ?: $user->name,
                'customer_phone'       => $order->customer_phone ?: $user->phone,
                'full_address'         => $order->full_address ?: ($order->customer_address ?: '—'),
                'items'                => array_map(fn ($l) => array_diff_key($l, ['cart' => 1, 'id' => 1, 'type' => 1]), \App\Support\OrderLines::of([$order])[$order->id]),
                'cancel_reason'        => $order->cancel_reason,
                'delivery_slot'        => $order->delivery_slot,
                'book_title'           => $order->book?->title ?: ('অর্ডার #' . ($order->order_number ?? $order->id)),
                'book_author'          => $order->book?->author_name ?: 'আইডিয়া প্রকাশন',
                'book_cover'           => $bookCover,
                'quantity'             => (int) ($order->quantity ?: 1),
                'price'                => (float) $order->unit_price,
                'subtotal'             => round((float) $order->total_amount - (float) $order->shipping_cost - (float) $order->gift_wrap_fee + (float) $order->discount_amount, 2),
                'discount'             => (float) $order->discount_amount,
                'gift_wrap'            => (float) $order->gift_wrap_fee,
                'delivery_charge'      => (float) $order->shipping_cost,
                'paid_amount'          => (float) $order->paid_amount,
                'total_amount'         => (float) ($order->total_amount ?: 0),
                'tracking_code'        => $order->tracking_code,
                'courier_name'         => $order->courier_name,
                'track_url'            => route('order.track', ['order_number' => $order->order_number ?: $order->id]),
            ],
        ]);
    }

    /**
     * Remove item from wishlist.
     */
    public function removeFromWishlist(\Illuminate\Http\Request $request, $id)
    {
        $user = auth()->user();
        if (class_exists(Wishlist::class)) {
            Wishlist::where('user_id', $user->id)->where('id', $id)->delete();
        }

        if ($request->expectsJson()) {
            $remaining = class_exists(Wishlist::class) ? Wishlist::where('user_id', $user->id)->count() : 0;
            return response()->json([
                'success' => true,
                'remaining' => $remaining,
                'message' => 'পছন্দের তালিকা থেকে সরানো হয়েছে।',
            ]);
        }

        return redirect()->route('my-account', ['tab' => 'wishlist'])
            ->with('success', 'বইটি পছন্দের তালিকা থেকে অপসারণ করা হয়েছে।');
    }

    /**
     * Update Role-based KYC & Verification Profile (Author, Publisher, Seller, Reader).
     */
    public function updateKyc(Request $request)
    {
        $user = auth()->user();
        $role = $user->role ?: ($user->reg_type ?: 'buyer');
        $portal = ['author', 'publisher', 'seller'];

        // A seller says which kind they are; a business must give its name and trade licence, a representative needs neither.
        $asSeller = $request->input('requested_role', $user->reg_type ?: $user->role) === 'seller';
        $isBusiness = $asSeller && $request->input('seller_type') === 'business';
        \App\Support\SellerProfile::latinYear($request);

        $regData = is_array($user->reg_data) ? $user->reg_data : [];

        // Numbers typed with Bangla digits, spaces or dashes are accepted.
        $digits = fn (string $v) => strtr($v, array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
        if (is_string($nid = $request->input('nid'))) {
            $request->merge(['nid' => preg_replace('/[\s\-]+/u', '', $digits($nid))]);
        }
        $payoutType = $request->input('payout_account_type');
        if (is_string($account = $request->input('payout_account_details')) && in_array($payoutType, ['bkash', 'nagad', 'rocket'], true)) {
            $request->merge(['payout_account_details' => preg_replace('/^\+?88(?=01)/', '', preg_replace('/[\s\-]+/u', '', $digits($account)))]);
        }

        // Only a value that was actually changed is checked, so an old record never blocks the rest of the form.
        $nidRule = function ($attribute, $value, $fail) use ($regData) {
            if ($value !== ($regData['nid'] ?? null) && !preg_match('/^(\d{10}|\d{13}|\d{17})$/', (string) $value)) {
                $fail('NID নম্বর ১০, ১৩ বা ১৭ ডিজিটের হতে হবে।');
            }
        };
        $accountRule = function ($attribute, $value, $fail) use ($regData, $payoutType) {
            if ($value === ($regData['payout_details'] ?? null) && $payoutType === ($regData['payout_type'] ?? null)) {
                return;
            }
            if (!$payoutType) {
                $fail('আগে পেমেন্ট মাধ্যম বেছে নিন।');
            } elseif (in_array($payoutType, ['bkash', 'nagad'], true) && !preg_match('/^01[3-9]\d{8}$/', (string) $value)) {
                $fail('সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (01XXXXXXXXX)।');
            } elseif ($payoutType === 'rocket' && !preg_match('/^01[3-9]\d{8,9}$/', (string) $value)) {
                $fail('সঠিক রকেট নম্বর দিন (১১ বা ১২ ডিজিট)।');
            }
        };

        $validated = $request->validate([
            'name_bn'                => 'nullable|string|max:255',
            'name_en'                => 'nullable|string|max:255',
            'pen_name'               => 'nullable|string|max:255',
            'avatar'                 => 'nullable|file|mimes:jpg,jpeg,png,webp,avif,gif|max:10240',
            'genres'                 => 'nullable|array',
            'genres.*'               => 'nullable|string|max:500',
            'bio'                    => 'nullable|string|max:5000',
            'nid'                    => ['nullable', 'string', 'max:50', $nidRule],
            'nid_file'               => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
            'nid_back_file'          => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
            'payout_account_type'    => 'nullable|string|in:bkash,nagad,rocket,bank',
            'payout_account_details' => ['nullable', 'string', 'max:255', $accountRule],
            'publisher_name'         => 'nullable|string|max:255',
            'established'            => 'nullable|digits:4',
            'trade_license'          => 'nullable|string|max:100',
            'seller_trade_license'   => [\Illuminate\Validation\Rule::requiredIf($isBusiness), 'nullable', 'string', 'max:100'],
            'address'                => 'nullable|string|max:500',
            'district'               => 'nullable|string|max:100',
            'thana'                  => 'nullable|string|max:100',
            'requested_role'         => 'nullable|string|in:buyer,customer,author,publisher,seller',
        ] + array_replace(\App\Support\SellerProfile::rules(), [
            'seller_type' => [\Illuminate\Validation\Rule::requiredIf($asSeller && $request->has('requested_role')), 'nullable', 'in:representative,business'],
            'shop_name'   => [\Illuminate\Validation\Rule::requiredIf($isBusiness), 'nullable', 'string', 'max:255'],
            // shared with publishers, who have their own boxes
            'trade_license' => ['nullable', 'string', 'max:100'],
            'established'   => ['nullable', 'digits:4'],
        ]), [
            'seller_type.required'          => 'সেলারের ধরন বেছে নিন।',
            'shop_name.required'            => 'প্রতিষ্ঠানের নাম দিন।',
            'seller_trade_license.required' => 'প্রতিষ্ঠানের জন্য ট্রেড লাইসেন্স নম্বর দিতে হবে।',
        ], $this->kycAttributeNames());

        // Handle Requested Role Change/Upgrade from KYC. Staff accounts never change role from here.
        $staff = !in_array($user->role, [null, '', 'customer', 'buyer', 'author', 'publisher', 'seller'], true);
        $formRole = !empty($validated['requested_role'])
            ? ($validated['requested_role'] === 'customer' ? 'buyer' : $validated['requested_role'])
            : ($user->reg_type ?: $role);

        if (!empty($validated['requested_role']) && !$staff) {
            $approvedPortal = in_array($user->role, $portal, true) && $user->reg_status === 'approved';
            $regData['category'] = $formRole;

            if ($formRole === 'buyer') {
                if ($approvedPortal) {
                    if ($user->reg_type === $user->role || !$user->reg_type) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'requested_role' => 'অনুমোদিত ভূমিকা ছাড়তে এডমিনের সাথে যোগাযোগ করুন।',
                        ]);
                    }
                    $user->reg_type = $user->role;   // drop the pending switch
                } elseif (in_array($user->reg_type, $portal, true) || in_array($user->role, $portal, true)) {
                    // withdraw an application that was never approved
                    if (in_array($user->role, $portal, true)) {
                        $user->role = 'customer';
                    }
                    $user->reg_type = null;
                    $user->reg_status = 'approved';   // the normal state of a reader account
                }
            } elseif ($formRole === $user->role || in_array($formRole, \App\Support\AccountRole::extras($user), true)) {
                // it has this portal already; a switch that was waiting is dropped with it
                $user->reg_type = $user->role;
            } else {
                if ($approvedPortal && $user->reg_type !== $formRole && !$request->boolean('confirm_role_change')) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'confirm_role_change' => 'ভূমিকা বদলালে অনুমোদন না হওয়া পর্যন্ত বর্তমান ড্যাশবোর্ড বন্ধ থাকবে। রাজি থাকলে টিক দিন।',
                    ]);
                }
                $user->reg_type = $formRole;
                $user->reg_status = 'pending';
                $role = $formRole;
            }
        }

        // 1. Handle Avatar Upload (Optimized via ImageOptimizerService)
        if ($request->hasFile('avatar') && $request->file('avatar')->isValid()) {
            $oldAvatar = $user->avatar;
            $avatarPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar'), 'avatars', 'public', 85, 600, 600);
            $user->avatar = $avatarPath;
            $regData['avatar'] = $avatarPath;

            // An approved author's public page keeps the old photo until the admin approves the update.
            if ($user->isAuthor() && $user->reg_status === 'approved') {
                $public = \Modules\Author\Models\Author::where('user_id', $user->id)->first();
                if ($public && !$public->avatar) {
                    $oldAvatar ? $public->update(['avatar' => $oldAvatar]) : $regData['avatar_pending'] = true;
                }
            }
        }

        // 2. Handle NID Document Upload (both sides are private files)
        foreach (['nid_file', 'nid_back_file'] as $doc) {
            if ($request->hasFile($doc) && $request->file($doc)->isValid()) {
                $regData[$doc] = \App\Support\PrivateDocs::store($request->file($doc));
            }
        }

        // 3. Populate KYC Meta Fields. A box that was sent empty clears the saved answer.
        $keep = function (string $key, string $input, bool $blank = false) use (&$regData, $request, $validated) {
            if (!$request->has($input)) {
                return;
            }
            if (filled($validated[$input] ?? null)) {
                $regData[$key] = $validated[$input];
            } elseif ($blank) {
                $regData[$key] = '';   // stays empty instead of falling back to a default
            } else {
                unset($regData[$key]);
            }
        };

        $keep('name_bn', 'name_bn', true);
        $keep('name_en', 'name_en');
        $keep('nid', 'nid');
        $keep('payout_type', 'payout_account_type');
        $keep('payout_details', 'payout_account_details');
        $keep('address', 'address', true);
        $keep('district', 'district', true);
        $keep('thana', 'thana', true);

        // The boxes of the other roles are on the page but hidden; only the chosen role's ones count.
        if ($formRole === 'author') {
            $keep('pen_name', 'pen_name');
            $keep('bio', 'bio');
            if ($request->has('genres')) {
                $genres = array_values(array_filter(array_map('trim', preg_split('/[,،]/u', implode(',', array_filter($validated['genres'] ?? []))))));
                if ($genres) {
                    $regData['genres'] = $genres;
                } else {
                    unset($regData['genres']);
                }
            }
        } elseif ($formRole === 'publisher') {
            $keep('publisher_name', 'publisher_name');
            $keep('established', 'established');
            $keep('trade_license', 'trade_license');
        } elseif ($formRole === 'seller') {
            $keep('trade_license', 'seller_trade_license');
        }

        if ($asSeller) {
            // the licence has its own box (above); the publisher's hidden boxes must not overwrite the seller's answers
            $sellerInput = $validated;
            unset($sellerInput['trade_license']);
            $regData = \App\Support\SellerProfile::apply($regData, $sellerInput);
            $regData = \App\Support\SellerProfile::storeFiles($request, $regData);
        }

        $regData['kyc_submitted_at'] = now()->toIso8601String();
        if ($role === 'author' || $user->reg_type === 'author') {
            $regData['profile_update_status'] = 'pending';
        }

        // The account name is changed only in the security tab; this form fills it when the account has none.
        if (!trim((string) $user->name) && !empty($validated['name_bn'])) {
            $user->name = $validated['name_bn'];
        }

        $user->reg_data = $regData;
        $applicant = in_array($user->role, $portal, true) || in_array($user->reg_type, $portal, true);
        if (!$staff && $applicant && $user->reg_status !== 'approved') {
            $user->reg_status = 'pending';
        }
        $user->save();

        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_records_10');
        \Illuminate\Support\Facades\Cache::forget('admin_sidebar_pending_badges');

        // Nothing is copied to the public author page here: the admin's approval does that.
        $message = match (true) {
            !$applicant => 'আপনার তথ্য সংরক্ষণ হয়েছে।',
            $user->reg_status === 'approved' => $role === 'author'
                ? 'তথ্য সংরক্ষণ হয়েছে। লেখক পেজের পরিবর্তন এডমিন অনুমোদনের পর দেখা যাবে।'
                : 'আপনার তথ্য সংরক্ষণ হয়েছে।',
            default => 'তথ্য জমা হয়েছে। এডমিন পর্যালোচনা করে অনুমোদন দেবেন।',
        };

        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['redirect' => route('my-account', ['tab' => 'kyc'])]);
        }

        return redirect()->route('my-account', ['tab' => 'kyc'])->with('success', $message);
    }

    /** Bangla names for the fields, so an error never shows a technical key. */
    private function kycAttributeNames(): array
    {
        $names = [
            'name_bn' => 'বাংলা নাম', 'name_en' => 'ইংরেজি নাম', 'pen_name' => 'কলমনাম', 'avatar' => 'প্রোফাইল ছবি',
            'genres' => 'সাহিত্য শাখা', 'genres.*' => 'সাহিত্য শাখা', 'bio' => 'লেখক বায়ো', 'nid' => 'NID নম্বর',
            'nid_file' => 'NID-র সামনের পিঠ', 'nid_back_file' => 'NID-র পেছনের পিঠ',
            'payout_account_type' => 'পেমেন্ট মাধ্যম', 'payout_account_details' => 'অ্যাকাউন্ট নম্বর',
            'publisher_name' => 'প্রকাশনীর নাম', 'established' => 'প্রতিষ্ঠার সাল', 'trade_license' => 'ট্রেড লাইসেন্স নম্বর',
            'seller_trade_license' => 'ট্রেড লাইসেন্স নম্বর', 'address' => 'ঠিকানা', 'district' => 'জেলা', 'thana' => 'থানা / উপজেলা',
            'requested_role' => 'অ্যাকাউন্ট ভূমিকা',
        ];
        foreach (\App\Support\SellerProfile::FIELDS as $key => $field) {
            $names[$key] ??= $field[1];
        }
        foreach (\App\Support\SellerProfile::FILES as $key => [$label]) {
            $names[$key] ??= $label;
        }

        return $names;
    }
}
