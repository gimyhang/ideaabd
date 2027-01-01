<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Modules\Book\Models\Book;
use Modules\Publisher\Models\Publisher;
use Tests\TestCase;

/** The public publisher page fills whole rows, and an old page number never opens an empty page. */
class PublisherPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_hold_full_rows_and_old_page_numbers_lead_to_the_last_page(): void
    {
        $p = Publisher::create(['name' => 'প্রকাশক', 'slug' => 'prokashok', 'is_active' => true]);
        for ($i = 1; $i <= 55; $i++) {
            Book::create(['title' => "বই {$i}", 'slug' => "boi-{$i}", 'publisher_id' => $p->id, 'price' => 100, 'stock' => 5, 'is_active' => true]);
        }

        $seen = null;
        View::composer('frontend.pages.publisher-detail', function ($v) use (&$seen) { $seen = $v->getData()['books']; });
        $this->get('/publishers/prokashok')->assertOk();
        $one = $seen;
        $this->get('/publishers/prokashok?books_page=2')->assertOk();
        $two = $seen;

        $this->assertCount(36, $one);
        foreach ([2, 3, 4, 6] as $columns) {
            $this->assertSame(0, $one->count() % $columns);
        }
        $this->assertCount(55, $one->pluck('id')->merge($two->pluck('id'))->unique());

        $to = $this->get('/publishers/prokashok?books_page=4')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('books_page=2', $to);
        $this->get($to)->assertOk();
    }

    public function test_a_publisher_without_books_still_opens(): void
    {
        Publisher::create(['name' => 'নতুন', 'slug' => 'notun', 'is_active' => true]);

        $this->get('/publishers/notun')->assertOk();
        $to = $this->get('/publishers/notun?books_page=3')->assertRedirect()->headers->get('Location');
        $this->get($to)->assertOk();
    }
}
