<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserEbookLibrary;
use App\Support\EbookShop;
use App\Support\EbookUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Book\Models\Category;
use Modules\Ebook\Models\Ebook;
use Tests\TestCase;

/** An author's e-book: the file check, sending in pieces, the sample, approval, and edits of a book on sale. */
class EbookUploadTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tmp = [];
    /** @var array<string,int> files that were there before */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Cache::flush();
        Mail::fake();
        $this->withoutMiddleware(\App\Http\Middleware\GuestPageCache::class);
        $this->before = array_flip($this->stored());
    }

    protected function tearDown(): void
    {
        foreach ($this->stored() as $f) {
            if (!isset($this->before[$f])) @unlink($f);
        }
        array_map(fn ($f) => @unlink($f), $this->tmp);
        parent::tearDown();
    }

    private function stored(): array
    {
        $out = [];
        foreach (['public/ebooks/files', 'public/ebooks/epubs', 'public/ebooks/samples', 'public/ebooks/covers', 'ebook-samples'] as $d) {
            $out = array_merge($out, glob(storage_path("app/$d") . '/*') ?: []);
        }

        return array_merge($out, glob(storage_path('app/temp_epub') . '/u*/*') ?: []);
    }

    private function file(string $data, string $name): UploadedFile
    {
        $this->tmp[] = $p = tempnam(sys_get_temp_dir(), 'ebt');
        file_put_contents($p, $data);

        return new UploadedFile($p, $name, null, null, true);
    }

    /** @param array<string,string|null> $over entries to change (null: leave out) */
    private function epub(array $over = [], int $chapters = 10, string $name = 'book.epub'): UploadedFile
    {
        $this->tmp[] = $p = tempnam(sys_get_temp_dir(), 'ebt');
        $items = $refs = '';
        $in = ['mimetype' => 'application/epub+zip', 'META-INF/container.xml' => '<container><rootfiles><rootfile full-path="OEBPS/book.opf"/></rootfiles></container>'];
        for ($i = 1; $i <= $chapters; $i++) {
            $items .= "<item id=\"c$i\" href=\"c$i.xhtml\" media-type=\"application/xhtml+xml\"/><item id=\"p$i\" href=\"img/pic$i.jpg\" media-type=\"image/jpeg\"/>";
            $refs .= "<itemref idref=\"c$i\"/>";
            $in["OEBPS/c$i.xhtml"] = "<html xmlns=\"http://www.w3.org/1999/xhtml\"><head><title>x</title></head><body><h1>অধ্যায় $i</h1><p><img src=\"img/pic$i.jpg\" alt=\"\"/>" . str_repeat("গোপন$i কথা&nbsp;আছে ", 400) . '</p></body></html>';
            $in["OEBPS/img/pic$i.jpg"] = "picture$i";
        }
        $in['OEBPS/book.opf'] = '<package><metadata><dc:title>গাছের বই</dc:title><dc:creator>করিম</dc:creator><dc:identifier>urn:isbn:978-984-1234-56-7</dc:identifier></metadata><manifest><item id="nav" href="nav.xhtml" properties="nav" media-type="application/xhtml+xml"/>' . $items . '</manifest><spine>' . $refs . '</spine></package>';
        $in['OEBPS/nav.xhtml'] = '<html xmlns="http://www.w3.org/1999/xhtml"><body><nav>সূচি</nav></body></html>';
        $z = new \ZipArchive();
        $z->open($p, \ZipArchive::OVERWRITE);
        foreach (array_filter($over + $in, fn ($v) => $v !== null) as $k => $v) $z->addFromString($k, $v);
        $z->close();

        return new UploadedFile($p, $name, null, null, true);
    }

    private function pdf(string $extra = ''): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Pages /Count 42 >> endobj\n$extra" . str_repeat('x', 300) . "\nstartxref\n9\n%%EOF";
    }

    private function person(string $role = 'author', string $name = 'করিম লেখক'): User
    {
        $n = User::count() + 1;

        return User::forceCreate(['name' => $name, 'email' => "w$n@up.test", 'phone' => '0181100' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => $role, 'reg_type' => $role === 'admin' ? 'user' : $role,
            'reg_status' => 'approved', 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
    }

    private function fields(array $over = []): array
    {
        $cat = Category::firstOrCreate(['name' => 'গল্প'], ['slug' => 'golpo', 'is_active' => true]);

        return $over + ['title' => 'গাছের কথা', 'category_id' => $cat->id, 'description' => str_repeat('ভালো বই ', 5), 'price' => 100, 'preview_page_limit' => 16, 'isbn' => '9789841234567', 'terms_agree' => 1];
    }

    private function book(User $u, array $over = []): Ebook
    {
        $this->actingAs($u)->post(route('author.ebooks.store'), $this->fields($over + ['file_path' => $this->epub()]))->assertRedirect(route('author.ebooks.index'))->assertSessionHasNoErrors();

        return Ebook::latest('id')->firstOrFail();
    }

    private function text(string $epub): array
    {
        $z = new \ZipArchive();
        $this->assertTrue($z->open($epub));
        $out = [];
        for ($i = 0; $i < $z->numFiles; $i++) $out[$z->getNameIndex($i)] = $z->getFromIndex($i);
        $z->close();

        return $out;
    }

    public function test_only_real_readable_books_are_taken(): void
    {
        $why = fn (UploadedFile $f, string $field = 'file_path') => EbookUpload::refusal($field, $f->getRealPath(), $f->getClientOriginalName());

        $this->assertNull($why($this->epub()));
        $this->assertNull($why($this->file($this->pdf(), 'a.pdf')));
        $this->assertNotNull($why($this->file(str_repeat('plain text ', 50), 'a.epub')));
        $this->assertStringContainsString('Word', $why($this->epub(['META-INF/container.xml' => null, '[Content_Types].xml' => '<x/>'])));
        $this->assertNotNull($why($this->epub(['META-INF/container.xml' => null])));
        $this->assertNotNull($why($this->epub(['OEBPS/book.opf' => null])));
        $this->assertNotNull($why($this->epub(chapters: 0)));
        $this->assertStringContainsString('DRM', $why($this->epub(['META-INF/encryption.xml' => '<e><EncryptionMethod Algorithm="http://www.w3.org/2001/04/xmlenc#aes128-cbc"/></e>'])));
        $this->assertNull($why($this->epub(['META-INF/encryption.xml' => '<e><EncryptionMethod Algorithm="http://www.idpf.org/2008/embedding"/></e>'])));
        $this->assertStringContainsString('লক', $why($this->file($this->pdf('/Encrypt 5 0 R '), 'a.pdf')));
        $this->assertStringContainsString('অসম্পূর্ণ', $why($this->file('%PDF-1.4 ' . str_repeat('x', 6000), 'a.pdf')));
        $this->assertNotNull($why($this->file($this->pdf(), 'a.epub')));
        $this->assertNotNull($why($this->file($this->pdf(), 'a.pdf'), 'epub_file_path'));
        $this->assertStringContainsString('অস্বাভাবিক', $why($this->epub(['OEBPS/big.txt' => str_repeat('0', 25 * 1048576)])));

        $r = EbookUpload::inspect($this->epub(['OEBPS/c1.xhtml' => '<html><body><script>1</script><img src="https://x.test/a.png"/>' . str_repeat('কথা ', 100) . '</body></html>', 'mimetype' => null])->getRealPath());
        $this->assertCount(3, $r['warnings']);
        $this->assertSame(['গাছের বই', 'করিম', '9789841234567', 10], [$r['meta']['title'], $r['meta']['author'], $r['meta']['isbn'], $r['meta']['chapters']]);
    }

    public function test_a_file_arrives_in_pieces_and_goes_on_after_a_break(): void
    {
        $u = $this->person();
        $data = file_get_contents($this->epub()->getRealPath());
        $id = str_repeat('ab', 16);
        $send = fn (array $more = [], ?string $piece = null) => $this->actingAs($u)->post(route('author.ebook-upload'), $more + ['id' => $id, 'field' => 'file_path', 'name' => 'বই.epub', 'size' => strlen($data)] + ($piece === null ? [] : ['piece' => $this->file($piece, 'p')]), ['Accept' => 'application/json']);

        $this->assertSame(0, $send()->assertOk()->json('offset'));
        $send(['offset' => 0], substr($data, 0, 1000))->assertOk()->assertJson(['offset' => 1000]);
        $send(['offset' => 0], substr($data, 0, 1000))->assertStatus(409)->assertJson(['offset' => 1000]);      // sent twice
        $send(['offset' => 1000], substr($data, 1000) . 'more')->assertStatus(422);
        $this->assertNull(EbookUpload::waiting($u, 'file_path', $id));
        $done = $send(['offset' => 1000], substr($data, 1000))->assertOk()->assertJson(['done' => true]);
        $this->assertSame('9789841234567', $done->json('meta.isbn'));

        // nobody else's, not for another field
        $this->assertNull(EbookUpload::waiting($this->person(), 'file_path', $id));
        $this->assertNull(EbookUpload::waiting($u, 'sample_file_path', $id));
        $this->assertNull(EbookUpload::waiting($u, 'file_path', '../../x'));

        // a mistake elsewhere does not lose the file
        $this->actingAs($u)->from(route('author.ebooks.create'))->post(route('author.ebooks.store'), $this->fields(['file_path_token' => $id, 'title' => '']))->assertSessionHasErrors('title')->assertSessionDoesntHaveErrors('file_path');
        $this->actingAs($u)->get(route('author.ebooks.create'))->assertOk()->assertSee('বই.epub')->assertSee($id);
        $this->actingAs($u)->post(route('author.ebooks.store'), $this->fields(['file_path_token' => $id]))->assertSessionHasNoErrors();

        $e = Ebook::firstOrFail();
        $this->assertSame($data, file_get_contents(EbookShop::path($e->file_path)));
        $this->assertSame(['epub', 'epub', (string) strlen($data)], [$e->file_type, $e->format, (string) $e->file_size]);
        $this->assertGreaterThan(10, $e->pages);
        $this->assertSame('9789841234567', $e->isbn);
        $this->assertNotNull($e->terms_agreed_at);
        $this->assertNull(EbookUpload::waiting($u, 'file_path', $id));

        $send(['name' => 'virus.exe'])->assertStatus(422);
        $send(['size' => 200 * 1048576])->assertStatus(422);
        auth()->logout();
        $this->postJson(route('author.ebook-upload'), [])->assertStatus(401);
    }

    public function test_the_sample_is_never_the_whole_book(): void
    {
        $e = $this->book($this->person());
        $this->assertNull($e->sample_file_path);
        $e->update(['is_active' => true]);
        $in = $this->text(EbookShop::sampleFile($e));
        $all = implode('', $in);
        $this->assertStringContainsString('গোপন1 ', $all);
        $this->assertStringNotContainsString('গোপন5', $all);
        $this->assertStringNotContainsString('গোপন10', $all);
        $this->assertArrayHasKey('OEBPS/img/pic1.jpg', $in);
        $this->assertArrayNotHasKey('OEBPS/img/pic9.jpg', $in);
        $this->assertStringNotContainsString('pic9.jpg', $in['OEBPS/book.opf']);

        // the page limit counts
        $words = fn () => array_sum(array_map([EbookUpload::class, 'length'], $this->text(EbookShop::sampleFile($e->fresh()))));
        $many = $words();
        $e->update(['preview_page_limit' => 1]);
        $this->assertLessThan($many, $words());

        // older uploads named the whole book as its sample
        $e->update(['sample_file_path' => $e->file_path]);
        $this->assertStringNotContainsString('গোপন10', implode('', $this->text(EbookShop::sampleFile($e))));

        // one long chapter is cut inside
        $one = $this->book($this->person(name: 'রহিম'), ['title' => 'এক অধ্যায়', 'file_path' => $this->epub(chapters: 1)]);
        $cut = $this->text(EbookShop::sampleFile($one));
        $this->assertStringContainsString('নমুনা অংশ এখানেই শেষ', $cut['OEBPS/c1.xhtml']);
        $this->assertLessThan(200, substr_count($cut['OEBPS/c1.xhtml'], 'গোপন1'));

        // a PDF without a sample has none, and the same file is not a sample
        $pdf = $this->pdf('one ');
        $p = $this->book($this->person(name: 'সালমা'), ['title' => 'পিডিএফ', 'file_path' => $this->file($pdf, 'a.pdf')]);
        $this->assertSame([null, 42, 'pdf'], [EbookShop::sampleFile($p), $p->pages, $p->format]);
        $two = $this->pdf('two ');
        $this->actingAs($this->person(name: 'নতুন'))->post(route('author.ebooks.store'), $this->fields(['file_path' => $this->file($two, 'a.pdf'), 'sample_file_path' => $this->file($two, 'b.pdf')]))->assertSessionHasErrors('sample_file_path');
    }

    public function test_an_edit_of_a_book_on_sale_waits_for_approval(): void
    {
        $u = $this->person();
        $admin = $this->person('admin', 'সম্পাদক');
        $e = $this->book($u);
        $this->assertFalse($e->is_active);
        $this->actingAs($admin)->postJson(route('admin.ebooks.approve', $e->id))->assertOk();
        $e->refresh()->update(['discount_price' => 60, 'is_preorder' => true, 'preorder_release_date' => '2020-01-01']);
        $old = $e->file_path;

        $this->actingAs($u)->put(route('author.ebooks.update', $e->id), $this->fields(['title' => 'নতুন নাম', 'price' => 900, 'file_path' => $this->epub(chapters: 12)]))->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame(['গাছের কথা', $old, true, 'pending'], [$e->title, $e->file_path, $e->is_active, $e->mod_status]);
        $this->assertSame(['title', 'price', 'file_path'], array_keys($e->pending_changes));
        $waiting = EbookShop::path($e->pending_changes['file_path']);
        $this->assertNotNull($waiting);
        $this->actingAs($admin)->get(route('admin.ebooks'))->assertOk()->assertSee('নতুন নাম')->assertSee('বদল দেখুন');
        $this->actingAs($admin)->get(route('admin.ebooks.file', [$e->id, 'main', 'pending' => 1]))->assertOk()->assertDownload();
        $this->actingAs($u)->get(route('admin.ebooks.file', [$e->id, 'main']))->assertStatus(403);
        $this->actingAs($u)->get(route('author.ebooks.edit', $e->id))->assertOk()->assertSee('নতুন নাম');

        // refused: the book stays on sale and the author's text stays in the form
        $this->actingAs($admin)->postJson(route('admin.ebooks.reject', $e->id), ['rejection_reason' => 'দাম বেশি'])->assertOk();
        $e->refresh();
        $this->assertSame([true, 'rejected', 'দাম বেশি', 'গাছের কথা'], [$e->is_active, $e->mod_status, $e->rejection_reason, $e->title]);
        $this->actingAs($u)->get(route('author.ebooks.index'))->assertOk()->assertSee('দাম বেশি');

        $this->actingAs($u)->put(route('author.ebooks.update', $e->id), $this->fields(['title' => 'নতুন নাম', 'price' => 120]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->postJson(route('admin.ebooks.approve', $e->id))->assertOk();
        $e->refresh();
        $this->assertSame(['নতুন নাম', '120.00', '60.00', true, null, 'approved'], [$e->title, $e->price, $e->discount_price, $e->is_preorder, $e->pending_changes, $e->mod_status]);
        $this->assertSame(realpath($waiting), realpath(EbookShop::path($e->file_path)));
        $this->assertNull(EbookShop::path($old), 'the replaced file is gone');
        Mail::assertSent(\App\Mail\AdminBroadcastMail::class, fn ($m) => $m->hasTo($u->email));
    }

    public function test_a_book_without_a_usable_file_is_not_approved(): void
    {
        $e = $this->book($this->person());
        file_put_contents(EbookShop::path($e->file_path), str_repeat('broken', 100));
        $admin = $this->person('admin');
        $this->actingAs($admin)->postJson(route('admin.ebooks.approve', $e->id))->assertStatus(422);
        $this->assertFalse($e->refresh()->is_active);
        $this->actingAs($admin)->postJson(route('admin.ebooks.toggle-status', $e->id))->assertStatus(422);
        $this->assertFalse($e->refresh()->is_active);
    }

    public function test_a_book_belongs_to_its_author_not_to_a_name(): void
    {
        $e = $this->book($this->person());
        $other = $this->person();
        $this->actingAs($other)->get(route('author.ebooks.edit', $e->id))->assertNotFound();
        $this->actingAs($other)->delete(route('author.ebooks.destroy', $e->id))->assertNotFound();
        $this->actingAs($other)->get(route('author.ebooks.index'))->assertOk()->assertDontSee('গাছের কথা');
        // and the same file does not come in twice
        $copy = file_get_contents(EbookShop::path($e->file_path));
        $this->actingAs($other)->post(route('author.ebooks.store'), $this->fields(['file_path' => $this->file($copy, 'x.epub')]))->assertSessionHasErrors('file_path');
        $this->actingAs($other)->post(route('author.ebooks.store'), $this->fields(['terms_agree' => null, 'file_path' => $this->epub(chapters: 3)]))->assertSessionHasErrors('terms_agree');
    }

    public function test_the_author_removes_a_draft_but_not_a_book_readers_have(): void
    {
        $u = $this->person();
        $draft = $this->book($u);
        $this->actingAs($u)->delete(route('author.ebooks.destroy', $draft->id));
        $this->assertSoftDeleted($draft);

        $sold = $this->book($u, ['title' => 'বিক্রি হওয়া', 'file_path' => $this->epub(chapters: 5)]);
        $reader = $this->person('user', 'পাঠক');
        UserEbookLibrary::create(['user_id' => $reader->id, 'ebook_id' => $sold->id, 'access_type' => 'purchased', 'is_active' => true]);
        $this->actingAs($u)->delete(route('author.ebooks.destroy', $sold->id))->assertSessionHas('error');
        $this->assertNotSoftDeleted($sold);
    }

    public function test_optional_files_can_be_taken_off_and_a_new_subject_waits(): void
    {
        $u = $this->person();
        $e = $this->book($u, ['epub_file_path' => $this->epub(chapters: 4), 'file_path' => $this->file($this->pdf('three '), 'a.pdf')]);
        $this->assertSame('both', $e->format);
        $gone = EbookShop::path($e->epub_file_path);
        $this->actingAs($u)->put(route('author.ebooks.update', $e->id), $this->fields(['remove_epub_file_path' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([null, 'pdf'], [$e->refresh()->epub_file_path, $e->format]);
        $this->assertFileDoesNotExist($gone);

        $id = $this->actingAs($u)->postJson(route('author.categories.quick-store'), ['name' => 'রম্য ভ্রমণ'])->assertOk()->json('id');
        $this->assertFalse((bool) Category::find($id)->is_active);
    }

    public function test_the_admin_form_checks_files_and_keeps_the_format(): void
    {
        $e = $this->book($this->person());
        $admin = $this->person('admin');
        $this->actingAs($admin)->get(route('admin.content.edit', ['ebooks', $e->id]))->assertOk()->assertSee(route('admin.ebooks.file', [$e->id, 'main']), false);
        $this->actingAs($admin)->put(route('admin.content.update', ['ebooks', $e->id]), ['title' => $e->title, 'price' => 55, 'author_name' => $e->author_name, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['epub', '55.00'], [$e->refresh()->format, $e->price]);
        $this->actingAs($admin)->put(route('admin.content.update', ['ebooks', $e->id]), ['title' => $e->title, 'file_path' => $this->file(str_repeat('text ', 60), 'x.epub')])->assertSessionHasErrors('file_path');
    }
}
