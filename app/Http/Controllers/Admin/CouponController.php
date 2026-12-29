<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\OrderEffects;
use App\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Discount codes: how much, for what, until when, how many times. Not mapped for staff, so only the main admin gets here. */
class CouponController extends Controller
{
    public function __construct(private AdminAccessService $access)
    {
    }

    public function index(Request $request): View
    {
        $coupons = Coupon::latest('id')->paginate(30);
        $used = Order::whereIn('coupon_code', $coupons->pluck('code'))->whereNotIn('status', OrderEffects::DEAD)
            ->selectRaw('coupon_code, COUNT(*) AS n, SUM(discount_amount) AS off')->groupBy('coupon_code')->get()->keyBy('coupon_code');

        return view('admin.coupons.index', ['coupons' => $coupons, 'used' => $used, 'edit' => $request->query('edit') ? Coupon::find((int) $request->query('edit')) : null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $coupon = Coupon::create($this->read($request));
        $this->access->log('coupon_create', "কুপন {$coupon->code} তৈরি");

        return redirect()->route('admin.coupons.index')->with('success', "কুপন {$coupon->code} তৈরি হয়েছে।");
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->read($request, $coupon));
        $this->access->log('coupon_update', "কুপন {$coupon->code} বদল");

        return redirect()->route('admin.coupons.index')->with('success', "কুপন {$coupon->code} হালনাগাদ হয়েছে।");
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();
        $this->access->log('coupon_delete', "কুপন {$coupon->code} মুছে ফেলা");

        return redirect()->route('admin.coupons.index')->with('success', "কুপন {$coupon->code} মুছে ফেলা হয়েছে। আগের অর্ডারের ছাড় ঠিকই থাকছে।");
    }

    private function read(Request $request, ?Coupon $coupon = null): array
    {
        $request->merge([
            'code' => Coupon::clean($request->input('code')),
            'customer_phone' => PhoneNormalizer::toLocal(Bn::latin((string) $request->input('customer_phone'))) ?: null,
        ]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'note' => 'nullable|string|max:200',
            'type' => 'required|in:percent,fixed',
            'value' => ['required', 'numeric', 'gt:0', $request->input('type') === 'percent' ? 'max:100' : 'max:100000'],
            'max_discount' => 'nullable|numeric|min:0',
            'min_order' => 'nullable|numeric|min:0',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'usage_limit' => 'nullable|integer|min:1',
            'per_customer' => 'nullable|integer|min:1',
            'applies_to' => ['required', Rule::in(array_keys(Coupon::APPLIES))],
            'item_ids' => 'nullable|string|max:1000',
            'customer_phone' => 'nullable|string|max:20',
        ], ['code.regex' => 'কোডে শুধু ইংরেজি অক্ষর, সংখ্যা, - ও _ চলবে।', 'code.unique' => 'এই কোড আগেই আছে।', 'ends_at.after_or_equal' => 'শেষের তারিখ শুরুর আগে হতে পারে না।']);

        preg_match_all('/\d+/', Bn::latin((string) ($data['item_ids'] ?? '')), $ids);
        $data['item_ids'] = array_values(array_unique(array_map('intval', $ids[0]))) ?: null;
        if ($data['item_ids'] && $data['applies_to'] === 'all') {
            throw \Illuminate\Validation\ValidationException::withMessages(['applies_to' => 'নির্দিষ্ট পণ্যের আইডি দিলে সেটি বই, ই-বুক না কোন ধরনের পণ্য, সেটিও বাছুন।']);
        }
        if (! empty($data['ends_at']) && strlen((string) $data['ends_at']) <= 10) {
            $data['ends_at'] .= ' 23:59:59';                               // the last day counts in full
        }

        return array_merge($data, ['min_order' => $data['min_order'] ?? 0, 'is_active' => $request->boolean('is_active')]);
    }
}
