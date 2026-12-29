<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookBundle;
use App\Models\BundleItem;
use App\Models\PreOrder;
use App\Support\CartQuote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Book\Models\Book;

class BundleAdminController extends Controller
{
    public function index(): View
    {
        $bundles = BookBundle::with(['items.book'])->latest()->paginate(15, ['*'], 'bp');
        $preOrders = PreOrder::with('book')->latest()->paginate(15);
        $books = Book::where('is_active', true)->orderBy('title')->get(['id', 'title', 'price', 'discount_price']);
        $edit = request('edit') ? BookBundle::with('items')->find((int) request('edit')) : null;

        $activeBundlesCount = BookBundle::where('is_active', true)->count();
        $totalPreOrdersCount = PreOrder::where('status', 'registered')->count();

        return view('admin.bundles.index', compact(
            'bundles',
            'preOrders',
            'books',
            'edit',
            'activeBundlesCount',
            'totalPreOrdersCount'
        ));
    }

    public function storeBundle(Request $request): RedirectResponse
    {
        $this->save($request, new BookBundle());

        return redirect()->route('admin.bundles.index')->with('success', 'প্যাকেজটি তৈরি হয়েছে। চালু থাকলে এখনই সাইটে দেখা যাবে।');
    }

    public function updateBundle(Request $request, int $bundle): RedirectResponse
    {
        $this->save($request, BookBundle::findOrFail($bundle));

        return redirect()->route('admin.bundles.index')->with('success', 'প্যাকেজটি হালনাগাদ হয়েছে।');
    }

    public function toggleBundle(int $bundle): RedirectResponse
    {
        $b = BookBundle::findOrFail($bundle);
        $b->update(['is_active' => ! $b->is_active]);

        return back()->with('success', $b->is_active ? 'প্যাকেজটি সাইটে দেখা যাচ্ছে।' : 'প্যাকেজটি সাইট থেকে সরানো হয়েছে।');
    }

    public function destroyBundle(int $bundle): RedirectResponse
    {
        $b = BookBundle::findOrFail($bundle);
        DB::transaction(function () use ($b) {
            $b->items()->delete();
            $b->delete();
        });

        return back()->with('success', 'প্যাকেজটি মুছে ফেলা হয়েছে। আগের অর্ডারগুলো ঠিকই থাকছে।');
    }

    private function save(Request $request, BookBundle $bundle): void
    {
        $data = $request->validate([
            'title'        => 'required|string|max:255',
            'bundle_price' => 'required|numeric|gt:0',
            'description'  => 'nullable|string|max:2000',
            'book_ids'     => 'required|array|min:2|max:30',
            'book_ids.*'   => 'integer|distinct|exists:books,id',
        ], ['book_ids.min' => 'প্যাকেজে অন্তত দুটি বই লাগবে।', 'book_ids.required' => 'বই বাছুন।']);

        // the "regular price" is what the books cost one by one, never a number typed in
        $regular = (float) Book::whereIn('id', $data['book_ids'])->get()->sum(fn (Book $b) => CartQuote::bookPrice($b));
        if ($data['bundle_price'] >= $regular) {
            throw ValidationException::withMessages(['bundle_price' => 'প্যাকেজের দাম বইগুলোর মোট দামের (৳' . \App\Support\Bn::num(round($regular)) . ') চেয়ে কম হতে হবে।']);
        }
        DB::transaction(function () use ($request, $bundle, $data, $regular) {
            $bundle->fill([
                'title' => $data['title'], 'description' => $data['description'] ?? null,
                'slug' => $bundle->slug ?: (Str::slug($data['title']) ?: 'package') . '-' . strtolower(Str::random(5)),
                'regular_price' => $regular, 'bundle_price' => $data['bundle_price'],
                'discount_percent' => round(($regular - $data['bundle_price']) / $regular * 100, 1),
                'is_featured' => $request->boolean('is_featured'), 'is_active' => $request->boolean('is_active'),
            ])->save();
            $bundle->items()->delete();
            foreach ($data['book_ids'] as $id) {
                BundleItem::create(['bundle_id' => $bundle->id, 'book_id' => $id]);
            }
        });
    }

    public function updatePreOrderStatus(Request $request, PreOrder $preOrder): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:registered,confirmed,converted_to_order,cancelled',
        ]);

        $preOrder->update(['status' => $validated['status']]);

        return redirect()->route('admin.bundles.index')->with('success', 'প্রি-অর্ডার স্ট্যাটাস আপডেট হয়েছে।');
    }
}
