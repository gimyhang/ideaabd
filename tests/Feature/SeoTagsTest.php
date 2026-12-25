<?php

namespace Tests\Feature;

use App\Support\SeoTags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTagsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_carries_the_tags_and_keeps_its_name(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match('~<meta name="keywords" content="([^"]*)"~', $html, $keywords);
        $this->assertStringContainsString('ideaabd.com', $keywords[1]);
        $this->assertStringContainsString('বাংলাদেশী প্রকাশনী', $keywords[1]);
        $this->assertStringContainsString('"alternateName"', $html);
        $this->assertStringContainsString('আইডিয়া প্রকাশন', $html);
    }

    public function test_keywords_are_not_repeated_and_other_pages_keep_their_own(): void
    {
        $this->assertSame('Bangla Books', SeoTags::keywords('Bangla Books', false));
        $home = SeoTags::keywords('Bangla Books', true);
        $this->assertSame(1, substr_count(mb_strtolower($home), 'bangla books'));
    }
}
