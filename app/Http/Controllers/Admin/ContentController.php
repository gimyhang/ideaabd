<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Concerns\Moderatable;
use App\Models\User;
use App\Support\ContentTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * One controller for every admin-managed content type.
 *
 * Two things the platform needs that a plain resource controller does not give
 * us, and which drive most of the code here:
 *
 *  1. Moderation — an admin approves, rejects or deletes anything a seller,
 *     publisher or author submitted.
 *  2. Posting on behalf of someone else — contributors who cannot register
 *     online still get their books, author pages and articles published, with
 *     the credit recorded against their name.
 *
 * The shape of each type (fields, validation, upload folders) lives in
 * {@see ContentTypes}; nothing type-specific is hard-coded below.
 */
class ContentController extends Controller
{
    use \App\Http\Controllers\Concerns\HasControllerUtilities;
    /** Where an uploaded file lands, relative to storage/app/public. */
    private const UPLOAD_DISK = 'public';

    /**
     * Everything waiting for a decision, across all six content types.
     *
     * Types whose table or moderation columns are missing are skipped rather
     * than fataling, so the page works on a partially migrated deployment.
     */
    public function queue(Request $request): View
    {
        $status  = $request->string('status')->toString() ?: 'pending';
        $status  = in_array($status, ['pending', 'approved', 'rejected', 'all'], true) ? $status : 'pending';
        $pending = [];
        $items   = [];

        foreach (ContentTypes::all() as $key => $spec) {
            if (! Schema::hasTable($spec['table']) || ! Schema::hasColumn($spec['table'], 'mod_status')) {
                continue;
            }

            $rows = DB::table($spec['table'])
                ->when($status !== 'all', fn ($q) => $q->where('mod_status', $status))
                ->when(
                    Schema::hasColumn($spec['table'], 'deleted_at'),
                    fn ($q) => $q->whereNull('deleted_at')
                )
                ->orderByDesc('created_at')
                ->limit(50)
                ->get();

            $pending[$key] = DB::table($spec['table'])->where('mod_status', 'pending')->count();

            foreach ($rows as $row) {
                $items[] = [
                    'type'    => $key,
                    'label'   => $spec['label'],
                    'icon'    => $spec['icon'],
                    'id'      => $row->id,
                    'title'   => $row->{$spec['display']} ?? '—',
                    'status'  => $row->mod_status ?? 'approved',
                    'credit'  => $row->owner_name ?: null,
                    'reason'  => $row->rejection_reason ?? null,
                    'created' => $row->created_at ?? null,
                ];
            }
        }

        usort($items, fn ($a, $b) => strcmp((string) $b['created'], (string) $a['created']));

        return view('admin.content.queue', [
            'items'   => $items,
            'pending' => $pending,
            'status'  => $status,
        ]);
    }

