<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Bn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Review\Models\Review;

/** Every review and comment readers leave; nothing shows on the site before it is approved here. */
class ReviewAdminController extends Controller
{
    /** kind => [column, table, label] */
    private const KINDS = [
        'book' => ['book_id', 'books', 'বই'], 'ebook' => ['ebook_id', 'ebooks', 'ই-বুক'],
        'product' => ['product_id', 'products', 'পণ্য'], 'blog' => ['blog_post_id', 'blog_posts', 'ব্লগ'],
    ];

    public function index(Request $request): View
    {
        $state = $request->query('state') === 'shown' ? 'shown' : 'waiting';
        $kind = array_key_exists((string) $request->query('kind'), self::KINDS) ? $request->query('kind') : '';
        $reviews = Review::with('user:id,name')->where('is_approved', $state === 'shown')
            ->when($kind, fn (Builder $q) => $q->whereNotNull(self::KINDS[$kind][0]))
            ->when($request->filled('q'), fn (Builder $q) => $q->where(fn ($w) => $w->where('comment', 'like', '%' . $request->query('q') . '%')->orWhere('reviewer_name', 'like', '%' . $request->query('q') . '%')))
            ->latest('id')->paginate(30)->withQueryString();

        $titles = [];
        foreach (self::KINDS as $k => [$column, $table, $label]) {
            $ids = $reviews->pluck($column)->filter()->unique()->all();
            $titles[$k] = $ids ? DB::table($table)->whereIn('id', $ids)->pluck('title', 'id') : collect();
        }

        return view('admin.reviews.index', [
            'reviews' => $reviews, 'state' => $state, 'kind' => $kind, 'kinds' => array_map(fn ($k) => $k[2], self::KINDS),
            'counts' => ['waiting' => Review::where('is_approved', false)->count(), 'shown' => Review::where('is_approved', true)->count()],
            'about' => function (Review $r) use ($titles) {
                foreach (self::KINDS as $k => [$column, , $label]) {
                    if ($r->{$column}) {
                        return [$label, $titles[$k][$r->{$column}] ?? 'মুছে ফেলা'];
                    }
                }

                return ['', '—'];
            },
        ]);
    }

    public function decide(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'action' => 'required|in:approve,hide,delete'], ['ids.required' => 'আগে মন্তব্য বেছে নিন।']);
        $reviews = Review::whereIn('id', $data['ids'])->get();
        foreach ($reviews as $r) {
            $data['action'] === 'delete' ? $r->delete() : $r->update(['is_approved' => $data['action'] === 'approve']);
        }
        Product::whereIn('id', $reviews->pluck('product_id')->filter()->unique())->get()->each->refreshRating();
        $word = ['approve' => 'অনুমোদন', 'hide' => 'সাইট থেকে সরানো', 'delete' => 'মুছে ফেলা'][$data['action']];

        return back()->with('success', Bn::num($reviews->count()) . "টি মন্তব্য {$word} হয়েছে।");
    }
}
