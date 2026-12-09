<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\ShortLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\BlogPost;
use Tests\TestCase;

/** Shared links are short (/p/12, /l/120 …), open the item's page, and that page carries the item's picture. */
class ShortShareLinkTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $extra = []): Product
    {
        return Product::create(array_merge([
            'type' => 'electronics', 'title' => 'Desk Lamp', 'slug' => 'desk-lamp-s', 'price' => 750, 'stock' => 3,
            'is_active' => true, 'cover_image' => 'products/desk-lamp.jpg', 'summary' => 'Warm light for reading.',
        ], $extra));
    }

    public function test_short_link_opens_the_product_page_and_keeps_the_query(): void
    {
        $p = $this->product();

        $this->assertSame(url('/p/' . $p->id), ShortLink::url('product', $p->id));
        $this->get('/p/' . $p->id . '?ref=wa')->assertStatus(301)
            ->assertRedirect(route('products.show', ['type' => 'electronics', 'slug' => 'desk-lamp-s']) . '?ref=wa');
    }

    public function test_hidden_or_unknown_items_have_no_short_link(): void
    {
        $p = $this->product(['is_active' => false]);
        $this->get('/p/' . $p->id)->assertNotFound();
        $this->get('/p/999999')->assertNotFound();

        $author = User::create(['name' => 'W', 'email' => 'w@x.test', 'phone' => '01700000778', 'password' => 'x', 'role' => 'author', 'reg_type' => 'author', 'reg_status' => 'approved', 'is_active' => true]);
        $draft = BlogPost::create(['title' => 'Draft', 'slug' => 'draft-s', 'author_id' => $author->id, 'content' => '<p>y</p>', 'status' => 'pending', 'mod_status' => 'pending']);
        $live = BlogPost::create(['title' => 'Live', 'slug' => 'live-s', 'author_id' => $author->id, 'content' => '<p>x</p>', 'status' => 'published', 'mod_status' => 'approved', 'published_at' => now()]);

        $this->get('/l/' . $draft->id)->assertNotFound();
        $this->get('/l/' . $live->id)->assertRedirect(route('blog.show', 'live-s'));
    }

    public function test_product_page_shows_its_picture_in_the_preview_and_shares_the_short_link(): void
    {
        $p = $this->product();
        $html = $this->get(route('products.show', ['type' => 'electronics', 'slug' => 'desk-lamp-s']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/storage/products/desk-lamp\.jpg">#', $html);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertMatchesRegularExpression('#<meta property="og:description" content="[^"]*Warm light for reading\.#u', $html);
        // the share button carries the short address, not the long page address
        $this->assertStringContainsString(json_encode(url('/p/' . $p->id)), html_entity_decode($html));
    }

    public function test_share_scripts_add_no_tracking_tags(): void
    {
        foreach (['js/share.js', 'js/book-actions.js'] as $file) {
            $this->assertStringNotContainsString("searchParams.set('utm_", file_get_contents(public_path($file)), $file);
        }
    }
}
