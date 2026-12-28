<?php

declare(strict_types=1);

namespace Modules\Ebook\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserEbookLibrary;
use App\Support\Bn;
use App\Support\EbookCatalogue;
use App\Support\EbookBookmarks;
use App\Support\EbookLicense;
use App\Support\EbookShareImage;
use App\Support\EbookShop as Shop;
use App\Support\SchemaCache;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Ebook\Models\Ebook;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * E-book shop: catalogue (/ebooks), book page, online reader, free sample, claim, download and reading progress.
 * Access and file rules: App\Support\EbookShop.
 */
class EbookController extends Controller
{
    private const PER_PAGE = 24;

    /** Up to this many books each one gets a wide card; up to SMALL_SHOP one list with no shelves. */
    private const WIDE_SHOP = 6;
    private const SMALL_SHOP = 24;

    /** Shared eager loads and the review average for every card. */
    private function cards(): Builder
    {
        $q = Ebook::query()->with(['author:id,name,slug', 'category:id,name,slug'])->where('is_active', true);
        if (SchemaCache::has('reviews')) {
            $q->withAvg(['reviews' => fn ($r) => $r->where('is_approved', true)], 'rating')
              ->withCount(['reviews' => fn ($r) => $r->where('is_approved', true)]);
        }

        return $q;
    }

    /** The catalogue: a shop front, or a list when anything is searched, filtered or sorted. */
    public function index(Request $request): View|Response|JsonResponse|RedirectResponse
    {
        $c = EbookCatalogue::fromRequest($request);
        $json = $request->ajax() || $request->wantsJson();
        $data = [
            'c' => $c, 'f' => $c->f, 'menus' => [], 'chosen' => [], 'total' => 0, 'browsing' => $c->browsing(),
            'ebooks' => null, 'near' => collect(), 'nearLabel' => '', 'shelves' => [], 'spotlight' => null, 'wide' => collect(),
            'continueReading' => collect(), 'userLibraryIds' => [], 'seo' => $this->seo($c, [], 0, 1),
        ];
        if (!SchemaCache::has('ebooks')) {
            return $json ? response()->json(['results' => []]) : view('ebook::frontend.index', $data);
        }

        // suggestions while typing in the search box
        if ($json) {
            $rows = mb_strlen($c->f['search']) < 2 ? collect() : $c->order($c->apply($this->cards()))->take(7)->get();

            return response()->json(['results' => $rows->map(fn ($e) => [
                'title' => $e->title, 'author' => $e->author?->name ?: $e->author_name, 'cover_url' => $e->cover_url,
                'price' => Shop::price($e), 'price_text' => $e->is_free ? 'ফ্রি' : '৳' . Bn::num(round(Shop::price($e))),
                'is_free' => $e->is_free, 'url' => route('ebook.show', $e->slug ?: $e->id),
            ])]);
        }

        $user = $request->user();
        if ($user && SchemaCache::has('user_ebook_library')) {
            $data['userLibraryIds'] = UserEbookLibrary::where('user_id', $user->id)->where('is_active', true)->pluck('ebook_id')->all();
        }
        $data['chosen'] = $c->chosen();
        // the menus of the plain shop front are the same for everybody
        $data['menus'] = $c->browsing() ? $c->menus() : Cache::remember('ebookshop:menus:v3:' . $this->stamp(), 300, fn () => $c->menus());

        if (!$c->browsing()) {
            return view('ebook::frontend.index', $this->front($data, $user));
        }

        $list = $c->order($c->apply($this->cards()))->paginate(self::PER_PAGE)->appends(array_filter($c->f, fn ($v) => $v !== ''));
        if ($c->exists() && $list->currentPage() > $list->lastPage()) {
            return redirect($list->url($list->lastPage()));          // an old link to a page that is no longer there
        }
        $data['ebooks'] = $list;
        $data['total'] = $list->total();
        $data['seo'] = $this->seo($c, $data['chosen'], $list->total(), $list->currentPage());
        if ($list->total() === 0) {
            $data['near'] = $c->f['search'] !== '' ? $c->near($this->cards())->latest('id')->take(6)->get() : collect();
            $data['nearLabel'] = $data['near']->isNotEmpty() ? 'কাছাকাছি মিল' : 'এগুলো দেখতে পারেন';
            if ($data['near']->isEmpty()) {
                $data['near'] = $this->cards()->orderByDesc('read_count')->latest('id')->take(6)->get();
            }
        }

        return response()->view('ebook::frontend.index', $data, $c->exists() ? 200 : 404);
    }

