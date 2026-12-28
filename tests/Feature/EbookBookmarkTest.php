<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserEbookLibrary;
use App\Support\EbookBookmarks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ebook\Models\Ebook;
use Tests\TestCase;

/** Bookmarks of the e-book reader: the site's side. */
class EbookBookmarkTest extends TestCase
{
    use RefreshDatabase;

    private User $u;
    private Ebook $e;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->u = User::forceCreate(['name' => 'পাঠক', 'email' => 'r@bm.test', 'phone' => '01811009999', 'password' => 'Zx9#Tq!mW4$vLr7', 'role' => 'user', 'reg_type' => 'user', 'reg_status' => 'approved', 'is_active' => true, 'email_verified_at' => now(), 'phone_verified_at' => now()]);
        $this->e = Ebook::create(['title' => 'গাছ', 'slug' => 'gach', 'price' => 100, 'is_active' => true, 'mod_status' => 'approved', 'file_path' => 'ebooks/none.epub']);
        UserEbookLibrary::create(['user_id' => $this->u->id, 'ebook_id' => $this->e->id, 'access_type' => 'purchased', 'is_active' => true]);
    }

    private function send(array $d)
    {
        return $this->actingAs($this->u)->postJson("/ebooks/{$this->e->id}/progress", $d);
    }

    private function row(): UserEbookLibrary
    {
        return UserEbookLibrary::where('user_id', $this->u->id)->firstOrFail();
    }

    public function test_a_bookmark_is_added_changed_and_removed(): void
    {
        $made = (int) (now()->subDays(3)->timestamp * 1000);
        $this->send(['action' => 'bookmark', 'bookmarks' => [['id' => 'a', 'page' => 5, 'cfi' => 'epubcfi(/6/4!/4/2)', 'percent' => 12, 'chapter' => 'শুরু', 'excerpt' => 'একদিন', 'v' => 'x1', 'at' => $made]]])->assertOk()->assertJsonPath('bookmarks.0.at', $made);
        $this->send(['action' => 'bookmark', 'bookmarks' => [['id' => 'a', 'page' => 5, 'title' => 'প্রিয় অংশ', 'note' => 'আবার পড়ব', 'color' => 'red', 'at' => $made], ['id' => 'b', 'page' => 9, 'at' => now()->addYear()->timestamp * 1000]]])->assertOk();
        $list = EbookBookmarks::of($this->row());
        $this->assertSame([['a', 'প্রিয় অংশ', 'red'], ['b', '', 'blue']], array_map(fn ($b) => [$b['id'], $b['title'], $b['color']], $list));
        $this->assertLessThanOrEqual(now()->timestamp * 1000 + 2000, $list[1]['at'], 'a clock that runs ahead does not count');

        $this->send(['action' => 'unbookmark'])->assertStatus(422);
        $this->assertCount(2, EbookBookmarks::of($this->row()));
        $this->send(['action' => 'unbookmark', 'bookmark_ids' => ['b', 'zz']])->assertOk()->assertJsonCount(1, 'bookmarks');
        $this->send(['action' => 'bookmark', 'bookmarks' => [['id' => '<b>', 'color' => 'pink']]])->assertStatus(422);
        $this->assertCount(1, EbookBookmarks::of($this->row()));
    }

    public function test_old_bookmarks_get_an_id_and_go_one_at_a_time(): void
    {
        $this->row()->update(['bookmarks_data' => [['page' => 3, 'title' => 'পৃষ্ঠা ৩', 'time' => '2026-01-02T03:04:05+06:00'], ['page' => 4, 'title' => 'পৃথিবী'], ['page' => 8, 'title' => 'পৃষ্ঠা 8']]]);
        $list = EbookBookmarks::of($this->row());
        $this->assertCount(3, array_unique(array_column($list, 'id')));
        $this->assertSame($list, EbookBookmarks::of($this->row()), 'the same ids every time');
        $byPage = array_column($list, null, 'page');
        $this->assertSame(['', 'পৃথিবী', 'পৃষ্ঠা ৩'], [$byPage[3]['title'], $byPage[4]['title'], EbookBookmarks::name($byPage[3])]);
        $this->assertSame(strtotime('2026-01-02T03:04:05+06:00') * 1000, $byPage[3]['at']);
        $this->send(['action' => 'unbookmark', 'bookmark_ids' => [$byPage[4]['id']]])->assertOk();
        $this->assertSame([8, 3], array_column(EbookBookmarks::of($this->row()), 'page'));
    }

    public function test_the_limit_refuses_and_never_drops(): void
    {
        $many = fn (int $from, int $n) => array_map(fn ($i) => ['id' => "m$i", 'page' => $i, 'at' => 1000 + $i], range($from, $from + $n - 1));
        $this->send(['action' => 'bookmark', 'bookmarks' => $many(1, 300)])->assertOk();
        $this->send(['action' => 'bookmark', 'bookmarks' => $many(301, 200)])->assertOk();
        $this->send(['action' => 'bookmark', 'bookmarks' => $many(501, 1)])->assertStatus(422)->assertJsonPath('success', false);
        $list = EbookBookmarks::of($this->row());
        $this->assertSame([500, 'm1'], [count($list), $list[0]['id']]);
        $this->send(['action' => 'bookmark', 'bookmarks' => [['id' => 'm7', 'page' => 7, 'note' => 'হ্যাঁ']]])->assertOk();
    }

    public function test_a_mark_keeps_its_page_and_time(): void
    {
        $mark = ['cfi' => 'epubcfi(/6/4!/4/2,/1:0,/1:9)', 'text' => 'কিছু কথা', 'note' => 'আবার পড়ব', 'color' => '#bae6fd', 'page' => 12, 'at' => 1798468178166];
        $this->send(['action' => 'highlights', 'highlights' => [$mark + ['extra' => 'x']]])->assertOk();
        $this->assertEquals([$mark], $this->row()->highlights_data);
        $this->send(['action' => 'highlights', 'highlights' => [['page' => 0] + $mark]])->assertStatus(422);
        $this->assertCount(1, $this->row()->highlights_data);
    }

    public function test_the_dashboard_lists_them_with_links(): void
    {
        $path = storage_path('app/public/ebooks/bm-test.pdf');
        file_put_contents($path, '%PDF-1.4 ' . str_repeat('x', 300));
        $this->e->update(['file_path' => 'ebooks/bm-test.pdf']);
        $this->send(['action' => 'bookmark', 'bookmarks' => [['id' => 'a', 'page' => 5, 'title' => 'প্রিয় <b>অংশ', 'color' => 'red']]])->assertOk();
        try {
            $this->actingAs($this->u)->get('/my-account?tab=digitalServices')->assertOk()->assertSee('/ebooks/gach/read?bm=a', false)->assertSee('প্রিয় &lt;b&gt;অংশ', false);
            $this->actingAs($this->u)->get('/ebooks/gach/read?bm=a')->assertOk()->assertSee('openMark: "a"', false);
        } finally {
            unlink($path);
        }
    }
}
