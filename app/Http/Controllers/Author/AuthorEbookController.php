<?php

namespace App\Http\Controllers\Author;

use App\Http\Controllers\Controller;
use App\Support\Bn;
use App\Support\EbookRevision;
use App\Support\EbookShop;
use App\Support\EbookUpload;
use App\Support\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Book\Models\Category;
use Modules\Ebook\Models\Ebook;
use Modules\Publisher\Models\Publisher;

/** An author's own e-books. Files: App\Support\EbookUpload. Approval and edits of live books: App\Support\EbookRevision. */
class AuthorEbookController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;

    /** An e-book of the signed-in author, or 404. */
    private function mine(int $id): Ebook
    {
        EbookShop::ensureSchema();
        $user = auth()->user();

        return Ebook::ownedBy($user, $user->getAuthorRecord())->findOrFail($id);
    }

    public function index(Request $request): View
    {
        EbookShop::ensureSchema();
        $user = auth()->user();
        $author = $user->getAuthorRecord();

        $ebooks = Ebook::ownedBy($user, $author)->with('category')
            ->when($request->filled('status'), fn ($q) => $q->where('mod_status', (string) $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->where('title', 'like', '%' . addcslashes((string) $request->input('search'), '%_\\') . '%'))
            ->latest('id')->paginate(15)->withQueryString();

        return view('author.ebooks.index', compact('ebooks', 'author'));
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function show(int $id): View
    {
        return $this->edit($id);
    }

    public function edit(int $id): View
    {
        return $this->form($this->mine($id));
    }

    private function form(?Ebook $ebook): View
    {
        $draft = $ebook?->draft();                                    // the author goes on from the last text sent, approved or not
        $list = fn ($q, $id) => $q->where(fn ($w) => $w->where('is_active', true)->orWhere('id', $id))->orderBy('name')->get(['id', 'name']);

        return view('author.ebooks.form', [
            'live'       => $ebook,
            'ebook'      => $draft,
            'author'     => auth()->user()->getAuthorRecord(),
            'categories' => $list(Category::query(), old('category_id', $draft?->category_id)),
            'publishers' => $list(Publisher::query(), $draft?->publisher_id),
            'guarded'    => $ebook && EbookRevision::guarded($ebook),
        ]);
    }

    /** A subject the list does not have. Usable for this book at once; shown in the shop when an admin switches it on. */
    public function quickStoreCategory(Request $request): \Illuminate\Http\JsonResponse
    {
        $name = trim($request->validate(['name' => 'required|string|max:100'], ['name.required' => 'বিষয়ের নাম দিন।'])['name']);
        $category = \App\Support\SameNames::find('category', $name)
            ?? Category::create(['name' => $name, 'slug' => (Str::slug($name) ?: 'cat') . '-' . Str::lower(Str::random(6)), 'is_active' => false]);

        return response()->json([
            'success' => true,
            'id'      => $category->id,
            'name'    => $category->name,
            'message' => $category->is_active ? "“{$category->name}” বেছে নেওয়া হয়েছে।" : "“{$category->name}” বেছে নেওয়া হয়েছে। অ্যাডমিন দেখে চালু করবেন।",
        ]);
    }

    /** The form's fields, checked. A new book needs its main file and the author's consent. */
    private function checked(Request $request, ?Ebook $ebook): array
    {
        EbookUpload::restore($request);
        $hasMain = $ebook && $ebook->draft()->file_path;

        $v = $request->validate([
            'title'              => 'required|string|max:255',
            'subtitle'           => 'nullable|string|max:255',
            'isbn'               => 'nullable|string|max:50',
            'category_id'        => 'required|exists:categories,id',
            'publisher_id'       => 'nullable|exists:publishers,id',
            'description'        => 'required|string|min:20|max:20000',
            'price'              => 'required|numeric|min:0|max:9999999',
            'pages'              => 'nullable|integer|min:0|max:100000',
            'preview_page_limit' => 'nullable|integer|min:1|max:100',
            'terms_agree'        => $ebook ? 'nullable' : 'accepted',
            'cover_image'        => EbookUpload::rules('cover_image'),
            'file_path'          => EbookUpload::rules('file_path', !$hasMain),
            'epub_file_path'     => EbookUpload::rules('epub_file_path'),
            'sample_file_path'   => EbookUpload::rules('sample_file_path'),
        ], EbookUpload::messages() + [
            'title.required'       => 'ই-বুকের নাম দিন।',
            'category_id.required' => 'বিষয় বেছে নিন।',
            'description.required' => 'বইটির বিবরণ লিখুন।',
            'description.min'      => 'বিবরণ অন্তত ২০ অক্ষরের হতে হবে।',
            'price.required'       => 'বিক্রির দাম দিন। ফ্রি হলে ০ লিখুন।',
            'terms_agree.accepted' => 'প্রকাশনার শর্তে সম্মতি দিন।',
        ]);

        foreach (['file_path', 'epub_file_path'] as $f) {
            if ($request->hasFile($f) && ($twin = EbookUpload::twin($request->file($f)->getRealPath(), $ebook?->id))) {
                $own = in_array(auth()->id(), [(int) $twin->author_user_id, (int) $twin->submitted_by], true);
                throw ValidationException::withMessages([$f => $own ? "এই ফাইলটি আপনার “{$twin->title}” বইয়ে আগেই আছে।" : 'এই ফাইলটি সাইটে আগেই আছে। বইটি আপনার হলে আমাদের জানান।']);
            }
        }
        $draft = $ebook?->draft();
        $path = fn (string $f) => $request->hasFile($f) ? $request->file($f)->getRealPath() : EbookShop::path($draft?->{$f});
        if ($request->hasFile('sample_file_path')) {
            foreach (['file_path', 'epub_file_path'] as $f) {
                if (EbookUpload::same($path('sample_file_path'), $path($f))) {
                    throw ValidationException::withMessages(['sample_file_path' => 'নমুনা আর পুরো বই একই ফাইল। নমুনায় শুধু প্রথম কয়েক পৃষ্ঠা দিন, বা ঘরটি খালি রাখুন।']);
                }
            }
        }

        return array_diff_key($v, array_flip(['file_path', 'epub_file_path', 'sample_file_path', 'cover_image', 'terms_agree']));
    }

    private function keep(UploadedFile $file, string $folder): string
    {
        return $file->storeAs('ebooks/' . $folder, Str::random(40) . '.' . strtolower($file->getClientOriginalExtension()), 'public');
    }

    public function store(Request $request): RedirectResponse
    {
        EbookShop::ensureSchema();
        $user = auth()->user();
        $author = $user->getAuthorRecord();
        $v = $this->checked($request, null);
        $authorName = $author?->name ?: $user->name;

        $main = $request->file('file_path');
        $epub = $request->file('epub_file_path');
        $sample = $request->file('sample_file_path');
        // what the author left empty and the book itself knows
        $meta = EbookUpload::inspect($main->getRealPath())['meta'] + ($epub ? EbookUpload::inspect($epub->getRealPath())['meta'] : []);
        $cover = $request->file('cover_image');
        foreach (array_filter([$epub, $main]) as $f) {
            $cover ??= EbookUpload::inspect($f->getRealPath())['kind'] === 'epub' ? EbookUpload::coverOf($f->getRealPath()) : null;
        }

        $slug = Str::slug($v['title']) ?: 'ebook-' . time();
        if (Ebook::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(6));
        }

        $ebook = new Ebook();
        $ebook->forceFill([
            'author_user_id'     => $user->id,
            'author_id'          => $author?->id,
            'author_name'        => $authorName,
            'category_id'        => $v['category_id'],
            'publisher_id'       => $v['publisher_id'] ?? null,
            'title'              => $v['title'],
            'subtitle'           => $v['subtitle'] ?? null,
            'isbn'               => $v['isbn'] ?? ($meta['isbn'] ?? null),
            'slug'               => $slug,
            'description'        => $v['description'],
            'price'              => $v['price'],
            'royalty_percentage' => 50.00,                            // standard author share
            'cover_image'        => $this->processCoverImage($cover, $v['title'], $authorName),
            'file_path'          => $this->keep($main, 'files'),
            'epub_file_path'     => $epub ? $this->keep($epub, 'epubs') : null,
            'sample_file_path'   => $sample ? $this->keep($sample, 'samples') : null,
            'pages'              => (int) ($v['pages'] ?? 0) ?: (int) ($meta['pages'] ?? 0),
            'preview_page_limit' => (int) ($v['preview_page_limit'] ?? 0) ?: SiteSetting::ebookPreviewLimit(),
            'drm_enabled'        => true,
            'is_active'          => false,                            // on sale only after an admin approves it
            'mod_status'         => 'pending',
            'submitted_by'       => $user->id,
            'owner_name'         => $user->name,
            'owner_phone'        => $user->phone,
            'terms_agreed_at'    => now(),
        ])->save();
        EbookUpload::done($request);
        EbookRevision::tellAdmins($ebook, 'নতুন ই-বুক জমা পড়েছে');

        return redirect()->route('author.ebooks.index')->with('success', "“{$ebook->title}” জমা হয়েছে। " . $this->sampleWord($ebook) . ' অ্যাডমিন দেখে অনুমোদন দিলে স্টোরে আসবে।');
    }

    private function sampleWord(Ebook $e): string
    {
        return match (true) {
            (bool) $e->sample_file_path => 'নমুনা অংশ আলাদা ফাইল থেকে দেখাবে।',
            EbookShop::hasSample($e)    => 'বইয়ের শুরুর অংশ (সর্বোচ্চ ' . Bn::num(EbookShop::sampleLimit($e)) . ' পৃষ্ঠা) নমুনা হিসেবে দেখাবে।',
            default                     => 'নমুনা অংশ দেওয়া হয়নি, পাঠক কেনার আগে কিছু পড়তে পারবেন না।',
        };
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $ebook = $this->mine($id);
        $v = $this->checked($request, $ebook);
        $draft = $ebook->draft();

        $data = [
            'category_id'        => $v['category_id'],
            'publisher_id'       => $v['publisher_id'] ?? null,
            'title'              => $v['title'],
            'subtitle'           => $v['subtitle'] ?? null,
            'isbn'               => $v['isbn'] ?? null,
            'description'        => $v['description'],
            'price'              => $v['price'],
            'pages'              => (int) ($v['pages'] ?? 0) ?: (int) $draft->pages,
            'preview_page_limit' => (int) ($v['preview_page_limit'] ?? 0) ?: EbookShop::sampleLimit($draft),
        ];
        foreach (['cover_image', 'file_path', 'epub_file_path', 'sample_file_path'] as $f) {
            $data[$f] = $draft->{$f};                                 // a file sent earlier and still waiting stays part of the change
        }
        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $this->processCoverImage($request->file('cover_image'), $v['title'], (string) $ebook->author_name);
        }
        foreach (['file_path' => 'files', 'epub_file_path' => 'epubs', 'sample_file_path' => 'samples'] as $f => $folder) {
            if ($request->hasFile($f)) {
                $data[$f] = $this->keep($request->file($f), $folder);
            } elseif ($f !== 'file_path' && $request->boolean('remove_' . $f)) {
                $data[$f] = null;
            }
        }
        $waits = EbookRevision::submit($ebook, $data);
        EbookUpload::done($request);

        return redirect()->route('author.ebooks.index')->with('success', $waits
            ? "“{$ebook->title}” বইয়ের বদল জমা হয়েছে। অনুমোদন পর্যন্ত পাঠক আগের সংস্করণই দেখবেন।"
            : "“{$ebook->title}” আবার জমা হয়েছে। অ্যাডমিন দেখে অনুমোদন দেবেন।");
    }

    /** Only a book that never reached a reader; buyers keep what they bought. */
    public function destroy(int $id): RedirectResponse
    {
        $ebook = $this->mine($id);
        if (!EbookRevision::deletable($ebook)) {
            return back()->with('error', "“{$ebook->title}” প্রকাশ হয়েছে বা পাঠকের কাছে আছে, তাই মোছা যায় না। বিক্রি বন্ধ করতে চাইলে আমাদের জানান।");
        }
        $ebook->delete();

        return redirect()->route('author.ebooks.index')->with('success', "“{$ebook->title}” মুছে ফেলা হয়েছে।");
    }

    /** The author's cover, cropped to 2:3 by the optimiser, or one made from the title. */
    private function processCoverImage(?UploadedFile $file, string $title, string $authorName): string
    {
        return $file && $file->isValid()
            ? \App\Services\ImageOptimizerService::convertAndStore($file, 'ebooks/covers', 'public', 85, 800, 1200)
            : \App\Services\ImageOptimizerService::generateBookCoverAndStore($title, $authorName, null, 'royal_blue', 'ebooks/covers', 'public');
    }
}