    /**
     * The shop front. A small shop shows each book once and large; a bigger one adds shelves, and a book already
     * seen on a shelf above is not repeated below it.
     */
    private function front(array $data, ?User $user): array
    {
        $data['total'] = $total = Ebook::where('is_active', true)->count();
        $new = $this->cards()->latest('id')->take($total <= self::SMALL_SHOP ? self::SMALL_SHOP : 24)->get();

        if ($total <= self::WIDE_SHOP) {
            $data['wide'] = $new->sortByDesc(fn ($e) => (bool) $e->cover_url)->values();
        } else {
            $sold = $this->cards()->where('sales_count', '>', 0)->where('price', '>', 0)->where(fn ($w) => $w->whereNull('discount_price')->orWhere('discount_price', '>', 0))
                ->orderByDesc('sales_count')->orderByDesc('id')->take(24)->get();
            $data['spotlight'] = $sold->first(fn ($e) => $e->cover_url) ?: ($new->first(fn ($e) => $e->cover_url) ?: $new->first());
            $seen = [$data['spotlight']?->id => true];
            $shelf = function (string $label, Collection $books, string $url, bool $grid = false) use (&$seen, &$data) {
                $books = $books->reject(fn ($e) => isset($seen[$e->id]))->values();
                if ($books->count() < ($grid ? 1 : 3)) {
                    return;
                }
                $books = $grid ? $books : $books->take(14);
                $books->each(function ($e) use (&$seen) { $seen[$e->id] = true; });
                $data['shelves'][] = ['label' => $label, 'books' => $books, 'url' => $url, 'id' => 'ebShelf' . count($data['shelves']), 'grid' => $grid];
            };
            $c = $data['c'];
            if ($total <= self::SMALL_SHOP) {
                $shelf('সব ই-বুক', $new, $c->url(['sort' => 'latest']), true);
            } else {
                $shelf('বেশি বিক্রি', $sold, $c->url(['sort' => 'bestselling']));
                $shelf('নতুন', $new, $c->url(['sort' => 'latest']));
                $shelf('ছাড়ে', EbookCatalogue::sale($this->cards())->latest('id')->take(24)->get(), $c->url(['price' => 'sale']));
                $shelf('ফ্রি', EbookCatalogue::free($this->cards())->latest('id')->take(24)->get(), $c->url(['price' => 'free']));
                // the biggest subjects, one query each, only as many as fit a page
                $cats = collect(collect($data['menus'])->firstWhere('key', 'category')['items'] ?? [])->where('val', '!=', '')->where('child', false)->take(8);
                foreach ($cats as $cat) {
                    $of = new EbookCatalogue(['category' => $cat['val']] + $c->f);
                    $shelf($cat['name'], $of->apply($this->cards())->latest('id')->take(24)->get(), $cat['url']);
                }
            }
        }

        if ($user && SchemaCache::has('user_ebook_library')) {
            $rows = UserEbookLibrary::where('user_id', $user->id)->where('is_active', true)->whereBetween('progress_percent', [1, 99])
                ->latest('updated_at')->take(10)->pluck('progress_percent', 'ebook_id');
            $books = $rows->isEmpty() ? collect() : $this->cards()->whereIn('id', $rows->keys())->get()->keyBy('id');
            $data['continueReading'] = $rows->map(fn ($p, $id) => $books->get($id)?->setAttribute('reading_progress', (int) $p))->filter()->values();
        }

        return $data;
    }

    /** Changes when a book is added, edited or removed, so the menus never count yesterday's shop. */
    private function stamp(): string
    {
        $s = Ebook::where('is_active', true)->toBase()->selectRaw('COUNT(*) as n, MAX(updated_at) as t')->first();

        return md5($s->n . '|' . $s->t);
    }