    public function create(string $type): View
    {
        $spec = ContentTypes::get($type);

        $this->guardTableExists($spec);

        return view('admin.content.form', [
            'spec'      => $spec,
            'record'    => null,
            'lookups'   => $this->lookups($spec, null),
            'creditees' => $this->creditees(),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $spec = ContentTypes::get($type);

        $this->guardTableExists($spec);

        $data = $this->validated($request, $spec, null);

        /** @var Model $record */
        $record = new $spec['model']();
        if ($type === 'books') {
            $authorNames = array_values(array_filter(array_map('trim', (array) $request->input('author_names', []))));
            $authorName = implode(', ', $authorNames) ?: trim((string) $request->input('author_name'));
            $authorIds = array_values(array_filter((array) $request->input('author_ids', []), 'is_numeric'));

            $duplicateCandidate = new \Modules\Book\Models\Book();
            $duplicateCandidate->forceFill([
                'title' => $data['title'] ?? $request->input('title'),
                'isbn' => $request->input('isbn'),
                'author_name' => $authorName,
                'author_link_id' => $authorIds[0] ?? $request->input('author_link_id'),
                'edition' => $data['edition'] ?? $request->input('edition'),
            ]);
            $duplicateCandidate->assertCatalogEntryIsUnique();
        }

        if (in_array($type, ['publishers', 'categories'], true) && ($same = \App\Support\SameNames::find($type === 'publishers' ? 'publisher' : 'category', (string) $request->input('name')))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => "‘{$same->name}’ নামে আগেই একটি আছে (নম্বর {$same->id})। সেটিই ব্যবহার করুন।"]);
        }

        $attributes = $this->attributesFrom($request, $spec, $data, $record);

        // An address typed in the Slug field wins; otherwise it is made from the title (books then get
        // their number added after saving, see below).
        $attributes['slug'] = $this->uniqueSlug(
            $spec,
            $request->filled('slug') ? (string) $request->input('slug') : (string) ($data[$spec['slugFrom']] ?? $spec['label']),
            null
        );

        $credit = $this->creditAttributes($request, $spec, isNew: true, record: null);
        foreach ($credit as $k => $v) {
            $attributes[$k] = $v;
        }

        if ($type === 'authors') {
            $authorName = $attributes['name_bn'] ?? ($attributes['name_en'] ?? ($attributes['name'] ?? ''));
            $attributes['name'] = $authorName;
            $record = \Modules\Author\Models\Author::findOrCreateUnified(array_merge($attributes, [
                'name'        => $authorName,
                'name_bn'     => $attributes['name_bn'] ?? $authorName,
                'name_en'     => $attributes['name_en'] ?? null,
                'phone'       => $attributes['phone'] ?? null,
                'email'       => $attributes['email'] ?? null,
                'bio'         => $attributes['bio'] ?? null,
                'avatar'      => $attributes['avatar'] ?? null,
                'website'     => $attributes['website'] ?? null,
                'is_active'   => !empty($attributes['is_active']),
                'is_verified' => !empty($attributes['is_verified']),
            ]));

            return redirect()
                ->route($spec['listRoute'])
                ->with('success', "Author “{$record->name}” সফলভাবে সংরক্ষিত ও ডিরেক্টরিতে সমন্বিত হয়েছে।");
        }

        if ($type === 'blog') {
            if (empty($attributes['author_id']) || !is_numeric($attributes['author_id'])) {
                $attributes['author_id'] = (int) ($credit['author_id'] ?? (auth()->id() ?: 1));
            } else {
                $attributes['author_id'] = (int) $attributes['author_id'];
            }
            if (($attributes['status'] ?? null) === 'published' && empty($attributes['published_at'])) {
                $attributes['published_at'] = now();
            }

            // Handle Blog Cover / Photocard Auto-Optimization
            if ($request->filled('generated_cover_data') && str_starts_with((string)$request->input('generated_cover_data'), 'data:image')) {
                $savedData = \App\Services\ImageOptimizerService::convertBase64AndStore($request->input('generated_cover_data'), 'blog', 'public', 82, 1400, 900);
                if ($savedData) {
                    $attributes['featured_image'] = $savedData;
                }
            }

            if (empty($attributes['featured_image'])) {
                $authorName = $request->input('owner_name') ?: (auth()->user()?->name ?: 'আইডিয়া প্রকাশন');
                $attributes['featured_image'] = \App\Services\ImageOptimizerService::generatePhotocardAndStore(
                    $attributes['title'] ?? 'সাহিত্যপত্র',
                    $authorName,
                    'blog',
                    'public'
                );
            }
        }

        if (in_array($type, ['books', 'ebooks'], true) && empty($attributes['cover_image'])) {
            if ($request->filled('generated_cover_data') && str_starts_with((string)$request->input('generated_cover_data'), 'data:image')) {
                $savedData = $this->saveImageOrBase64(null, $request->input('generated_cover_data'), 'books/covers');
                if ($savedData) {
                    $attributes['cover_image'] = $savedData;
                }
            }

            if (empty($attributes['cover_image'])) {
                $authorName = null;
                if ($request->has('author_names')) {
                    $rawNames = array_filter(array_map('trim', (array) $request->input('author_names')));
                    $authorName = implode(', ', $rawNames);
                }
                if (empty($authorName)) {
                    $authorName = (string) $request->input('author_name', '');
                }
                if (empty($authorName) && !empty($request->input('author_ids'))) {
                    $firstAuthorId = (int) current(array_filter((array) $request->input('author_ids')));
                    if ($firstAuthorId) {
                        $authorName = DB::table('authors')->where('id', $firstAuthorId)->value('name');
                    }
                }
                $catName = null;
                if (!empty($attributes['category_id'])) {
                    $catName = DB::table('categories')->where('id', $attributes['category_id'])->value('name');
                }
                $customCoverOpts = [
                    'bg_color'     => $request->input('auto_cover_bg'),
                    'title_color'  => $request->input('auto_cover_title_color'),
                    'author_color' => $request->input('auto_cover_author_color'),
                    'font_family'  => $request->input('auto_cover_font'),
                    'title_size'   => $request->input('auto_cover_title_size'),
                    'author_size'  => $request->input('auto_cover_author_size'),
                ];
                $attributes['cover_image'] = \App\Support\BookCoverGenerator::generate(
                    title: (string) ($attributes['title'] ?? 'বই'),
                    authorName: $authorName ?: 'আইডিয়া প্রকাশন',
                    subtitle: isset($attributes['subtitle']) ? (string) $attributes['subtitle'] : null,
                    categoryName: $catName ?: 'আইডিয়া প্রকাশন',
                    themeKey: $request->input('auto_cover_theme'),
                    customOptions: array_filter($customCoverOpts)
                );
            }
        }

        try {
            $record->forceFill($attributes)->save();
            if ($type === 'books' && !$request->filled('slug')) {
                // "450-book-name": the number is the book's own, assigned here once it exists.
                $numbered = $record->numberedSlug();
                if ($numbered !== $record->slug && !$this->slugTaken($spec, $numbered, $record)) {
                    $record->forceFill(['slug' => $numbered])->saveQuietly();
                }
            }
            if ($type === 'books') {
                $resolved = $this->resolveBookAuthors($request);
                $authorIds = $resolved['ids'];
                if (!empty($record->author_link_id) && !in_array($record->author_link_id, $authorIds)) {
                    $authorIds[] = (int) $record->author_link_id;
                }
                if (!empty($authorIds)) {
                    $record->authors()->sync(array_values(array_unique($authorIds)));
                }
            }
            if ($type === 'webzines') {
                $this->syncWebzineArticles($record, $request);
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Handle unique constraint on blog_posts.title for SQLite or MySQL
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed: blog_posts.title') || str_contains($e->getMessage(), 'blog_posts_title_unique') || str_contains($e->getMessage(), 'Duplicate entry')) {
                try {
                    $attributes['title'] = $attributes['title'] . ' (' . Str::random(4) . ')';
                    $record->forceFill($attributes)->save();
                } catch (\Throwable $e2) {
                    \Illuminate\Support\Facades\Log::error("ContentController store retry error ({$type}): " . $e2->getMessage());
                    return back()->withInput()->withErrors([
                        'error' => "সংরক্ষণ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e2),
                    ]);
                }
            } else {
                \Illuminate\Support\Facades\Log::error("ContentController store error ({$type}): " . $e->getMessage());
                return back()->withInput()->withErrors([
                    'error' => "সংরক্ষণ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e),
                ]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("ContentController store error ({$type}): " . $e->getMessage());
            return back()->withInput()->withErrors([
                'error' => "সংরক্ষণ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e),
            ]);
        }

        \App\Support\EbookUpload::done($request);
        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return redirect()
            ->route($spec['listRoute'])
            ->with('success', "{$spec['label']} যোগ করা হয়েছে — “{$record->{$spec['display']}}”।");
    }

    public function show(string $type, int $id): RedirectResponse
    {
        return redirect()->route('admin.content.edit', ['type' => $type, 'id' => $id]);
    }

    public function edit(string $type, int $id): View|RedirectResponse
    {
        $spec = ContentTypes::get($type);
        try {
            $record = $this->findRecord($spec, $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()
                ->route($spec['listRoute'])
                ->with('error', "অনুরোধকৃত {$spec['label']}টি (ID: #{$id}) পাওয়া যায়নি বা ডাটাবেজ থেকে অপসারিত হয়েছে।");
        }

        return view('admin.content.form', [
            'spec'      => $spec,
            'record'    => $record,
            'lookups'   => $this->lookups($spec, $record),
            'creditees' => $this->creditees(),
        ]);
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $spec = ContentTypes::get($type);
        try {
            $record = $this->findRecord($spec, $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()
                ->route($spec['listRoute'])
                ->with('error', "অনুরোধকৃত {$spec['label']}টি (ID: #{$id}) পাওয়া যায়নি।");
        }

        $data       = $this->validated($request, $spec, $record);
        $attributes = $this->attributesFrom($request, $spec, $data, $record);

        // Re-slug only when the admin cleared the field or renamed the entry and
        // the old slug was derived from the old name.
        if ($request->filled('slug')) {
            $attributes['slug'] = $this->uniqueSlug($spec, (string) $request->input('slug'), $record);
        }

        $credit = $this->creditAttributes($request, $spec, isNew: false, record: $record);
        foreach ($credit as $k => $v) {
            $attributes[$k] = $v;
        }

        if ($type === 'authors') {
            if (empty($attributes['name']) && !empty($attributes['name_bn'])) {
                $attributes['name'] = $attributes['name_bn'];
            } elseif (empty($attributes['name']) && !empty($attributes['name_en'])) {
                $attributes['name'] = $attributes['name_en'];
            }
        }

        if ($type === 'blog') {
            if (empty($attributes['author_id']) || !is_numeric($attributes['author_id'])) {
                $attributes['author_id'] = (int) ($record->author_id ?: (auth()->id() ?: 1));
            } else {
                $attributes['author_id'] = (int) $attributes['author_id'];
            }
            if ($request->has('save_and_approve') || $request->input('action_type') === 'approve' || ($attributes['status'] ?? null) === 'published') {
                $attributes['status'] = 'published';
                $attributes['mod_status'] = 'approved';
                $attributes['rejection_reason'] = null;
                $attributes['reviewed_by'] = auth()->id();
                $attributes['reviewed_at'] = now();
                if (empty($record->published_at)) {
                    $attributes['published_at'] = now();
                }
            }

            if ($request->filled('generated_cover_data') && str_starts_with((string)$request->input('generated_cover_data'), 'data:image')) {
                $savedData = \App\Services\ImageOptimizerService::convertBase64AndStore($request->input('generated_cover_data'), 'blog', 'public', 82, 1400, 900);
                if ($savedData) {
                    $attributes['featured_image'] = $savedData;
                }
            }
        }

        if (in_array($type, ['books', 'ebooks'], true) && empty($attributes['cover_image'])) {
            // An auto-generated cover may only replace the current cover when the admin asked for a new one
            // (regenerate_cover=1). Merely opening the form or retyping the title must never overwrite it.
            $mayUseGenerated = empty($record->cover_image) || $request->boolean('regenerate_cover');
            if ($mayUseGenerated && $request->filled('generated_cover_data') && str_starts_with((string)$request->input('generated_cover_data'), 'data:image')) {
                $savedData = $this->saveImageOrBase64(null, $request->input('generated_cover_data'), 'books/covers');
                if ($savedData) {
                    $attributes['cover_image'] = $savedData;
                }
            }

            if (empty($attributes['cover_image']) && empty($record->cover_image)) {
                $authorName = null;
                if ($request->has('author_names')) {
                    $rawNames = array_filter(array_map('trim', (array) $request->input('author_names')));
                    $authorName = implode(', ', $rawNames);
                }
                if (empty($authorName)) {
                    $authorName = (string) $request->input('author_name', '');
                }
                if (empty($authorName) && !empty($request->input('author_ids'))) {
                    $firstAuthorId = (int) current(array_filter((array) $request->input('author_ids')));
                    if ($firstAuthorId) {
                        $authorName = DB::table('authors')->where('id', $firstAuthorId)->value('name');
                    }
                }
                $catName = null;
                if (!empty($attributes['category_id'])) {
                    $catName = DB::table('categories')->where('id', $attributes['category_id'])->value('name');
                }
                $customCoverOpts = [
                    'bg_color'     => $request->input('auto_cover_bg'),
                    'title_color'  => $request->input('auto_cover_title_color'),
                    'author_color' => $request->input('auto_cover_author_color'),
                    'font_family'  => $request->input('auto_cover_font'),
                    'title_size'   => $request->input('auto_cover_title_size'),
                    'author_size'  => $request->input('auto_cover_author_size'),
                ];
                $attributes['cover_image'] = \App\Support\BookCoverGenerator::generate(
                    title: (string) ($attributes['title'] ?? $record->title ?? 'বই'),
                    authorName: $authorName ?: ($record->author_name ?: 'আইডিয়া প্রকাশন'),
                    subtitle: isset($attributes['subtitle']) ? (string) $attributes['subtitle'] : null,
                    categoryName: $catName ?: 'আইডিয়া প্রকাশন',
                    themeKey: $request->input('auto_cover_theme'),
                    customOptions: array_filter($customCoverOpts)
                );
            }
        }

        try {
            $record->forceFill($attributes)->save();
            if ($type === 'books' && !$request->filled('slug')) {
                // "450-book-name": the number is the book's own, assigned here once it exists.
                $numbered = $record->numberedSlug();
                if ($numbered !== $record->slug && !$this->slugTaken($spec, $numbered, $record)) {
                    $record->forceFill(['slug' => $numbered])->saveQuietly();
                }
            }
            if ($type === 'books') {
                $resolved = $this->resolveBookAuthors($request);
                $authorIds = $resolved['ids'];
                if (!empty($record->author_link_id) && !in_array($record->author_link_id, $authorIds)) {
                    $authorIds[] = (int) $record->author_link_id;
                }
                if (!empty($authorIds)) {
                    $record->authors()->sync(array_values(array_unique($authorIds)));
                }
            }
            if ($type === 'webzines') {
                $this->syncWebzineArticles($record, $request);
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Handle unique constraint on blog_posts.title for SQLite or MySQL
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed: blog_posts.title') || str_contains($e->getMessage(), 'blog_posts_title_unique') || str_contains($e->getMessage(), 'Duplicate entry')) {
                try {
                    $attributes['title'] = $attributes['title'] . ' (' . Str::random(4) . ')';
                    $record->forceFill($attributes)->save();
                } catch (\Throwable $e2) {
                    \Illuminate\Support\Facades\Log::error("ContentController update error on retry ({$type} #{$id}): " . $e2->getMessage());
                    return back()->withInput()->withErrors([
                        'error' => "হালনাগাদ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e2),
                    ]);
                }
            } else {
                \Illuminate\Support\Facades\Log::error("ContentController update error ({$type} #{$id}): " . $e->getMessage());
                return back()->withInput()->withErrors([
                    'error' => "হালনাগাদ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e),
                ]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("ContentController update error ({$type} #{$id}): " . $e->getMessage());
            return back()->withInput()->withErrors([
                'error' => "হালনাগাদ করার সময় ত্রুটি ঘটেছে: " . \App\Support\SafeError::text($e),
            ]);
        }

        \App\Support\EbookUpload::done($request);
        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return redirect()
            ->route($spec['listRoute'])
            ->with('success', "{$spec['label']} সফলভাবে হালনাগাদ করা হয়েছে।");
    }

    // ─── Moderation ─────────────────────────────────────────────────────

    public function approve(string $type, int $id): RedirectResponse
    {
        $spec   = ContentTypes::get($type);
        $record = $this->findRecord($spec, $id);

        $this->guardModeratable($record);
        if ($record instanceof \Modules\Ebook\Models\Ebook) {
            $why = \App\Support\EbookRevision::approve($record, auth()->id());

            return redirect()->route($spec['listRoute'])->with($why ? 'error' : 'success', $why ?? "“{$record->title}” অনুমোদন ও প্রকাশ করা হয়েছে।");
        }
        $record->markApproved(auth()->id());

        // Approving is also what puts the entry live on the site.
        $this->setVisibility($record, true);

        // If it's a blog post, ensure status is published and dispatch approval email to author
        if ($type === 'blog' && $record instanceof \Modules\Blog\Models\BlogPost) {
            $record->status = 'published';
            $record->mod_status = 'approved';
            $record->rejection_reason = null;
            if (empty($record->published_at)) {
                $record->published_at = now();
            }
            $record->save();

            if ($record->author_id) {
                $author = \App\Models\User::find($record->author_id);
                if ($author && $author->email && !str_ends_with($author->email, '@buyer.ideaabd.com')) {
                    try {
                        \Illuminate\Support\Facades\Mail::to($author->email)->send(new \App\Mail\BlogPostApprovedMail($record, $author));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Could not send blog approval email from ContentController: " . $e->getMessage());
                    }
                }
            }
        }

        try {
            \Illuminate\Support\Facades\Cache::flush();
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning(__METHOD__ . ' suppressed error', ['error' => $e->getMessage()]); }

        return redirect()->route($spec['listRoute'])
            ->with('success', "{$spec['label']} অনুমোদন ও প্রকাশ করা হয়েছে এবং সংশ্লিষ্ট লেখককে ইমেইল পাঠানো হয়েছে।");
    }

    public function reject(Request $request, string $type, int $id): RedirectResponse
    {
        $spec   = ContentTypes::get($type);
        $record = $this->findRecord($spec, $id);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['reason' => 'কারণ']);

        $this->guardModeratable($record);
        if ($record instanceof \Modules\Ebook\Models\Ebook) {
            \App\Support\EbookRevision::reject($record, $validated['reason'] ?? null, auth()->id());

            return back()->with('success', "“{$record->title}” লেখকের কাছে ফেরত পাঠানো হয়েছে।");
        }
        $record->markRejected($validated['reason'] ?? null, auth()->id());

        $this->setVisibility($record, false);

        return back()->with('success', "{$spec['label']} বাতিল করা হয়েছে।");
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $spec   = ContentTypes::get($type);
        $record = $this->findRecord($spec, $id);

        $label = $record->{$spec['display']};
        $record->delete();

        return redirect()
            ->route($spec['listRoute'])
            ->with('success', "“{$label}” মুছে ফেলা হয়েছে।");
    }

    public function restore(string $type, int $id): RedirectResponse
    {
        $spec = ContentTypes::get($type);

        abort_unless($this->softDeletes($spec['model']), 404);

        $record = $spec['model']::onlyTrashed()->findOrFail($id);
        $record->restore();

        return back()->with('success', "{$spec['label']} ফিরিয়ে আনা হয়েছে।");
    }

    // ─── internals ──────────────────────────────────────────────────────

    /**
     * Build the validation rules from the field spec.
     *
     * FK existence rules are appended only when the lookup table has actually
     * been migrated — otherwise `exists:` would throw on a half-migrated
     * deployment instead of showing a validation error.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $spec, ?Model $record): array
    {
        if ($spec['table'] === 'ebooks') {
            \App\Support\EbookShop::ensureSchema();
            \App\Support\EbookUpload::restore($request);          // files that were sent in pieces
        }
        $rules      = [];
        $attributes = [];

        foreach ($spec['fields'] as $name => $field) {
            // author_role_group is a virtual composite field — its real
            // columns (author_role, author_name, author_link_id) are validated separately.
            if ($field['type'] === 'author_role_group') {
                $rules['author_role']       = ['nullable', 'string', 'in:author,translator,editor'];
                $rules['author_name']       = ['nullable', 'string', 'max:255'];
                $rules['author_input_mode'] = ['nullable', 'string', 'in:directory,custom'];
                $rules['author_link_id']    = ['nullable', 'integer'];
                if (Schema::hasTable('authors')) {
                    $rules['author_link_id'][] = Rule::exists('authors', 'id');
                }
                $attributes['author_role']    = 'ভূমিকা';
                $attributes['author_name']    = 'লেখকের নাম';
                $attributes['author_link_id'] = 'লেখক (ডিরেক্টরি)';
                continue;
            }

            $fieldRules = is_array($field['rules']) ? $field['rules'] : explode('|', $field['rules']);

            if (! empty($field['lookup']) && Schema::hasTable($field['lookup'])) {
                $fieldRules[] = Rule::exists($field['lookup'], 'id');
            }

            if (! empty($field['unique'])) {
                $unique = Rule::unique($spec['table'], $name);
                if ($this->softDeletes($spec['model'])) {
                    $unique->withoutTrashed();
                }
                $fieldRules[] = $record ? $unique->ignore($record->getKey()) : $unique;
            }

            $rules[$name]      = $fieldRules;
            $attributes[$name] = $field['label'];
        }

        // Genre comes from the genres table (the same list the publisher portal uses). The record's current
        // value stays valid even if that genre was switched off later.
        if (($spec['key'] ?? null) === 'books') {
            $rules['genre_category']      = \Modules\Book\Models\Genre::rules($record->genre_category ?? null);
            $attributes['genre_category'] = 'Genre';
        }
        $rules['slug']         = ['nullable', 'string', 'max:255', 'regex:/^[\pL\pN\-_]+$/u'];
        $rules['owner_name']   = ['nullable', 'string', 'max:255'];
        $rules['owner_phone']  = ['nullable', 'string', 'max:30'];
        $rules['submitted_by'] = ['nullable', 'integer', Rule::exists('users', 'id')];
        $rules['mod_status']   = ['nullable', Rule::in([
            'pending', 'approved', 'rejected',
        ])];

        if (($spec['key'] ?? null) === 'books') {
            $rules['category_id'] = ['required', 'integer', 'exists:categories,id'];

            // SKU and Idea serial are printed on barcodes and labels: two books must never share one.
            // Keeping the code a book already has is always allowed: an old clash (made before codes were
            // checked) is repaired by "Sync" and must not block every later save of the book.
            foreach (['sku' => 'SKU', 'idea_serial_no' => 'Serial'] as $col => $label) {
                $rules[$col] = ['nullable', 'string', 'max:50', function (string $attribute, $value, \Closure $fail) use ($record, $col, $label) {
                    $value = trim((string) $value);
                    if ($value === '' || ($record && $value === trim((string) $record->{$col}))) {
                        return;
                    }
                    $owner = \App\Services\BarcodeService::codeOwner($col, $value, $record?->getKey());
                    if ($owner) {
                        $fail("{$label} “{$value}” আগে থেকেই বই #{$owner->id} “{$owner->title}”-এ আছে। Auto চাপুন বা অন্য কোড দিন।");
                    }
                }];
                $attributes[$col] = $label;
            }
            $rules['price'] = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            $rules['hardcover_price'] = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            $rules['cost_price'] = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            $rules['discount_price'] = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            
            // Allow multiple contributors arrays
            $rules['author_names'] = ['nullable', 'array'];
            $rules['look_inside_images'] = ['nullable', 'array'];
            $rules['look_inside_images.*'] = ['file', 'mimes:jpg,jpeg,png,bmp,webp', 'max:10240'];
            $rules['author_names.*'] = ['nullable', 'string', 'max:255'];
            $rules['author_names_en'] = ['nullable', 'array'];
            $rules['author_names_en.*'] = ['nullable', 'string', 'max:255'];
            $rules['author_ids'] = ['nullable', 'array'];
            $rules['translator_names'] = ['nullable', 'array'];
            $rules['translator_names.*'] = ['nullable', 'string', 'max:255'];
            $rules['editor_names'] = ['nullable', 'array'];
            $rules['editor_names.*'] = ['nullable', 'string', 'max:255'];
            $rules['rewriter_names'] = ['nullable', 'array'];
            $rules['rewriter_names.*'] = ['nullable', 'string', 'max:255'];
            $rules['rewriter_name'] = ['nullable', 'string', 'max:255'];
            $rules['cover_artists'] = ['nullable', 'array'];
            $rules['cover_artists.*'] = ['nullable', 'string', 'max:255'];
            $rules['cover_artist'] = ['nullable', 'string', 'max:255'];
            $rules['subtitle'] = ['nullable', 'string', 'max:500'];
            $rules['weight'] = ['nullable', 'integer', 'min:0', 'max:50000'];
            $rules['sold_percent'] = ['nullable', 'numeric', 'min:0', 'max:100'];
            $rules['hardcover_sold_percent'] = ['nullable', 'numeric', 'min:0', 'max:100'];
            $rules['hardcover_discount_price'] = ['nullable', 'numeric', 'min:0', 'max:9999999'];
            $rules['description'] = ['nullable', 'string', 'max:250000'];

            // Require at least one price (List Price / MRP)
            if (!$request->filled('price') && !$request->filled('hardcover_price')) {
                $rules['price'] = ['required', 'numeric', 'min:0', 'max:9999999'];
            }
            
            $attributes['category_id'] = 'মূল ক্যাটাগরি';
            $attributes['hardcover_price'] = 'হার্ডকভার নিয়মিত মূল্য';
            $attributes['price'] = 'নিয়মিত মূল্য (List Price)';
            $attributes['author_names'] = 'লেখকের নাম';
            $attributes['translator_names'] = 'অনুবাদকের নাম';
            $attributes['editor_names'] = 'সম্পাদকের নাম';
            $attributes['rewriter_names'] = 'পুনর্লেখকের নাম';
            $attributes['cover_artists'] = 'প্রচ্ছদশিল্পীর নাম';
            $attributes['subtitle'] = 'উপশিরোনাম';
        }

        $attributes += [
            'slug'         => 'slug',
            'owner_name'   => 'যার পক্ষে',
            'owner_phone'  => 'ফোন',
            'submitted_by' => 'ব্যবহারকারী',
            'mod_status'   => 'অনুমোদন অবস্থা',
        ];

        $validated = $request->validate($rules, $spec['table'] === 'ebooks' ? \App\Support\EbookUpload::messages() : [], $attributes);

        if ($request->filled('summary')) {
            $summaryClean = trim(strip_tags((string) $request->input('summary')));
            $words = preg_split('/\s+/u', $summaryClean, -1, PREG_SPLIT_NO_EMPTY);
            $limit = (($spec['key'] ?? null) === 'books') ? 1000 : 400;
            if (count($words) > $limit) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'summary' => "বইয়ের সারসংক্ষেপ (Product Summary) সর্বোচ্চ {$limit} শব্দের মধ্যে হতে হবে। বর্তমানে " . count($words) . ' টি শব্দ রয়েছে।',
                ]);
            }
        }

        if ($request->filled('description')) {
            $descClean = trim(strip_tags((string) $request->input('description')));
            $words = preg_split('/\s+/u', $descClean, -1, PREG_SPLIT_NO_EMPTY);
            $descLimit = (($spec['key'] ?? null) === 'books') ? 5000 : 5000;
            if (count($words) > $descLimit) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'description' => "বিস্তারিত ফ্ল্যাপ ও বিবরণ সর্বোচ্চ {$descLimit} শব্দের মধ্যে হতে হবে। বর্তমানে " . count($words) . ' টি শব্দ রয়েছে।',
                ]);
            }
        }

        if ($request->filled('author_bio')) {
            $bioClean = trim(strip_tags((string) $request->input('author_bio')));
            $words = preg_split('/\s+/u', $bioClean, -1, PREG_SPLIT_NO_EMPTY);
            if (count($words) > 300) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'author_bio' => 'লেখক পরিচিতি সর্বোচ্চ ৩০০ শব্দের মধ্যে হতে হবে। বর্তমানে ' . count($words) . ' টি শব্দ রয়েছে।',
                ]);
            }
        }

        return $validated;
    }

    /**
     * Turn validated input into a column => value map.
     *
     * Only keys named in the field spec ever reach the model, so `forceFill`
     * below cannot be used to set a column the admin form does not expose.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFrom(Request $request, array $spec, array $data, Model $record): array
    {
        $attributes = [];

        foreach ($spec['fields'] as $name => $field) {
            $type = $field['type'];

            // Virtual composite field — expand into the real DB columns.
            // In 'directory' mode we link to the authors table; in 'custom' mode
            // we store a free-text name. Either way author_role is always saved.
            if ($type === 'author_role_group') {
                $mode = $request->input('author_input_mode', 'custom');

                if (Schema::hasColumn($spec['table'], 'author_role')) {
                    $attributes['author_role'] = $request->input('author_role') ?: null;
                }

                if ($mode === 'directory') {
                    $linkId = $request->integer('author_link_id') ?: null;
                    if (Schema::hasColumn($spec['table'], 'author_link_id')) {
                        $attributes['author_link_id'] = $linkId;
                    }
                    // Resolve the name from the authors table so both columns stay in sync
                    if (Schema::hasColumn($spec['table'], 'author_name') && $linkId) {
                        $attributes['author_name'] = DB::table('authors')->where('id', $linkId)->value('name') ?: null;
                    } elseif (Schema::hasColumn($spec['table'], 'author_name')) {
                        $attributes['author_name'] = null;
                    }
                } else {
                    // Custom mode or text input: Unified Author lookup / creation
                    $authorName = trim((string) $request->input('author_name'));
                    if ($authorName !== '') {
                        $author = \Modules\Author\Models\Author::findOrCreateUnified([
                            'name'      => $authorName,
                            'is_active' => true,
                        ]);
                        
                        if (Schema::hasColumn($spec['table'], 'author_link_id')) {
                            $attributes['author_link_id'] = $author->id;
                        }
                        if (Schema::hasColumn($spec['table'], 'author_name')) {
                            $attributes['author_name'] = $author->name;
                        }
                    } else {
                        if (Schema::hasColumn($spec['table'], 'author_link_id')) {
                            $attributes['author_link_id'] = null;
                        }
                        if (Schema::hasColumn($spec['table'], 'author_name')) {
                            $attributes['author_name'] = null;
                        }
                    }
                }
                continue;
            }

            if ($type === 'file') {
                $stored = $this->handleUpload($request, $name, $field, $record);

                if ($stored !== false) {
                    $attributes[$name] = $stored;
                }

                continue;
            }

            if ($type === 'checkbox') {
                if ($spec['key'] === 'books' && $name === 'is_active') {
                    if ($request->has('is_active')) {
                        $attributes['is_active'] = $request->boolean('is_active');
                    } else {
                        $modStatus = $request->input('mod_status', 'approved');
                        $attributes['is_active'] = ($modStatus === 'approved');
                    }
                } else {
                    $attributes[$name] = $request->boolean($name);
                }

                continue;
            }

            // Editing: a field the form did not send is left as it is. Writing it anyway reset values the
            // form has no input for (e.g. preview_pages → 0) every time a book was opened and saved.
            if ($record->exists && !$request->exists($name)) {
                continue;
            }

            $value = $data[$name] ?? null;

            if ($name === 'category_id' && $request->filled('sub_category_name')) {
                $mainCategoryId = $data['category_id'] ?? null;
                $subCatName = trim((string) $request->input('sub_category_name'));

                if ($subCatName !== '') {
                    $selected = $mainCategoryId ? DB::table('categories')->where('id', $mainCategoryId)->first() : null;
                    // The selected category may already be this sub-category (the form re-selects it on edit),
                    // or a sibling of it. Re-use those instead of nesting a new copy under it on every save.
                    $existingSubCat = ($selected && $selected->name === $subCatName) ? $selected : null;
                    $existingSubCat ??= DB::table('categories')
                        ->where('name', $subCatName)
                        ->when($mainCategoryId, fn($q) => $q->whereIn('parent_id', array_filter([$mainCategoryId, $selected->parent_id ?? null])))
                        ->first();
                    // A new sub-category goes under the top-level category, never under another sub-category.
                    if ($selected && $selected->parent_id) {
                        $mainCategoryId = $selected->parent_id;
                    }

                    if ($existingSubCat) {
                        $attributes['category_id'] = $existingSubCat->id;
                    } else {
                        $baseSlug = Str::slug($this->bengaliToEnglish($subCatName)) ?: 'cat-' . Str::random(6);
                        $subCatSlug = $baseSlug;
                        $counter = 1;
                        while (DB::table('categories')->where('slug', $subCatSlug)->exists()) {
                            $subCatSlug = $baseSlug . '-' . $counter++;
                        }

                        $attributes['category_id'] = DB::table('categories')->insertGetId([
                            'parent_id'  => $mainCategoryId ?: null,
                            'name'       => $subCatName,
                            'slug'       => $subCatSlug,
                            'is_active'  => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    continue;
                }
            }

            if ($name === 'category_id' && $spec['key'] === 'blog' && $request->filled('new_blog_category_name')) {
                $blogCatName = trim((string) $request->input('new_blog_category_name'));
                if ($blogCatName !== '') {
                    $existingCat = DB::table('blog_categories')
                        ->where('name', $blogCatName)
                        ->first();
                    if ($existingCat) {
                        $attributes['category_id'] = $existingCat->id;
                    } else {
                        $baseSlug = Str::slug($this->bengaliToEnglish($blogCatName)) ?: 'blog-cat-' . Str::random(6);
                        $catSlug = $baseSlug;
                        $counter = 1;
                        while (DB::table('blog_categories')->where('slug', $catSlug)->exists()) {
                            $catSlug = $baseSlug . '-' . $counter++;
                        }

                        $attributes['category_id'] = DB::table('blog_categories')->insertGetId([
                            'name'        => $blogCatName,
                            'slug'        => $catSlug,
                            'icon'        => 'feather-pointed',
                            'is_active'   => true,
                            'created_at'  => now(),
                            'updated_at'  => now(),
                        ]);
                    }
                    continue;
                }
            }

            if ($name === 'publisher_id' && $request->filled('new_publisher_name')) {
                $pubName = trim((string) $request->input('new_publisher_name'));
                if ($pubName !== '') {
                    $existingPub = \App\Support\SameNames::find('publisher', $pubName);
                        
                    if ($existingPub) {
                        $attributes['publisher_id'] = $existingPub->id;
                    } else {
                        $baseSlug = Str::slug($this->bengaliToEnglish($pubName)) ?: 'pub-' . Str::random(6);
                        $pubSlug = $baseSlug;
                        $counter = 1;
                        while (DB::table('publishers')->where('slug', $pubSlug)->exists()) {
                            $pubSlug = $baseSlug . '-' . $counter++;
                        }

                        $attributes['publisher_id'] = DB::table('publishers')->insertGetId([
                            'name'       => $pubName,
                            'slug'       => $pubSlug,
                            'is_active'  => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    continue;
                }
            }

            if ($type === 'editor' || $type === 'textarea') {
                $value = $value === null ? null : strip_tags((string) $value, '<p><br><b><strong><i><em><u><s><ul><ol><li><a><h2><h3><h4><h5><h6><blockquote><pre><code><div><span><hr><img>');
            }

            if ($spec['key'] === 'blog' && $name === 'excerpt' && empty($value) && !empty($request->input('content'))) {
                $value = Str::limit(strip_tags((string) $request->input('content')), 200);
            }

            if (($value === '' || $value === null) && isset($field['default'])) {
                $value = $field['default'];
            }

            $attributes[$name] = $value === '' ? null : $value;
        }

        if ($spec['table'] === 'ebooks') {
            if ($request->filled('editor_name')) {
                $attributes['editor_name'] = trim((string) $request->input('editor_name'));
            }
            if ($request->filled('rewriter_name')) {
                $attributes['rewriter_name'] = trim((string) $request->input('rewriter_name'));
            }
            if ($request->filled('translator_name')) {
                $attributes['translator_name'] = trim((string) $request->input('translator_name'));
            }
            if ($request->filled('author_id')) {
                $authId = (int) $request->input('author_id');
                $attributes['author_id'] = $authId;
                $attributes['author_link_id'] = $authId;
                if (empty($attributes['author_name'])) {
                    $attributes['author_name'] = DB::table('authors')->where('id', $authId)->value('name') ?: null;
                }
            } elseif ($request->filled('author_link_id')) {
                $authId = (int) $request->input('author_link_id');
                $attributes['author_id'] = $authId;
                $attributes['author_link_id'] = $authId;
                if (empty($attributes['author_name'])) {
                    $attributes['author_name'] = DB::table('authors')->where('id', $authId)->value('name') ?: null;
                }
            } elseif ($request->filled('author_name')) {
                $authorName = trim((string) $request->input('author_name'));
                if ($authorName !== '') {
                    $auth = \Modules\Author\Models\Author::findOrCreateUnified(['name' => $authorName, 'is_active' => true]);
                    $attributes['author_id'] = $auth->id;
                    $attributes['author_link_id'] = $auth->id;
                    $attributes['author_name'] = $auth->name;
                }
            }

            if ($request->hasFile('file_path')) {
                $uploaded = $request->file('file_path');
                // type, size and format are read from the files themselves when the book is saved (Ebook::describeFiles)
                if (empty($attributes['pages'])) {
                    $attributes['pages'] = (int) (\App\Support\EbookUpload::inspect($uploaded->getRealPath())['meta']['pages'] ?? 0);
                }
            }

            if ($request->has('is_royalty_free')) {
                $attributes['is_royalty_free'] = $request->boolean('is_royalty_free');
                if ($attributes['is_royalty_free']) {
                    $attributes['royalty_percentage'] = 0.00;
                }
            }
            if ($request->filled('royalty_percentage')) {
                $attributes['royalty_percentage'] = (float) $request->input('royalty_percentage');
                if ($attributes['royalty_percentage'] <= 0) {
                    $attributes['is_royalty_free'] = true;
                }
            }
        }

        if ($spec['key'] === 'books') {
            if ($request->filled('title_en')) {
                $attributes['title_en'] = $request->input('title_en');
            }
            if ($request->has('subtitle')) {
                $attributes['subtitle'] = trim((string)$request->input('subtitle')) ?: null;
            }
            if ($request->filled('weight')) {
                $attributes['weight'] = (int)$request->input('weight');
            }
            if ($request->has('description')) {
                $attributes['description'] = trim((string)$request->input('description')) ?: null;
            }
            if (empty($attributes['description']) && !empty($attributes['summary'])) {
                $attributes['description'] = $attributes['summary'];
            }

            // Prices follow the binding. Copying one binding's price into the other made every saved book
            // look like it came in both paperback and hardcover.
            if ($request->has('price') || $request->has('hardcover_price') || $request->has('cover_type')) {
                $cover = (string) ($attributes['cover_type'] ?? $record->cover_type ?? 'paperback');
                $num = fn ($v) => ($v === null || $v === '') ? null : round((float) $v, 2);
                $p = $num($request->input('price'));
                $hp = $num($request->input('hardcover_price'));
                // The offer price the form shows is what gets saved; the % only fills it when it is missing.
                $offer = function (?float $base, $explicit, $pct) use ($num) {
                    $explicit = $num($explicit);
                    if ($explicit !== null) {
                        return ($base !== null && $explicit < $base) ? $explicit : null;
                    }
                    $pct = (float) $pct;

                    return ($base !== null && $pct > 0 && $pct <= 100) ? round($base * (1 - $pct / 100), 2) : null;
                };
                $d = $offer($p, $request->input('discount_price'), $request->input('sold_percent'));
                $hd = $offer($hp, $request->input('hardcover_discount_price'), $request->input('hardcover_sold_percent'));

                // Which columns keep which price: the one rule shared with Quick Add / Quick Edit.
                $priced = \App\Support\BookPricing::forBinding($cover, $p, $d, $hp, $hd);
                \App\Support\BookPricing::assertNoPercentAsPrice($priced);   // a commission % typed in the price box
                $attributes = array_merge($attributes, $priced);

                // Each binding block has its own cost box; save the one that belongs to the chosen binding.
                if ($request->has('hardcover_cost_price') || $request->has('cost_price')) {
                    $pbCost = $num($request->input('cost_price'));
                    $hcCost = $num($request->input('hardcover_cost_price'));
                    $attributes['cost_price'] = $cover === 'hardcover' ? ($hcCost ?? $pbCost) : ($pbCost ?? $hcCost);
                }
            }

            // Handle Multiple Authors & Unified Author Directory Sync
            $resolvedAuthors = $this->resolveBookAuthors($request);
            $allAuthorIds = $resolvedAuthors['ids'];
            $allAuthorNames = $resolvedAuthors['names'];

            if (!empty($allAuthorNames) && $record->exists && $record->author_name) {
                // The form shows directory authors by their Bangla name. When the book already names the same
                // author in the other spelling (English / Bangla), keep the book's spelling instead of switching it.
                $stored = array_map('trim', explode(',', (string) $record->author_name));
                foreach ($allAuthorIds as $i => $aid) {
                    $a = DB::table('authors')->where('id', $aid)->first(['name', 'name_bn', 'name_en']);
                    if (!$a || !isset($allAuthorNames[$i])) {
                        continue;
                    }
                    $variants = array_values(array_filter([$a->name, $a->name_bn, $a->name_en]));
                    if (in_array($allAuthorNames[$i], $variants, true)) {
                        foreach ($stored as $s) {
                            if (in_array($s, $variants, true)) {
                                $allAuthorNames[$i] = $s;
                                break;
                            }
                        }
                    }
                }
            }

            if (!empty($allAuthorNames)) {
                $attributes['author_name'] = implode(', ', $allAuthorNames);
                $attributes['author_link_id'] = $allAuthorIds[0] ?? null;
            } else {
                $attributes['author_name'] = null;
                $attributes['author_link_id'] = null;
            }

            // Handle Multiple Translators
            if ($request->has('translator_names')) {
                $translators = array_values(array_unique(array_filter(array_map('trim', (array) $request->input('translator_names')))));
                $attributes['translator_name'] = !empty($translators) ? implode(', ', $translators) : null;
            } elseif ($request->filled('translator_name')) {
                $attributes['translator_name'] = trim((string)$request->input('translator_name'));
            }

            // Handle Multiple Editors
            if ($request->has('editor_names')) {
                $editors = array_values(array_unique(array_filter(array_map('trim', (array) $request->input('editor_names')))));
                $attributes['editor_name'] = !empty($editors) ? implode(', ', $editors) : null;
            } elseif ($request->filled('editor_name')) {
                $attributes['editor_name'] = trim((string)$request->input('editor_name'));
            }

            // Handle Multiple Rewriters
            if ($request->has('rewriter_names')) {
                $rewriters = array_values(array_unique(array_filter(array_map('trim', (array) $request->input('rewriter_names')))));
                $attributes['rewriter_name'] = !empty($rewriters) ? implode(', ', $rewriters) : null;
            } elseif ($request->filled('rewriter_name')) {
                $attributes['rewriter_name'] = trim((string)$request->input('rewriter_name'));
            }

            // Handle Multiple Cover Artists
            if ($request->has('cover_artists')) {
                $artists = array_values(array_unique(array_filter(array_map('trim', (array) $request->input('cover_artists')))));
                $attributes['cover_artist'] = !empty($artists) ? implode(', ', $artists) : null;
            } elseif ($request->filled('cover_artist')) {
                $attributes['cover_artist'] = trim((string)$request->input('cover_artist'));
            }

            // Handle Height and Width (cm)
            if ($request->filled('book_height_cm') || $request->filled('book_width_cm')) {
                // "22.00" → "22", "21.60" → "21.6" so the size text does not change just by saving.
                $cm = fn ($v) => ($v === null || $v === '' || (float) $v == 0) ? null : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
                $h = $cm($request->input('book_height_cm'));
                $w = $cm($request->input('book_width_cm'));
                $attributes['book_height_cm'] = $h !== null ? (float) $h : null;
                $attributes['book_width_cm'] = $w !== null ? (float) $w : null;
                if ($h && $w) {
                    $attributes['book_size'] = "{$h} cm × {$w} cm";
                } elseif ($h) {
                    $attributes['book_size'] = "{$h} cm (Height)";
                } elseif ($w) {
                    $attributes['book_size'] = "{$w} cm (Width)";
                }
            }

            // These fields are only sent by the book form. When the field IS present but empty the admin
            // cleared it on purpose, so store null instead of silently keeping the old value.
            foreach (['sub_category_name', 'ekushey_category', 'genre_category', 'audience_category'] as $classField) {
                if ($request->has($classField)) {
                    $value = trim((string) $request->input($classField));
                    $attributes[$classField] = $value !== '' ? $value : null;
                }
            }
            // The serial shown on the form's barcode is the one that gets saved. Blank: the model assigns the next IP number.
            if ($request->filled('idea_serial_no')) {
                $attributes['idea_serial_no'] = trim((string) $request->input('idea_serial_no'));
            }
            if ($request->filled('look_inside_type')) {
                $attributes['look_inside_type'] = $request->input('look_inside_type');
            }
            if ($request->hasFile('look_inside_images')) {
                $imagePaths = [];
                $files = (array) $request->file('look_inside_images');
                foreach ($files as $imgFile) {
                    if ($imgFile instanceof \Illuminate\Http\UploadedFile) {
                        $imagePaths[] = \App\Services\ImageOptimizerService::convertAndStore($imgFile, 'books/look_inside', 'public');
                    }
                }
                if (!empty($imagePaths)) {
                    $attributes['look_inside_images'] = json_encode($imagePaths);
                }
            }

            if (($spec['key'] ?? '') === 'books' || ($spec['key'] ?? '') === 'ebooks') {
                if (empty($attributes['publisher_id'])) {
                    // the entry every list knows as Idea's own; another one of the same name would take the book out of them
                    $ideaPubId = DB::table('publishers')->whereNull('deleted_at')->where('id', \App\Support\PosTerminal::OWN_PUBLISHER)->value('id');
                    // Never point at a publisher that does not exist: that used to fail the whole save with a raw SQL error.
                    if ($ideaPubId) {
                        $attributes['publisher_id'] = $ideaPubId;
                    }
                }
            }
        }

        return $attributes;
    }

    /**
     * Store an uploaded file and return its public URL.
     *
     * @return string|null|false  the new value, or false to leave the column alone
     */
    private function handleUpload(Request $request, string $name, array $field, Model $record): string|null|false
    {
        // Book removes replaced files after commit and checks whether other books share them.
        $bookFile = $record instanceof \Modules\Book\Models\Book && in_array($name, \App\Support\BookFiles::COLUMNS, true);
        if ($request->boolean("remove_{$name}")) {
            if (!$bookFile) {
                $this->deleteStoredFile($record->{$name} ?? null);
            }

            return null;
        }

        $file = $request->file($name);

        if (! $file instanceof UploadedFile) {
            return false;
        }

        $folder = $field['disk'] ?? 'uploads';
        $mime = $file->getMimeType();
        if (str_starts_with($mime, 'image/') && !str_contains($mime, 'svg')) {
            $path = $bookFile
                ? \App\Services\ImageOptimizerService::convertAndStore($file, $folder, self::UPLOAD_DISK)
                : \App\Services\ImageOptimizerService::convertAndStore($file, $folder, self::UPLOAD_DISK, 82, 1600, 1600);
        } elseif ($record instanceof \Modules\Ebook\Models\Ebook) {
            $path = $file->storeAs($folder, Str::random(40) . '.' . strtolower($file->getClientOriginalExtension()), self::UPLOAD_DISK);
        } else {
            $path = $file->store($folder, self::UPLOAD_DISK);
        }

        // Replacing a file should not leave the old one behind on disk.
        if (!$bookFile && $path !== $record->{$name}) {
            $this->deleteStoredFile($record->{$name} ?? null);
        }

        return $path;
    }

    /**
     * Save an uploaded file or decode a Base64 dataURL to storage.
     */
    private function saveImageOrBase64(?UploadedFile $file, ?string $base64Data, string $folder): ?string
    {
        if ($base64Data && str_starts_with($base64Data, 'data:image')) {
            $optimizedPath = \App\Services\ImageOptimizerService::convertBase64AndStore($base64Data, $folder, self::UPLOAD_DISK, 85, 1200, 1600);
            if ($optimizedPath) {
                return $optimizedPath;
            }
        }

        if ($file && $file->isValid()) {
            $mime = $file->getMimeType();
            if (str_starts_with($mime, 'image/') && !str_contains($mime, 'svg')) {
                return \App\Services\ImageOptimizerService::convertAndStore($file, $folder, self::UPLOAD_DISK, 85, 1200, 1600);
            }
            return $file->store($folder, self::UPLOAD_DISK);
        }

        return null;
    }

    /**
     * Remove a previously uploaded file cleanly from disk.
     */
    private function deleteStoredFile(?string $value): void
    {
        if (! $value) {
            return;
        }

        \App\Services\ImageOptimizerService::deleteImageFile($value);
    }

    /**
     * Ownership / moderation columns.
     *
     * Anything an admin types in is approved on the spot — the approval queue
     * exists for submissions coming from sellers, publishers and authors.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function creditAttributes(Request $request, array $spec, bool $isNew, ?Model $record = null): array
    {
        $creditedUser = $request->integer('submitted_by') ?: null;
        $attributes   = [];

        if (Schema::hasColumn($spec['table'], 'mod_status')) {
            $attributes['owner_name']  = $request->input('owner_name') ?: null;
            $attributes['owner_phone'] = $request->input('owner_phone') ?: null;

            if ($isNew) {
                $attributes['submitted_by'] = $creditedUser ?? auth()->id();
                $attributes['mod_status']   = $request->input('mod_status', 'approved');
                $attributes['reviewed_by']  = auth()->id();
                $attributes['reviewed_at']  = now();
            } elseif ($creditedUser !== null) {
                $attributes['submitted_by'] = $creditedUser;
            }
        }

        // blog_posts.author_id is a NOT NULL FK to users.
        // Map author from authors/users table safely so SQLite/MySQL FK constraint never fails.
        if ($spec['table'] === 'blog_posts') {
            $rawAuthorId = $request->input('author_id');
            $authorUserId = null;
            $ownerName = $request->filled('owner_name') ? trim((string) $request->input('owner_name')) : null;

            if ($rawAuthorId) {
                if (str_starts_with((string) $rawAuthorId, 'author_')) {
                    $dirId = (int) str_replace('author_', '', (string) $rawAuthorId);
                    $authorRow = DB::table('authors')->where('id', $dirId)->first();
                    if ($authorRow) {
                        if (empty($ownerName)) {
                            $ownerName = $authorRow->name;
                        }
                        $matchingUser = DB::table('users')
                            ->where(function($q) use ($authorRow) {
                                if (!empty($authorRow->email)) $q->orWhere('email', $authorRow->email);
                                if (!empty($authorRow->phone)) $q->orWhere('phone', $authorRow->phone);
                                $q->orWhere('name', $authorRow->name);
                            })->first();

                        if ($matchingUser) {
                            $authorUserId = (int) $matchingUser->id;
                        } else {
                            $authorUserId = DB::table('users')->insertGetId([
                                'name'       => $authorRow->name,
                                'email'      => $authorRow->email ?: ('author_' . $authorRow->id . '@ideaabd.com'),
                                'phone'      => $authorRow->phone ?: ('01' . str_pad((string)$authorRow->id, 9, '0', STR_PAD_LEFT)),
                                'password'   => bcrypt(Str::random(16)),
                                'role'       => 'author',
                                'reg_type'   => 'author',
                                'reg_status' => 'approved',
                                'is_active'  => true,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                } elseif (str_starts_with((string) $rawAuthorId, 'user_')) {
                    $uId = (int) str_replace('user_', '', (string) $rawAuthorId);
                    $userRow = DB::table('users')->where('id', $uId)->first();
                    if ($userRow) {
                        $authorUserId = (int) $userRow->id;
                        if (empty($ownerName) && $isNew) {
                            $ownerName = $userRow->name;
                        }
                    }
                } else {
                    $uId = (int) $rawAuthorId;
                    $userRow = DB::table('users')->where('id', $uId)->first();
                    if ($userRow) {
                        $authorUserId = (int) $userRow->id;
                        if (empty($ownerName) && $isNew) {
                            $ownerName = $userRow->name;
                        }
                    }
                }
            }

            if ($authorUserId) {
                $attributes['author_id'] = (int) $authorUserId;
            } elseif (!$isNew && $record && !empty($record->author_id)) {
                $attributes['author_id'] = (int) $record->author_id;
            } else {
                $attributes['author_id'] = (int) ($creditedUser ?: (auth()->id() ?: 1));
            }

            if ($ownerName !== null && $ownerName !== '') {
                $attributes['owner_name'] = $ownerName;
            } elseif (!$isNew && $record && !empty($record->owner_name)) {
                $attributes['owner_name'] = $record->owner_name;
            }

            if ($isNew && ! $request->filled('status')) {
                $attributes['status'] = 'published';
                $attributes['mod_status'] = 'approved';
            }

            if ($request->input('status') === 'published') {
                $attributes['status'] = 'published';
                $attributes['mod_status'] = 'approved';
                $attributes['reviewed_by'] = auth()->id();
                $attributes['reviewed_at'] = now();
                if (empty($attributes['published_at']) && ($isNew || empty($record?->published_at))) {
                    $attributes['published_at'] = now();
                }
            } elseif ($request->filled('status')) {
                $attributes['status'] = $request->input('status');
                if ($request->input('status') === 'draft') {
                    $attributes['mod_status'] = 'pending';
                }
            }

            if ($request->has('is_royalty_free')) {
                $attributes['is_royalty_free'] = $request->boolean('is_royalty_free');
                if ($attributes['is_royalty_free']) {
                    $attributes['royalty_percentage'] = 0.00;
                }
            }
            if ($request->filled('royalty_percentage')) {
                $attributes['royalty_percentage'] = (float) $request->input('royalty_percentage');
                if ($attributes['royalty_percentage'] <= 0) {
                    $attributes['is_royalty_free'] = true;
                }
            }
        }

        if ($spec['table'] === 'webzines' && $request->boolean('is_published')) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }

    /** A slug that is unique within the type's own table. */
    private function uniqueSlug(array $spec, string $source, ?Model $ignore): string
    {
        $base = $this->bengaliToEnglish($source) ?: Str::slug(Str::random(8));
        $slug = $base;
        $n    = 1;

        while ($this->slugTaken($spec, $slug, $ignore)) {
            $slug = $base . '-' . (++$n);
        }

        return $slug;
    }

    private function bengaliToEnglish(string $text): string
    {
        return \App\Support\Slugger::fromText($text, 0);
    }

    private function slugTaken(array $spec, string $slug, ?Model $ignore): bool
    {
        $query = DB::table($spec['table'])->where('slug', $slug);

        if ($ignore) {
            $query->where('id', '!=', $ignore->getKey());
        }

        return $query->exists();
    }

    /**
     * Options for every select in the form, keyed by lookup table.
     *
     * @param  array<string, mixed>  $spec
     * @param  \Illuminate\Database\Eloquent\Model|null  $record
     * @return array<string, array<int|string, string>>
     */
    private function lookups(array $spec, ?Model $record = null): array
    {
        $labels  = ['categories' => 'name', 'publishers' => 'name', 'authors' => 'name', 'blog_categories' => 'name'];
        $lookups = [];

        foreach ($spec['fields'] as $field) {
            $table = $field['lookup'] ?? null;

            if (! $table || isset($lookups[$table]) || ! Schema::hasTable($table)) {
                continue;
            }

            if ($table === 'categories') {
                $categories = DB::table('categories')
                    ->whereNull('deleted_at')
                    ->orderBy('name')
                    ->get(['id', 'name', 'parent_id']);

                $cats = [];
                $parents = $categories->whereNull('parent_id');
                $children = $categories->whereNotNull('parent_id');

                foreach ($parents as $p) {
                    $cats[$p->id] = $p->name;
                    foreach ($children->where('parent_id', $p->id) as $child) {
                        $cats[$child->id] = '— ' . $child->name . ' (' . $p->name . ')';
                    }
                }
                foreach ($children as $c) {
                    if (!isset($cats[$c->id])) {
                        $cats[$c->id] = $c->name;
                    }
                }
                $lookups['categories'] = $cats;
                continue;
            }

            if ($table === 'parent_categories') {
                $lookups['parent_categories'] = DB::table('categories')
                    ->whereNull('parent_id')
                    ->whereNull('deleted_at')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all();
                continue;
            }

            $column = $labels[$table] ?? 'name';

            $query = DB::table($table);

            $lookups[$table] = $query
                ->orderBy($column)
                ->limit(500)
                ->pluck($column, 'id')
                ->all();
        }

        if ($spec['key'] === 'blog') {
            $authorOptions = [];

            // 1. Registered Users (authors, admins, contributors, sellers)
            if (Schema::hasTable('users')) {
                $users = DB::table('users')
                    ->whereIn('role', [User::ROLE_AUTHOR, User::ROLE_ADMIN, User::ROLE_SUB_ADMIN, User::ROLE_PUBLISHER, User::ROLE_SELLER])
                    ->orWhereNotNull('reg_type')
                    ->orderBy('name')
                    ->get(['id', 'name', 'role', 'phone']);

                foreach ($users as $u) {
                    $roleLabel = ($u->role === 'author' || $u->role === User::ROLE_AUTHOR) ? 'নিবন্ধিত লেখক' : $u->role;
                    $phoneStr = !empty($u->phone) ? " ({$u->phone})" : '';
                    $authorOptions['user_' . $u->id] = "{$u->name} [{$roleLabel}{$phoneStr}]";
                }
            }

            // 2. Authors Directory
            if (Schema::hasTable('authors')) {
                $dirAuthors = DB::table('authors')
                    ->whereNull('deleted_at')
                    ->orderBy('name')
                    ->get(['id', 'name']);

                foreach ($dirAuthors as $da) {
                    $authorOptions['author_' . $da->id] = "{$da->name} [লেখক ডিরেক্টরি #{$da->id}]";
                }
            }

            // 3. Ensure current record's author is in the dropdown if editing
            if ($record) {
                if (!empty($record->author_id) && !isset($authorOptions['user_' . $record->author_id])) {
                    $existingUser = DB::table('users')->where('id', $record->author_id)->first();
                    if ($existingUser) {
                        $authorOptions['user_' . $existingUser->id] = "{$existingUser->name} [মূল পোস্টকারী]";
                    }
                }
            }

            $lookups['authors'] = $authorOptions;
        } elseif (in_array($spec['key'] ?? '', ['books', 'ebooks', 'webzines'], true) && Schema::hasTable('authors')) {
            $authorsQuery = DB::table('authors')
                ->whereNull('deleted_at')
                ->orderBy('name')
                ->select('id', 'name', 'name_bn', 'name_en')
                ->get();
            $authorList = [];
            $authorDetails = [];
            foreach ($authorsQuery as $a) {
                $authorList[$a->id] = $a->name;
                $authorDetails[$a->id] = [
                    'id'      => $a->id,
                    'name'    => $a->name,
                    'name_bn' => $a->name_bn ?: $a->name,
                    'name_en' => $a->name_en ?: '',
                ];
            }
            if ($spec['table'] === 'webzines' && Schema::hasTable('users')) {
                $userList = DB::table('users')->orderBy('name')->pluck('name', 'id')->all();
                foreach ($userList as $uId => $uName) {
                    if (!in_array($uName, $authorList, true)) {
                        $authorList[$uId] = $uName;
                        $authorDetails[$uId] = [
                            'id'      => $uId,
                            'name'    => $uName,
                            'name_bn' => $uName,
                            'name_en' => '',
                        ];
                    }
                }
            }
            $lookups['authors'] = $authorList;
            $lookups['authors_details'] = $authorDetails;
        }

        return $lookups;
    }

    /**
     * Synchronize Webzine Table of Contents Articles with page numbers.
     */
    private function syncWebzineArticles(Model $webzine, Request $request): void
    {
        if (!$request->has('toc_articles')) {
            return;
        }

        $rawArticles = $request->input('toc_articles', []);
        if (!is_array($rawArticles)) {
            return;
        }

        try {
            $existingIds = DB::table('webzine_articles')->where('webzine_id', $webzine->id)->pluck('id')->toArray();
            $keptIds = [];

            foreach ($rawArticles as $index => $item) {
                $title = trim((string) ($item['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $pageNumber = !empty($item['page_number']) ? (int) $item['page_number'] : ($index + 1);
                $authorId   = !empty($item['author_id']) ? (int) $item['author_id'] : null;
                $order      = !empty($item['order']) ? (int) $item['order'] : ($index + 1);
                $content    = (string) ($item['content'] ?? '');

                $articleId = !empty($item['id']) ? (int) $item['id'] : null;

                if ($articleId && in_array($articleId, $existingIds, true)) {
                    DB::table('webzine_articles')->where('id', $articleId)->update([
                        'title'       => $title,
                        'author_id'   => $authorId,
                        'page_number' => $pageNumber,
                        'order'       => $order,
                        'content'     => $content,
                        'updated_at'  => now(),
                    ]);
                    $keptIds[] = $articleId;
                } else {
                    $newId = DB::table('webzine_articles')->insertGetId([
                        'webzine_id'  => $webzine->id,
                        'title'       => $title,
                        'author_id'   => $authorId,
                        'page_number' => $pageNumber,
                        'order'       => $order,
                        'content'     => $content,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                    $keptIds[] = $newId;
                }
            }

            $toDelete = array_diff($existingIds, $keptIds);
            if (!empty($toDelete)) {
                DB::table('webzine_articles')->whereIn('id', $toDelete)->delete();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Webzine articles sync error: " . $e->getMessage());
        }
    }

    /**
     * Registered users an entry can be credited to.
     *
     * @return array<int, string>
     */
    private function creditees(): array
    {
        return User::query()
            ->whereIn('role', [
                User::ROLE_AUTHOR, User::ROLE_PUBLISHER, User::ROLE_SELLER,
                User::ROLE_SUB_ADMIN, User::ROLE_ADMIN,
            ])
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'role'])
            ->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->role})"])
            ->all();
    }

    private function findRecord(array $spec, int $id): Model
    {
        $this->guardTableExists($spec);

        $query = $spec['model']::query();

        if ($this->softDeletes($spec['model'])) {
            $query->withTrashed();
        }

        return $query->findOrFail($id);
    }

    /** @param  class-string<Model>  $model */
    private function softDeletes(string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }

    private function guardTableExists(array $spec): void
    {
        abort_unless(
            Schema::hasTable($spec['table']),
            503,
            "{$spec['label']} টেবিল এখনো তৈরি হয়নি — সার্ভারে `php artisan migrate --force` চালান।"
        );
    }

    private function guardModeratable(Model $record): void
    {
        abort_unless(
            method_exists($record, 'markApproved') && $record->hasModerationColumns(),
            503,
            'মডারেশন কলাম এখনো তৈরি হয়নি — সার্ভারে `php artisan migrate --force` চালান।'
        );
    }

    /** Approve/reject also flips whichever "live on the site" flag the table uses. */
    private function setVisibility(Model $record, bool $visible): void
    {
        foreach (['is_active', 'is_published'] as $flag) {
            if (Schema::hasColumn($record->getTable(), $flag)) {
                $record->forceFill([$flag => $visible])->save();

                return;
            }
        }

        if (Schema::hasColumn($record->getTable(), 'status')) {
            $record->forceFill(['status' => $visible ? 'published' : 'draft'])->save();
        }
    }

    /**
     * Resolve and sync multiple book authors (Bengali & English) with Directory.
     *
     * @return array{ids: array<int>, names: array<string>}
     */
    private function resolveBookAuthors(Request $request): array
    {
        $allAuthorNames = [];
        $allAuthorIds = [];

        $rawNames = (array) $request->input('author_names', []);
        $rawNamesEn = (array) $request->input('author_names_en', []);
        $rawIds = (array) $request->input('author_ids', []);
        $maxCount = max(count($rawNames), count($rawNamesEn), count($rawIds));

        for ($i = 0; $i < $maxCount; $i++) {
            $name = isset($rawNames[$i]) ? trim((string)$rawNames[$i]) : '';
            $nameEn = isset($rawNamesEn[$i]) ? trim((string)$rawNamesEn[$i]) : '';
            $id = isset($rawIds[$i]) && is_numeric($rawIds[$i]) ? (int)$rawIds[$i] : null;

            if ($id) {
                $authorRecord = DB::table('authors')->where('id', $id)->first();
                if ($authorRecord) {
                    // If user didn't type a completely different name, keep directory author
                    if ($name === '' || $name === $authorRecord->name || $name === ($authorRecord->name_bn ?? '')) {
                        $allAuthorIds[] = $authorRecord->id;
                        $allAuthorNames[] = $name !== '' ? $name : $authorRecord->name;
                        if ($nameEn !== '' && empty($authorRecord->name_en)) {
                            DB::table('authors')->where('id', $authorRecord->id)->update(['name_en' => $nameEn]);
                        }
                        continue;
                    }
                }
            }

            if ($name !== '' || $nameEn !== '') {
                $author = \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'      => $name ?: $nameEn,
                    'name_bn'   => $name ?: null,
                    'name_en'   => $nameEn ?: null,
                    'is_active' => true,
                ]);
                $allAuthorIds[] = $author->id;
                $allAuthorNames[] = $author->name;
            }
        }

        // Fallback to single author_name / author_link_id if arrays were empty
        if (empty($allAuthorNames)) {
            $singleName = trim((string)$request->input('author_name', ''));
            $singleId = $request->integer('author_link_id');
            if ($singleId) {
                $authorRecord = DB::table('authors')->where('id', $singleId)->first();
                if ($authorRecord) {
                    $allAuthorIds[] = $authorRecord->id;
                    $allAuthorNames[] = $singleName !== '' ? $singleName : $authorRecord->name;
                }
            } elseif ($singleName !== '') {
                $author = \Modules\Author\Models\Author::findOrCreateUnified([
                    'name'      => $singleName,
                    'is_active' => true,
                ]);
                $allAuthorIds[] = $author->id;
                $allAuthorNames[] = $author->name;
            }
        }

        return [
            'ids'   => array_values(array_unique(array_filter($allAuthorIds))),
            'names' => array_values(array_unique(array_filter($allAuthorNames))),
        ];
    }
}
