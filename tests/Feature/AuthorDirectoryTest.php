<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Author\Models\Author;
use Tests\TestCase;

class AuthorDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function author(string $name, array $extra = []): Author
    {
        return Author::create($extra + ['name' => $name, 'is_active' => true]);
    }

    public function test_the_public_json_never_carries_the_linked_account(): void
    {
        $user = User::create(['name' => 'ক', 'email' => 'secret@example.test', 'phone' => '01799999999', 'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => 'author', 'is_active' => true]);
        $this->author('রবীন্দ্রনাথ ঠাকুর', ['user_id' => $user->id]);

        foreach ([['X-Requested-With' => 'XMLHttpRequest'], ['Accept' => 'application/json']] as $headers) {
            $response = $this->get('/authors', $headers)->assertOk()->assertJsonPath('data.0.name', 'রবীন্দ্রনাথ ঠাকুর');
            foreach (['secret@example.test', '01799999999', 'user_id', 'affiliate_balance', 'mod_status'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        // the model itself hides the account wherever else it is turned into JSON
        $this->assertStringNotContainsString('secret@example.test', Author::with('user')->first()->toJson());
    }

    public function test_search_sort_paging_and_what_search_engines_see(): void
    {
        $this->author('রবীন্দ্রনাথ ঠাকুর', ['slug' => 'rbindrnath-thakur']);
        $this->author('ড. বেগম জাহান আরা', ['is_verified' => true]);
        $this->author('Alpha Writer');
        for ($i = 1; $i <= 17; $i++) {
            $this->author("লেখক নম্বর {$i}");
        }

        $this->get('/authors?q=rabindranath')->assertOk()->assertSee('রবীন্দ্রনাথ ঠাকুর')->assertDontSee('Alpha Writer');
        $this->assertSame('রঠা', Author::where('slug', 'rbindrnath-thakur')->first()->initials);
        $this->assertSame('বেজা', Author::where('is_verified', true)->first()->initials);

        $names = collect($this->get('/authors?sort=name_asc&per_page=48', ['Accept' => 'application/json'])->json('data'))->pluck('name');
        $this->assertSame('Alpha Writer', $names->last(), 'Bangla names come first');

        $html = $this->get('/authors?page=2')->assertOk()->getContent();
        $this->assertStringContainsString('/authors?page=2">', $html);
        $this->assertStringContainsString('"ItemList"', $html);
        $this->get('/authors?page=999')->assertRedirect();
        $this->get('/authors?q=zzzzqqq')->assertOk()->assertSee('content="noindex', false);
        $this->get('/authors?filter=verified')->assertOk()->assertSee('content="index', false)->assertDontSee('Alpha Writer</a>', false);
    }
}