    /** Title, description and address for search engines: one filter is a page of its own, a search or a mix of filters is not. */
    private function seo(EbookCatalogue $c, array $chosen, int $count, int $page): array
    {
        $one = count($chosen) === 1 && !isset($chosen['search']) && $c->f['sort'] === '' && $count > 0;
        $label = implode(' · ', $chosen);
        $name = match (true) {
            !$chosen                                     => $c->f['sort'] !== '' ? 'সব ই-বুক' : 'ই-বুক: বাংলা বইয়ের ডিজিটাল সংগ্রহ',
            array_keys($chosen) === ['author']           => $label . '-এর ই-বুক',
            array_keys($chosen) === ['search']           => $label . ' খোঁজার ফল',
            array_keys($chosen) === ['price'] && $c->f['price'] === 'sale' => 'ছাড়ে ই-বুক',
            default                                      => $label . ' ই-বুক',
        };

        return [
            'own'       => $chosen !== [] || $c->f['sort'] !== '',
            'heading'   => $name,
            'title'     => $name . ($page > 1 ? ' (পাতা ' . Bn::num($page) . ')' : '') . ' | আইডিয়া প্রকাশন',
            'desc'      => $chosen ? $name . ': আইডিয়া প্রকাশনের ' . Bn::num($count) . 'টি ই-বুক। ফোন, ট্যাব বা কম্পিউটারে অনলাইনে পড়ুন।' : 'আইডিয়া প্রকাশনের ই-বুক: ফ্রি ও পেইড বাংলা বই ফোন, ট্যাব বা কম্পিউটারে অনলাইনে পড়ুন।',
            'canonical' => $one ? $c->url($page > 1 ? ['page' => (string) $page] : []) : route('ebook.index'),
            'noindex'   => $c->browsing() && !$one,
        ];
    }

    /** Picture for a shared link of a book that has no cover: its title and author on a coloured board. */
    public function shareImage(string $slug): BinaryFileResponse
    {
        $path = EbookShareImage::path($this->findOr404($slug));
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function show(string $slug): View
    {
        $ebook = $this->findOr404($slug);
        $user = auth()->user();
        $ebook->loadMissing(['author', 'publisher', 'category']);
        $reviews = SchemaCache::has('reviews')
            ? $ebook->reviews()->where('is_approved', true)->with('user:id,name')->latest('id')->take(50)->get()
            : collect();

        $owns = Shop::owns($user, $ebook);
        $entry = Shop::entry($user, $ebook);

        $related = $this->cards()->where('id', '!=', $ebook->id)
            ->when($ebook->category_id, fn ($q) => $q->where('category_id', $ebook->category_id))
            ->latest('id')->take(10)->get();
        $byAuthor = $ebook->author_id
            ? $this->cards()->where('id', '!=', $ebook->id)->where('author_id', $ebook->author_id)->latest('id')->take(10)->get()
            : collect();
        $related = $related->reject(fn ($r) => $byAuthor->contains('id', $r->id))->take(10)->values();

        $full = Shop::fullFile($ebook);
        // reviewers who have the book in their library
        $readers = $reviews->isNotEmpty() && SchemaCache::has('user_ebook_library')
            ? UserEbookLibrary::where('ebook_id', $ebook->id)->where('is_active', true)->whereIn('user_id', $reviews->pluck('user_id')->filter())->pluck('user_id')->all()
            : [];

        return view('ebook::frontend.show', [
            'released'    => Shop::released($ebook),
            'readers'     => $readers,
            'ebook'       => $ebook,
            'reviews'     => $reviews,
            'reviewCount' => $reviews->count(),
            'avgRating'   => $reviews->count() ? round((float) $reviews->avg('rating'), 1) : null,
            'owns'        => $owns,
            'canRead'     => Shop::canReadFull($user, $ebook),
            'isStaff'     => Shop::isStaff($user, $ebook),
            'entry'       => $entry,
            'hasFile'     => (bool) $full,
            'kind'        => Shop::kind($full),
            'hasSample'   => Shop::hasSample($ebook),
            'canKeep'     => EbookLicense::canKeep($user, $ebook),
            'canPrint'    => EbookLicense::canPrint($user, $ebook),
            'price'       => Shop::price($ebook),
            'related'     => $related,
            'byAuthor'    => $byAuthor,
            // one review each; a new one waits for the admin, so look past the approved list
            'userReviewed'=> $user && SchemaCache::has('reviews') && $ebook->reviews()->where('user_id', $user->id)->exists(),
        ]);
    }

    /** Online reader: the whole book for those who may read it, otherwise the sample. */
    public function read(string $slug): View|RedirectResponse
    {
        $ebook = $this->findOr404($slug);
        $user = auth()->user();
        if (!Shop::released($ebook) && !Shop::isStaff($user, $ebook) && !Shop::hasSample($ebook)) {
            return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)->with('info', 'বইটি এখনো প্রকাশ হয়নি। প্রকাশের দিন থেকে এখানেই পড়া যাবে।');
        }
        if (!Shop::canReadFull($user, $ebook)) {
            return redirect()->route('ebook.preview', $ebook->slug ?: $ebook->id);
        }
        if (!Shop::fullFile($ebook)) {
            return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)->with('error', 'এই ই-বুকের ফাইল এখনো যুক্ত হয়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        }
        // one count per visitor per book per day
        if (Cache::add('ebook:read:' . $ebook->id . ':' . sha1((string) (auth()->id() ?: request()->ip())), 1, 86400)) {
            try { $ebook->increment('read_count'); } catch (\Throwable) {}
        }

        return $this->reader($ebook, false);
    }

    public function preview(string $slug): View|RedirectResponse
    {
        $ebook = $this->findOr404($slug);
        if (Shop::canReadFull(auth()->user(), $ebook) && Shop::fullFile($ebook)) {
            return redirect()->route('ebook.read', $ebook->slug ?: $ebook->id);
        }
        if (!Shop::hasSample($ebook)) {
            return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)->with('info', 'এই ই-বুকের নমুনা অংশ এখনো দেওয়া হয়নি।');
        }

        return $this->reader($ebook, true);
    }

