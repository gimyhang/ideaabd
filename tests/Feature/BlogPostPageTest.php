<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ArticleBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\BlogPost;
use Tests\TestCase;

class BlogPostPageTest extends TestCase
{
    use RefreshDatabase;

    private function article(array $extra = []): BlogPost
    {
        $author = User::firstOrCreate(['email' => 'w@x.test'], ['name' => 'W', 'phone' => '01700000777', 'password' => 'x', 'role' => 'author', 'reg_type' => 'author', 'reg_status' => 'approved', 'is_active' => true]);

        return BlogPost::create($extra + [
            'title' => 'Long read', 'slug' => 'long-read-' . uniqid(), 'author_id' => $author->id, 'content' => '<p>x</p>',
            'status' => 'published', 'mod_status' => 'approved', 'published_at' => '2026-12-05 10:00:00',
        ]);
    }

    public function test_pasted_lines_become_paragraphs_and_numbered_parts_become_a_contents_list(): void
    {
        $long = str_repeat('বাংলা গদ্য ', 20);
        $body = "<div>{$long}</div><div><br></div><div>১.</div><div>শেষ।তারপর  {$long}</div><div><br></div><div>২.</div><div>{$long}</div><div>নাম</div><div><br></div><div><br></div>";
        $out = ArticleBody::prepare($body);

        $this->assertCount(2, $out['toc']);
        $this->assertStringContainsString('<h2 id="part-1">১.</h2>', $out['html']);
        $this->assertStringContainsString('শেষ। তারপর বাংলা', $out['html']);
        $this->assertStringNotContainsString('<br>', $out['html']);
        $this->assertStringEndsWith('<div>নাম</div>', $out['html']);
    }

    public function test_a_poem_keeps_its_lines_and_stanza_breaks(): void
    {
        $poem = '<div>এক লাইন</div><div>দুই লাইন</div><div><br></div><div>তিন লাইন</div><div>১.</div><div>চার</div>';

        $this->assertSame(['html' => $poem, 'toc' => []], ArticleBody::prepare($poem));
    }

    public function test_page_hides_a_repeated_excerpt_fake_adverts_and_preselected_stars(): void
    {
        $body = 'প্রথম কথা হলো শিক্ষা নিয়ে কোনো কমিশন হয়নি বাংলাদেশে';
        $repeated = $this->article(['content' => "<p>{$body}</p>", 'excerpt' => 'প্রথম কথা হলো&amp;nbsp;শিক্ষা নিয়ে কো...']);
        $own = $this->article(['content' => "<p>{$body}</p>", 'excerpt' => 'আলাদা&nbsp;ভূমিকা']);

        $html = $this->get(route('blog.show', $repeated->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('class="post-lead"', $html);
        $this->assertStringNotContainsString('nbsp', $html);
        $this->assertStringNotContainsString('1234567890', $html);
        $this->assertStringNotContainsString('<ins class="adsbygoogle"', $html);
        $this->assertStringContainsString('id="blogSelectedStarInput" value=""', $html);
        $this->assertStringContainsString('ডিসেম্বর', $html);

        $this->get(route('blog.show', $own->slug))->assertOk()->assertSee('<p class="post-lead">আলাদা ভূমিকা</p>', false);
    }

    public function test_only_a_verified_author_gets_the_blue_tick(): void
    {
        $post = $this->article();
        $record = $post->resolveAuthorRecord();
        $tick = 'title="ভেরিফাইড লেখক"';

        $record->update(['is_verified' => true, 'is_active' => true]);
        $this->get(route('blog.show', $post->slug))->assertOk()->assertSee($tick, false);

        $record->update(['is_verified' => false]);
        $this->get(route('blog.show', $post->slug))->assertOk()->assertDontSee($tick, false);

        // a post under a longer, only similar name does not borrow the tick
        $record->update(['is_verified' => true, 'name' => 'W Senior', 'name_bn' => 'W Senior', 'name_en' => 'W Senior']);
        $post->update(['owner_name' => 'W']);
        $this->get(route('blog.show', $post->slug))->assertOk()->assertDontSee($tick, false);
    }
}
