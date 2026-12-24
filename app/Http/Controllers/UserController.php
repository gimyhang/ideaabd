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

        $ordersQuery = Order::where('user_id', $user->id)
            ->with(['book'])
            ->when($orderSearch, function ($q, $term) {
                $like = '%' . $term . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('order_number', 'like', $like)
                      ->orWhere('id', 'like', $like)
                      ->orWhereHas('book', fn($bq) => $bq->where('title', 'like', $like));
                });
            })
            ->when($orderStatus && $orderStatus !== 'all', fn ($q) => $q->where('status', $orderStatus));

        $myOrders = $ordersQuery->latest('id')->paginate(8, ['*'], 'orders_page')->withQueryString();

        // 2. Customer Summary KPIs (Single combined query)
        $orderAgg = Order::where('user_id', $user->id)
            ->selectRaw("
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled', 'rejected') THEN total_amount ELSE 0 END), 0) as total_spent,
                COALESCE(SUM(points_earned), 0) as total_points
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

        // 4. Affiliate Earnings
        $affiliateOrders = Order::where('affiliate_id', $user->id)->latest('id')->get();
        $totalCommissionEarned = $affiliateOrders->sum('commission_amount');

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

                if ($user->role === 'author' || $user->reg_type === 'author' || $author || (clone $authorPostsQuery)->exists()) {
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
        $recentOrders = Order::where('user_id', $user->id)->with('book')->latest('id')->take(3)->get();
        $lastOrder = $recentOrders->first();
        $defaultAddress = [
            'name'     => $lastOrder?->customer_name ?: $user->name,
            'phone'    => $lastOrder?->customer_phone ?: $user->phone,
            'district' => $lastOrder?->district ?: ($regData['district'] ?? ''),
            'thana'    => $lastOrder?->thana ?: ($regData['thana'] ?? ''),
            'address'  => $lastOrder?->customer_address ?: ($regData['address'] ?? ''),
        ];

        // 7. User's E-Book Library (Strictly verified purchases and claimed free books)
        $myEbooks = collect();
        if (\App\Support\SchemaCache::has('user_ebook_library')) {
            try {
                $myEbooks = \App\Models\UserEbookLibrary::where('user_id', $user->id)
                    ->with(['ebook.author', 'ebook.category'])
                    ->where('is_active', true)
                    ->where(function ($q) {
                        $q->where('access_type', 'purchased')
                          ->orWhereHas('ebook', fn ($eq) => $eq->where('price', '<=', 0));
                    })
                    ->latest('id')
                    ->get();
            } catch (\Throwable $e) {
                $myEbooks = collect();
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
        $recentReading = $myEbooks->first();

        // 11. Author Published Books Count
        $publishedBooksCount = 0;
        if (class_exists(\Modules\Book\Models\Book::class)) {
            try {
                if ($author) {
                    $publishedBooksCount = \Modules\Book\Models\Book::where(function($q) use ($author, $user) {
                        $q->where('author_link_id', $author->id)
                          ->orWhere('author_name', $user->name);
                    })->count();
                } elseif ($user->role === 'author' || $user->reg_type === 'author') {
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
        if ($walletBalance <= 0 && $totalCommissionEarned > 0) {
            $walletBalance = (float) $totalCommissionEarned;
        }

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
                $libCampaignIds = \App\Models\EventCampaign::select(['id', 'slug', 'kind'])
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
            'totalCommissionEarned',
            'author',
            'authorPosts',
            'blogCategories',
            'editPost',
            'lastOrder',
            'defaultAddress',
            'myEbooks',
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
        $order = Order::where('user_id', $user->id)->with('book')->findOrFail($id);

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
                'book_title'           => $order->book?->title ?: ('বই অর্ডার #' . ($order->order_number ?? $order->id)),
                'book_author'          => $order->book?->author_name ?: 'আইডিয়া প্রকাশন',
                'book_cover'           => $bookCover,
                'quantity'             => (int) ($order->quantity ?: 1),
                'price'                => (float) ($order->book?->price ?: 0),
                'subtotal'             => (float) ($order->subtotal ?: ($order->total_amount - ($order->delivery_charge ?? 0))),
                'delivery_charge'      => (float) ($order->delivery_charge ?: 0),
                'total_amount'         => (float) ($order->total_amount ?: 0),
                'tracking_code'        => $order->tracking_code,
                'courier_name'         => $order->courier_name,
                'notes'                => $order->notes,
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

        // A seller says which kind they are; a business must give its name and trade licence, a representative needs neither.
        $asSeller = $request->input('requested_role', $user->reg_type ?: $user->role) === 'seller';
        $isBusiness = $asSeller && $request->input('seller_type') === 'business';
        \App\Support\SellerProfile::latinYear($request);

        $validated = $request->validate([
            'name'                   => 'nullable|string|max:255',
            'name_bn'                => 'nullable|string|max:255',
            'name_en'                => 'nullable|string|max:255',
            'pen_name'               => 'nullable|string|max:255',
            'avatar'                 => 'nullable|file|mimes:jpg,jpeg,png,webp,avif,gif|max:25600',
            'genres'                 => 'nullable|array',
            'genres.*'               => 'nullable|string|max:100',
            'bio'                    => 'nullable|string|max:5000',
            'nid'                    => 'nullable|string|max:50',
            'nid_file'               => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
            'payout_account_type'    => 'nullable|string|max:50',
            'payout_account_details' => 'nullable|string|max:255',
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
            'seller_type.required'          => 'বিক্রেতার ধরন বেছে নিন।',
            'shop_name.required'            => 'প্রতিষ্ঠানের নাম দিন।',
            'seller_trade_license.required' => 'প্রতিষ্ঠানের জন্য ট্রেড লাইসেন্স নম্বর দিতে হবে।',
        ]);

        $regData = is_array($user->reg_data) ? $user->reg_data : [];

        // Handle Requested Role Change/Upgrade from KYC
        if (!empty($validated['requested_role'])) {
            $targetRole = ($validated['requested_role'] === 'customer') ? 'buyer' : $validated['requested_role'];
            $regData['category'] = $targetRole;
            if ($targetRole !== 'buyer' && $user->role !== $targetRole) {
                $user->reg_type = $targetRole;
                $user->reg_status = 'pending';
                $role = $targetRole;
            }
        }

        // 1. Handle Avatar Upload (Optimized via ImageOptimizerService)
        if ($request->hasFile('avatar') && $request->file('avatar')->isValid()) {
            $avatarPath = \App\Services\ImageOptimizerService::convertAndStore($request->file('avatar'), 'avatars', 'public', 85, 600, 600);
            $user->avatar = $avatarPath;
            $regData['avatar'] = $avatarPath;
        }

        // 2. Handle NID Document Upload
        if ($request->hasFile('nid_file') && $request->file('nid_file')->isValid()) {
            $nidPath = \App\Support\PrivateDocs::store($request->file('nid_file'));
            $regData['nid_file'] = $nidPath;
        }

        // 3. Populate KYC Meta Fields
        if (!empty($validated['name_bn'])) $regData['name_bn'] = $validated['name_bn'];
        if (!empty($validated['name_en'])) $regData['name_en'] = $validated['name_en'];
        if (!empty($validated['pen_name'])) $regData['pen_name'] = $validated['pen_name'];
        if ($genres = array_values(array_filter($validated['genres'] ?? []))) $regData['genres'] = $genres;   // an empty box wipes nothing
        if (!empty($validated['bio'])) $regData['bio'] = $validated['bio'];
        if (!empty($validated['nid'])) $regData['nid'] = $validated['nid'];
        if (!empty($validated['payout_account_type'])) $regData['payout_type'] = $validated['payout_account_type'];
        if (!empty($validated['payout_account_details'])) $regData['payout_details'] = $validated['payout_account_details'];
        if (!empty($validated['publisher_name'])) $regData['publisher_name'] = $validated['publisher_name'];
        if (!empty($validated['established'])) $regData['established'] = $validated['established'];
        // publisher and seller each have their own licence box; the chosen role's one counts
        $license = $asSeller ? ($validated['seller_trade_license'] ?? null) : ($validated['trade_license'] ?? null);
        if (!empty($license)) $regData['trade_license'] = $license;
        if ($asSeller) {
            // the licence has its own box (above); the publisher's hidden boxes must not overwrite the seller's answers
            $sellerInput = $validated;
            unset($sellerInput['trade_license']);
            $regData = \App\Support\SellerProfile::apply($regData, $sellerInput);
            $regData = \App\Support\SellerProfile::storeFiles($request, $regData);
        }
        if (!empty($validated['address'])) $regData['address'] = $validated['address'];
        if (!empty($validated['district'])) $regData['district'] = $validated['district'];
        if (!empty($validated['thana'])) $regData['thana'] = $validated['thana'];

        $regData['kyc_submitted_at'] = now()->toIso8601String();
        if ($role === 'author' || $user->reg_type === 'author') {
            $regData['profile_update_status'] = 'pending';
        }

        // Update User Model
        if (!empty($validated['name_bn'])) {
            $user->name = $validated['name_bn'];
        } elseif (!empty($validated['name'])) {
            $user->name = $validated['name'];
        }

        $user->reg_data = $regData;
        if ($user->reg_status !== 'approved') {
            $user->reg_status = 'pending';
        }
        $user->save();

        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_alerts');
        \Illuminate\Support\Facades\Cache::forget('admin_dash_pending_records_10');
        \Illuminate\Support\Facades\Cache::forget('admin_sidebar_pending_badges');

        // 4. Sync with Module Models (Author / Publisher)
        if (($role === 'author' || $user->reg_type === 'author') && class_exists(\Modules\Author\Models\Author::class)) {
            try {
                \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'                   => $user->name,
                    'name_bn'                => $validated['name_bn'] ?? null,
                    'name_en'                => $validated['name_en'] ?? null,
                    'bio'                    => $validated['bio'] ?? null,
                    'avatar'                 => $user->avatar,
                    'email'                  => $user->email,
                    'phone'                  => $user->phone,
                    'user_id'                => $user->id,
                    'payout_account_type'    => $validated['payout_account_type'] ?? 'bkash',
                    'payout_account_details' => $validated['payout_account_details'] ?? null,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Author KYC sync error: ' . $e->getMessage());
            }
        }

        return redirect()->route('my-account', ['tab' => 'kyc'])
            ->with('success', 'আপনার KYC ভেরিফিকেশন তথ্য সফলভাবে জমা দেওয়া হয়েছে! এডমিন পর্যালোচনার পর ভেরিফাইড ব্যাজ সক্রিয় হবে।');
    }
}