    private function reader(Ebook $ebook, bool $sample): View
    {
        Shop::ensureSchema();
        $user = auth()->user();
        $entry = $sample ? null : Shop::entry($user, $ebook);
        $file = $sample ? Shop::sampleFile($ebook) : Shop::fullFile($ebook);
        $ticket = EbookLicense::ticket($user, $ebook, $sample);
        $owns = !$sample && Shop::owns($user, $ebook);

        return view('ebook::frontend.read', [
            'ebook'        => $ebook,
            'isSample'     => $sample,
            'readerType'   => Shop::kind($file) ?? 'epub',
            'streamUrl'    => $ticket['url'],
            'streamKey'    => $ticket['key'],
            'fileVersion'  => EbookLicense::version($sample ? $file : Shop::readerCopy($file, 'f' . $ebook->id)),
            'watermarkText'=> $sample ? 'নমুনা অংশ • আইডিয়া প্রকাশন' : EbookLicense::watermark($user),
            'canPrint'     => $owns && EbookLicense::canPrint($user, $ebook),
            'printPages'   => EbookLicense::settings()['print_pages'],
            'canKeep'      => $owns && EbookLicense::canKeep($user, $ebook),
            'placeAt'      => (int) ($entry?->read_at ?? 0),
            'backUrl'      => $owns && !Shop::isStaff($user, $ebook) ? route('my-account', ['tab' => 'digitalServices']) : route('ebook.show', $ebook->slug ?: $ebook->id),
            'libraryEntry' => $entry,
            'bookmarks'    => EbookBookmarks::of($entry),
            'nextBooks'    => $this->cards()->where('id', '!=', $ebook->id)->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [(int) $ebook->category_id])->latest('id')->limit(3)->get(),
            'openMark'     => $sample ? '' : mb_substr((string) request()->query('bm', ''), 0, 40),
            'highlights'   => $entry?->highlights_data ?? [],
            'startAt'      => $entry?->last_cfi ?: null,
            'startPage'    => (int) ($entry?->last_read_page ?: 1),
            'canSync'      => (bool) $user && !$sample,
            'price'        => Shop::price($ebook),
        ]);
    }

    /**
     * The file for the reader page, scrambled with the key of its ticket. Without a ticket (the address typed by hand,
     * a download manager) there is no file. Access is checked again here: a ticket alone is not enough.
     */
    public function stream(int|string $id, Request $request): StreamedResponse|JsonResponse
    {
        $user = auth()->user();
        $ebook = Ebook::find($id);
        if (!$ebook || !Shop::reachable($user, $ebook)) {
            return response()->json(['message' => 'ই-বুক পাওয়া যায়নি।'], 404);
        }
        $ticket = EbookLicense::openTicket($request->query('t'), $user, (int) $ebook->id);
        if (!$ticket || $request->headers->get('Sec-Fetch-Mode') === 'navigate') {
            return response()->json(['message' => 'পাতাটি অনেকক্ষণ খোলা ছিল। বইটি আবার খুলুন।'], 403);
        }
        if (!$ticket['s'] && !Shop::canReadFull($user, $ebook)) {
            return response()->json(['message' => 'বইটি পড়ার অনুমতি নেই।'], 403);
        }
        $path = $ticket['s'] ? Shop::sampleFile($ebook) : Shop::readerCopy(Shop::fullFile($ebook), 'f' . $ebook->id);
        if (!$path) {
            return response()->json(['message' => $ticket['s'] ? 'এই ই-বুকের নমুনা অংশ নেই।' : 'ই-বুকের ফাইল সার্ভারে পাওয়া যায়নি।'], 404);
        }

        return EbookLicense::send($path, $ticket['k']);
    }

    /** Add a free e-book to the library. */
    public function claim(Request $request, string $slug): RedirectResponse
    {
        if (!auth()->check()) {
            return redirect()->guest(route('login'))->with('info', 'ফ্রি বইটি লাইব্রেরিতে যুক্ত করতে আগে লগইন করুন।');
        }
        $ebook = $this->findOr404($slug);
        if (!Shop::isFree($ebook)) {
            return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)->with('error', 'এই বইটি পেইড। সংগ্রহ করতে কিনে নিন।');
        }
        UserEbookLibrary::updateOrCreate(['user_id' => auth()->id(), 'ebook_id' => $ebook->id], ['access_type' => 'free', 'is_active' => true]);

        return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)->with('success', 'বইটি আপনার লাইব্রেরিতে যুক্ত হয়েছে।');
    }

    /** Books are read here or kept offline inside the browser; the file itself is not handed out (old links end here). */
    public function download(string $slug): RedirectResponse
    {
        $ebook = $this->findOr404($slug);

        return redirect()->route('ebook.show', $ebook->slug ?: $ebook->id)
            ->with('info', 'ই-বুকের ফাইল ডাউনলোড করা যায় না। নেট ছাড়া পড়তে “অফলাইনে রাখুন” চাপুন।');
    }

    /**
     * Reader sync (signed-in readers with access):
     *   action=progress  — position (cfi / page) and percent
     *   action=bookmark  — add or change bookmarks;  action=unbookmark (ids) — remove them (App\Support\EbookBookmarks)
     *   action=highlights — replace the highlight list; with merge=1 (made offline) add to it, `removed` leaves it
     *   action=print     — count a print
     * `at` (ms) is when it was done on the device: an older place never replaces a newer one.
     */
    public function saveProgress(Request $request, int|string $id): JsonResponse
    {
        $user = auth()->user();
        $ebook = Ebook::find($id);
        if (!$user || !$ebook) {
            return response()->json(['success' => false], $user ? 404 : 401);
        }
        if (!Shop::canReadFull($user, $ebook)) {
            return response()->json(['success' => false, 'message' => 'অনুমতি নেই'], 403);
        }
        Shop::ensureSchema();
        $v = $request->validate([
            'action'           => 'nullable|in:progress,bookmark,unbookmark,highlights,print',
            'last_read_page'   => 'nullable|integer|min:1|max:100000',
            'progress_percent' => 'nullable|integer|min:0|max:100',
            'cfi'              => 'nullable|string|max:500',
            'bookmark_title'   => 'nullable|string|max:255',      // the page as it was before: one bookmark at a time
            'bookmark_id'      => 'nullable|string|max:40',
            'at'               => 'nullable|integer|min:0',
            'merge'            => 'nullable|boolean',
            'removed'          => 'nullable|array|max:500',
            'removed.*'        => 'string|max:500',
            'highlights'       => 'nullable|array|max:500',
            'highlights.*.cfi' => 'required_with:highlights|string|max:500',
            'highlights.*.text'=> 'nullable|string|max:2000',
            'highlights.*.note'=> 'nullable|string|max:2000',
            'highlights.*.page'=> 'nullable|integer|min:1|max:100000',
            'highlights.*.at'  => 'nullable|integer|min:0',
            'highlights.*.color'=> ['nullable', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
        ] + EbookBookmarks::rules());
        $entry = EbookLicense::entryFor($user, $ebook);
        $action = $v['action'] ?? 'progress';

        if ($action === 'print') {
            if (!EbookLicense::canPrint($user, $ebook)) {
                return response()->json(['success' => false, 'message' => 'প্রিন্ট এখন বন্ধ আছে।'], 403);
            }
            EbookLicense::quiet($entry, ['print_count' => (int) $entry->print_count + 1]);

            return response()->json(['success' => true]);
        }

        // one at a time: two devices that save together must not lose each other's work
        return DB::transaction(function () use ($entry, $action, $v) {
            $entry = UserEbookLibrary::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            return $this->record($entry, $action, $v);
        });
    }

    private function record(UserEbookLibrary $entry, string $action, array $v): JsonResponse
    {
        if ($action === 'bookmark') {
            $new = $v['bookmarks'] ?? [[
                'id' => preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($v['bookmark_id'] ?? '')) ?: uniqid('bm_'), 'page' => $v['last_read_page'] ?? null,
                'cfi' => $v['cfi'] ?? null, 'title' => $v['bookmark_title'] ?? '', 'at' => $v['at'] ?? null,
            ]];
            if (!EbookBookmarks::put($entry, $new)) {
                return response()->json(['success' => false, 'message' => 'একটি বইয়ে ' . Bn::num(EbookBookmarks::MAX) . 'টির বেশি বুকমার্ক রাখা যায় না। পুরোনো কিছু মুছে আবার দিন।', 'bookmarks' => EbookBookmarks::of($entry)], 422);
            }
        } elseif ($action === 'unbookmark') {
            $ids = array_values(array_filter(array_merge($v['bookmark_ids'] ?? [], [$v['bookmark_id'] ?? '']), fn ($i) => $i !== '' && $i !== null));
            if (!$ids) {
                return response()->json(['success' => false, 'message' => 'কোন বুকমার্ক মুছবেন তা বোঝা যায়নি।'], 422);
            }
            EbookBookmarks::drop($entry, $ids);
        } elseif ($action === 'highlights') {
            $list = collect($v['highlights'] ?? []);
            if (!empty($v['merge'])) {
                $list = $list->concat($entry->highlights_data ?? [])->unique('cfi')->reject(fn ($h) => in_array($h['cfi'] ?? '', $v['removed'] ?? [], true));
            }
            $entry->highlights_data = $list->take(500)->values()->all();
        } else {
            $at = min((int) ($v['at'] ?? 0) ?: (int) round(microtime(true) * 1000), (int) round(microtime(true) * 1000));
            if ($at < (int) $entry->read_at) {
                return response()->json(['success' => true, 'place' => EbookLicense::place($entry)]);
            }
            $entry->read_at = $at;
            if (!empty($v['cfi'])) $entry->last_cfi = $v['cfi'];
            if (!empty($v['last_read_page'])) $entry->last_read_page = $v['last_read_page'];
            if (isset($v['progress_percent'])) $entry->progress_percent = (int) $v['progress_percent'];
        }
        $entry->save();

        return response()->json(['success' => true, 'bookmarks' => EbookBookmarks::of($entry)]);
    }

    /** Active book by slug (or id); one taken off sale only for its readers, the author and staff. */
    private function findOr404(string|int $slug): Ebook
    {
        $raw = rawurldecode(trim((string) $slug));
        $e = Ebook::where('slug', $raw)->first()
            ?: (ctype_digit($raw) ? Ebook::find((int) $raw) : null)
            ?: Ebook::where('slug', \Illuminate\Support\Str::slug($raw))->first();
        if (!$e || !Shop::reachable(auth()->user(), $e)) {
            abort(404, 'ই-বুকটি পাওয়া যায়নি।');
        }

        return $e;
    }
}
