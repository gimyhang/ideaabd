<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/** Admin book list: one search across every name, and A→Z by title, English title, author, publisher, category or subject. */
class AdminBooksSearchTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Books Admin', 'email' => 'books-admin@example.test', 'phone' => '01710000088',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]));
    }

    private function book(string $title, array $over = []): Book
    {
        $this->n++;

        return Book::forceCreate(array_merge(['title' => $title, 'slug' => 'bk-' . $this->n, 'price' => 300, 'is_active' => true, 'stock_quantity' => 5], $over));
    }

    private function publisher(string $name): int
    {
        $this->n++;

        return DB::table('publishers')->insertGetId(['name' => $name, 'slug' => 'pub-' . $this->n, 'email' => "p{$this->n}@example.test", 'phone' => '0170000' . str_pad((string) $this->n, 4, '0', STR_PAD_LEFT), 'is_active' => true, 'is_verified' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function named(string $table, string $name): int
    {
        $this->n++;

        return DB::table($table)->insertGetId(['name' => $name, 'slug' => $table . '-' . $this->n, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Book ids in the order the list shows them. */
    private function ids(array $query): array
    {
        $html = $this->get(route('admin.books', $query))->assertOk()->getContent();
        $body = substr($html, strpos($html, 'id="bkRows"'));
        preg_match_all('/id="bookRow_(\d+)"/', $body, $m);

        return array_map('intval', $m[1]);
    }

    public function test_one_search_finds_books_by_english_title_author_publisher_category_and_subject(): void
    {
        $en = $this->book('নীল আকাশ', ['title_en' => 'Blue Sky']);
        $authorId = $this->named('authors', 'হুমায়ূন আহমেদ');
        $byAuthor = $this->book('জোছনা');
        DB::table('book_author')->insert(['book_id' => $byAuthor->id, 'author_id' => $authorId]);
        $byPub = $this->book('পাখি', ['publisher_id' => $this->publisher('অন্যপ্রকাশ')]);
        $byCat = $this->book('গাছ', ['category_id' => $this->named('categories', 'বিজ্ঞান')]);
        DB::table('genres')->insert(['slug' => 'liberation-war-t', 'name_en' => 'Liberation War', 'name_bn' => 'মুক্তিযুদ্ধ', 'created_at' => now(), 'updated_at' => now()]);
        $byGenre = $this->book('রক্তের দাগ', ['genre_category' => 'liberation-war-t']);
        $this->book('অন্য বই');

        $this->assertSame([$en->id], $this->ids(['search' => 'blue sky']));
        $this->assertSame([$byAuthor->id], $this->ids(['search' => 'হুমায়ূন']));
        $this->assertSame([$byPub->id], $this->ids(['search' => 'অন্যপ্রকাশ']));
        $this->assertSame([$byCat->id], $this->ids(['search' => 'বিজ্ঞান']));
        $this->assertSame([$byGenre->id], $this->ids(['search' => 'মুক্তিযুদ্ধ']));
        $this->assertSame([$byGenre->id], $this->ids(['search' => 'liberation']));
        // several words: each may match a different name (title + author)
        $this->assertSame([$byAuthor->id], $this->ids(['search' => 'জোছনা হুমায়ূন']));
    }

    public function test_bangla_digits_and_split_spellings_still_match(): void
    {
        $year = $this->book('একাত্তর ১৯৭১');
        $boi  = $this->book("বই\u{09DF}ের কথা");        // stored with the one-character য়

        $this->assertSame([$year->id], $this->ids(['search' => '১৯৭১']), 'a Bangla-digit search used to need both digit forms at once');
        $this->assertSame([$year->id], $this->ids(['search' => '1971']));
        $this->assertSame([$boi->id], $this->ids(['search' => "বই\u{09AF}\u{09BC}ের"]), 'য + nukta typed by some keyboards');
    }

    public function test_the_idea_filter_includes_books_with_ideas_own_publisher_id(): void
    {
        $other = $this->publisher('অন্য প্রকাশনী');
        DB::table('publishers')->insertOrIgnore(['id' => 2, 'name' => 'আইডিয়া', 'slug' => 'idea-own', 'email' => 'idea@example.test', 'phone' => '01700009999', 'is_active' => true, 'is_verified' => true, 'created_at' => now(), 'updated_at' => now()]);
        $none = $this->book('ক');
        $own  = $this->book('খ', ['publisher_id' => 2]);
        $this->book('গ', ['publisher_id' => $other]);

        $ids = $this->ids(['publisher_id' => 'idea']);
        sort($ids);
        $this->assertSame([$none->id, $own->id], $ids);
    }

    public function test_alphabetical_orders_put_bangla_first_and_follow_each_field(): void
    {
        $apple = $this->book('Apple Story');
        $kola  = $this->book('কলা', ['title_en' => 'Banana']);
        $aam   = $this->book('আম', ['title_en' => 'Mango']);

        $this->assertSame([$aam->id, $kola->id, $apple->id], $this->ids(['sort' => 'title_asc']));
        $this->assertSame([$apple->id, $kola->id, $aam->id], $this->ids(['sort' => 'title_en']));

        $p = $this->publisher('বাতিঘর');
        Book::whereKey($apple->id)->update(['publisher_id' => $p, 'author_name' => 'জাফর ইকবাল']);
        Book::whereKey($kola->id)->update(['author_name' => 'আনিসুল হক']);
        Book::whereKey($aam->id)->update(['publisher_id' => $p]);

        // publisher: আইডিয়া প্রকাশন (no publisher) sorts under আ, before বাতিঘর
        $this->assertSame([$kola->id, $aam->id, $apple->id], $this->ids(['sort' => 'publisher_asc']));
        // author: books without an author go last
        $this->assertSame([$kola->id, $apple->id, $aam->id], $this->ids(['sort' => 'author_asc']));
    }

    public function test_the_letter_bar_filters_by_the_chosen_field(): void
    {
        $aam  = $this->book('আম', ['author_name' => 'রবীন্দ্রনাথ']);
        $kola = $this->book('কলা', ['author_name' => 'আল মাহমুদ']);
        $this->book('Zebra');

        $this->assertSame([$aam->id], $this->ids(['sort' => 'title_asc', 'letter' => 'আ']));
        $this->assertSame([$kola->id], $this->ids(['sort' => 'author_asc', 'letter' => 'আ']));
        $this->assertCount(1, $this->ids(['sort' => 'title_asc', 'letter' => 'z']));
        $this->assertCount(3, $this->ids(['letter' => 'not-a-letter']), 'an unknown letter is ignored');
    }

    public function test_the_page_has_live_search_and_the_alphabet_bar(): void
    {
        $this->book('আম');
        $html = $this->get(route('admin.books'))->assertOk()->getContent();

        foreach (['id="bkRows"', 'id="bkFoot"', 'id="bkLetters"', 'id="bkBadges"', 'id="fLetter"', 'বর্ণানুক্রম', 'value="author_asc"', 'value="genre_asc"'] as $needle) {
            $this->assertStringContainsString($needle, $html, "missing {$needle}");
        }
        // the search script itself is a file of its own
        foreach (['compositionstart', 'AbortController'] as $needle) {
            $this->assertStringContainsString($needle, file_get_contents(public_path('js/admin-books.js')), "missing {$needle}");
        }
        $this->assertStringNotContainsString('row.innerText.toLowerCase()', $html, 'typing must search the catalogue, not only the rows on screen');
    }
}
