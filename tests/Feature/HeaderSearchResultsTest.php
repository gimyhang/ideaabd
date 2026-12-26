<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Book\Models\Book;
use Modules\Publisher\Models\Publisher;
use Tests\TestCase;

class HeaderSearchResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // response-rewriting middleware replaces the view object, which these tests read
        $this->withoutMiddleware();
    }

    private function book(string $title, array $extra = []): Book
    {
        return Book::create($extra + ['title' => $title, 'slug' => md5($title), 'price' => 100, 'stock_quantity' => 3, 'is_active' => true]);
    }

    private function titles(array $query): array
    {
        return $this->get(route('search', $query))->assertOk()->viewData('books')->pluck('title')->all();
    }

    public function test_every_word_must_match_and_closest_title_comes_first(): void
    {
        $this->book('নদীর গল্প');
        $this->book('নদীর গল্প সমগ্র');
        $this->book('পাহাড়ের গল্প');

        $this->assertSame(['নদীর গল্প', 'নদীর গল্প সমগ্র'], $this->titles(['q' => 'নদীর গল্প']));
        // nothing has both words: fall back to either one instead of an empty page
        $this->assertCount(3, $this->titles(['q' => 'গল্প অজানাশব্দ']));
    }

    public function test_scope_limits_the_results_and_is_kept(): void
    {
        $publisher = Publisher::create(['name' => 'সাগর প্রকাশন', 'slug' => 'sagor', 'is_active' => true]);
        $this->book('সাগর কথা');
        $this->book('অন্য বই', ['publisher_id' => $publisher->id]);

        $this->assertSame(['অন্য বই'], $this->titles(['q' => 'সাগর', 'type' => 'publishers']));

        $this->get(route('search', ['q' => 'সাগর', 'type' => 'publishers']))
            ->assertSee('সংশ্লিষ্ট প্রকাশক')
            ->assertSee('value="publishers" selected', false)
            ->assertSee('<input type="hidden" name="q" value="সাগর">', false)
            ->assertSee('<input type="hidden" name="type" value="publishers">', false)
            ->assertDontSee('id="categoryPillTrack"', false)
            ->assertDontSee('name="search" value=', false);
    }

    public function test_extra_boxes_are_on_the_first_page_only(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->book("আইডিয়া বই $i");
        }

        $this->get(route('search', ['q' => 'আইডিয়া']))->assertSee('সংশ্লিষ্ট পেজ ও নির্দেশিকা');
        $this->get(route('search', ['q' => 'আইডিয়া', 'page' => 2]))->assertOk()->assertDontSee('সংশ্লিষ্ট পেজ ও নির্দেশিকা');
    }
}
