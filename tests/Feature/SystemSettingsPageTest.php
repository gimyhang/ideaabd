<?php

namespace Tests\Feature;

use App\Models\AdminDashboardSetting;
use App\Models\User;
use App\Support\CartPricing;
use App\Support\SafeSvg;
use App\Support\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Admin → Settings: what is typed is what is stored, wrong input is refused, and nothing is lost on the way. */
class SystemSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $startedAt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startedAt = time();
        Storage::fake('public');
        $this->admin = User::create([
            'name' => 'Settings Admin', 'email' => 'set-admin@example.test', 'phone' => '01710000033',
            'password' => 'x', 'role' => 'admin', 'reg_type' => 'admin', 'reg_status' => 'approved', 'is_active' => true,
        ]);
        $this->actingAs($this->admin);
    }

    /** The picture service also copies into the real public/storage: take this test's own copies away again. */
    protected function tearDown(): void
    {
        foreach (Storage::disk('public')->allFiles() as $file) {
            $copy = public_path('storage/' . $file);
            if (is_file($copy) && filemtime($copy) >= $this->startedAt) {
                @unlink($copy);
            }
        }
        parent::tearDown();
    }

    private function save(array $data): TestResponse
    {
        return $this->postJson(route('admin.system-settings.update'), ['notice_type' => 'info'] + $data);
    }

    private function stored(string $key): mixed
    {
        return AdminDashboardSetting::where('key', $key)->first()?->value;
    }

    private function png(int $w = 40, int $h = 20, int $shade = 0): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, $shade, 90, 200));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('logo.png', ob_get_clean());
    }

    public function test_a_payment_method_can_be_switched_off(): void
    {
        $gateways = fn (string $on) => ['gateways' => ['bkash' => ['enabled' => $on, 'number' => '01711111111'], 'cod' => ['enabled' => $on]]];
        $this->save($gateways('1'))->assertOk();
        $this->assertArrayHasKey('bkash', CartPricing::wallets());

        $this->save($gateways('0'))->assertOk();
        $this->assertFalse($this->stored('payment_gateways')['cod']['enabled']);
        $this->assertArrayNotHasKey('bkash', CartPricing::wallets());

        $this->save(['gateways' => ['bkash' => ['enabled' => '1', 'number' => '']]])->assertJsonValidationErrors('gateways.bkash.number');
    }

    public function test_every_payment_switch_on_the_page_also_sends_off(): void
    {
        $html = $this->get(route('admin.system-settings'))->assertOk()->getContent();
        foreach (['bkash', 'nagad', 'rocket', 'cod', 'bank'] as $key) {
            $this->assertStringContainsString("<input type=\"hidden\" name=\"gateways[$key][enabled]\" value=\"0\">", $html);
        }
    }

    public static function refused(): array
    {
        return [
            'empty delivery fee' => [['delivery_dhaka' => ''], 'delivery_dhaka'],
            'empty free-delivery limit' => [['free_delivery_threshold' => ''], 'free_delivery_threshold'],
            'coupon over 100 percent' => [['coupon_type' => 'percent', 'coupon_discount' => 500], 'coupon_discount'],
            'coupon without a code' => [['coupon_enabled' => 1, 'coupon_code' => ''], 'coupon_code'],
            'coupon of nothing' => [['coupon_enabled' => 1, 'coupon_code' => 'A', 'coupon_discount' => 0], 'coupon_discount'],
            'unknown coupon type' => [['coupon_type' => 'gift'], 'coupon_type'],
            'negative offer' => [['threshold_offer_discount' => -50], 'threshold_offer_discount'],
            'colour that is css' => [['primary_color' => 'red;}body{'], 'primary_color'],
            'unknown sidebar' => [['sidebar_theme' => 'x"onload'], 'sidebar_theme'],
            'no site name' => [['site_name' => ' '], 'site_name'],
            'no helpline' => [['helpline_phone' => ''], 'helpline_phone'],
            'helpline that is words' => [['helpline_phone' => 'call me'], 'helpline_phone'],
            'board member without a name' => [['board_role' => ['উপদেষ্টা'], 'board_name' => ['']], 'board_name.0'],
        ];
    }

    #[DataProvider('refused')]
    public function test_wrong_input_is_refused_and_nothing_is_saved(array $data, string $field): void
    {
        $this->save(['notice_text' => 'must not be stored'] + $data)->assertStatus(422)->assertJsonValidationErrors($field);
        $this->assertNotSame('must not be stored', $this->stored('system_notice')['text'] ?? null);
    }

    public function test_zero_is_a_real_price_and_a_field_that_is_not_sent_keeps_its_value(): void
    {
        $this->save(['delivery_dhaka' => 65, 'coupon_type' => 'fixed', 'coupon_discount' => 150])->assertOk();
        $this->save(['delivery_sub' => 0])->assertOk();

        $shop = $this->stored('ecommerce_settings');
        $this->assertEquals([65, 0, 150], [$shop['delivery_dhaka'], $shop['delivery_sub'], $shop['coupon_discount']]);
        $this->assertSame('fixed', $shop['coupon_type']);
    }

    public function test_board_members_are_saved_shown_and_can_all_be_removed(): void
    {
        $this->save(['board_sent' => 1, 'board_role' => ['উপদেষ্টা', ''], 'board_name' => ['রহিম উদ্দিন', '']])->assertOk();
        $this->assertSame([['role' => 'উপদেষ্টা', 'name' => 'রহিম উদ্দিন']], SiteSetting::editorialBoard());
        $this->get(route('admin.system-settings'))->assertSee('রহিম উদ্দিন');

        $this->save(['board_sent' => 1])->assertOk();
        $this->assertSame([], SiteSetting::editorialBoard());
    }

    public function test_sidebar_and_font_are_saved_and_reach_an_admin_with_a_theme_of_their_own(): void
    {
        $this->admin->reg_data = ['preferences' => ['sidebar_theme' => 'theme-deep-navy', 'theme' => 'light'], 'nid' => 'kept'];
        $this->admin->save();

        $this->save(['sidebar_theme' => 'theme-emerald-forest', 'font_family' => 'Nikosh', 'primary_color' => '#ABC'])
            ->assertOk()->assertJsonPath('theme.sidebar_theme', 'theme-emerald-forest');

        $this->assertSame(['theme-emerald-forest', 'Nikosh', '#aabbcc'], [SiteSetting::sidebarTheme(), SiteSetting::fontFamily(), SiteSetting::primaryColor()]);
        $reg = $this->admin->fresh()->reg_data;
        $this->assertSame(['theme-emerald-forest', 'light', 'kept'], [$reg['preferences']['sidebar_theme'], $reg['preferences']['theme'], $reg['nid']]);
    }

    public function test_a_bad_colour_stored_earlier_never_reaches_the_page(): void
    {
        AdminDashboardSetting::create(['key' => 'theme_settings', 'value' => ['primary_color' => 'red;}body{display:none']]);
        SiteSetting::clearCache();
        $this->assertSame('#0066cc', SiteSetting::primaryColor());
        $this->get(route('admin.system-settings'))->assertOk()->assertDontSee('display:none}', false)->assertDontSee('red;}body');
    }

    public function test_texts_can_be_cleared_and_the_public_pages_follow(): void
    {
        $this->save(['about_page_title' => 'আমাদের গল্প', 'about_quote_text' => '', 'about_statement_p4' => '', 'site_tagline' => '',
            'contact_hero_title' => 'কথা বলুন', 'contact_hero_badge' => 'নতুন ব্যাজ', 'contact_friday_note' => '', 'contact_working_hours' => 'শনিবার – বৃহস্পতিবার: সকাল ১০:৩০ টা – রাত ৮:০০ টা',
            'webzine_hero_title' => 'ওয়েবজিন', 'webzine_hero_badge' => ''])->assertOk();

        $this->assertSame(['', '', '', ''], [SiteSetting::tagline(), SiteSetting::aboutCustomizer()['quote_text'], SiteSetting::contactCustomizer()['friday_note'], SiteSetting::webzineCustomizer()['hero_badge']]);

        auth()->logout();
        $this->get(route('about'))->assertOk()->assertSee('আমাদের গল্প')->assertDontSee('id="sec-children"', false)->assertDontSee('উক্তি কপি')->assertSee('id="sec-journey"', false);
        $this->get(route('contact'))->assertOk()->assertSee('কথা বলুন')->assertSee('নতুন ব্যাজ')->assertSee('সকাল ১০:৩০')->assertSee('const hours = [630,1200]', false)->assertDontSee('<span class="text-slate-400 small">(', false);
        $this->get(route('webzine.index'))->assertOk();
    }

    public function test_only_real_pictures_become_a_logo(): void
    {
        foreach (['site_logo', 'site_login_logo', 'site_favicon', 'banner_1', 'blog_og_banner'] as $field) {
            $this->save([$field => UploadedFile::fake()->createWithContent('logo.txt', 'hello')])->assertJsonValidationErrors($field);
            $this->save([$field => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertJsonValidationErrors($field);
        }
        $this->save(['banner_1' => UploadedFile::fake()->createWithContent('b.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertJsonValidationErrors('banner_1');

        $this->save(['site_login_logo' => $this->png()])->assertOk()->assertJsonPath('reload', true);
        $this->assertStringEndsWith('.webp', $this->stored('site_login_logo'));
        $this->save(['notice_text' => 'x'])->assertOk()->assertJsonPath('reload', false);
    }

    public function test_svg_and_ico_are_accepted_and_the_svg_is_cleaned(): void
    {
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><path d="M0 0"/></a><foreignObject><p>x</p></foreignObject><image href="https://evil.test/x.png"/><path id="keep" fill="url(#g)" d="M0 0h9"/></svg>';
        $this->save(['site_logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg)])->assertOk();
        $path = $this->stored('site_logo');
        $this->assertStringEndsWith('.svg', $path);
        $saved = Storage::disk('public')->get(substr($path, 8));
        $this->assertStringContainsString('id="keep" fill="url(#g)"', $saved);
        foreach (['alert', 'script', 'evil.test', 'foreignObject'] as $bad) {
            $this->assertStringNotContainsString($bad, $saved);
        }
        $this->assertNull(SafeSvg::clean('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'));

        $file = $this->png(16, 16);
        $png = file_get_contents($file->getRealPath());
        $ico = pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 16, 16, 0, 0, 1, 32, strlen($png), 22) . $png;
        $this->save(['site_favicon' => UploadedFile::fake()->createWithContent('favicon.ico', $ico)])->assertOk();
        $this->assertStringEndsWith('.ico', $this->stored('site_favicon'));
        @unlink(public_path($path));
        @unlink(public_path($this->stored('site_favicon')));
    }

    public function test_a_banner_can_be_removed_and_its_file_goes_only_when_it_can_no_longer_be_restored(): void
    {
        $this->save(['banner_1' => $this->png(60, 20, 11)])->assertOk();
        $path = $this->stored('home_banner_1');
        $file = substr($path, 8);
        $this->get(route('admin.system-settings'))->assertSee('name="remove_banner_1"', false);

        $this->save(['remove_banner_1' => 1])->assertOk()->assertJsonPath('reload', true);
        $this->assertNull($this->stored('home_banner_1'));
        Storage::disk('public')->assertExists($file);          // the history can still bring it back

        $id = $this->stored('settings_history')[0]['id'];
        $this->postJson(route('admin.system-settings.restore', $id))->assertOk();
        $this->assertSame($path, $this->stored('home_banner_1'));

        $this->save(['remove_banner_1' => 1])->assertOk();
        for ($i = 0; $i < 16; $i++) {
            $this->save(['notice_text' => "note $i"])->assertOk();
        }
        Storage::disk('public')->assertMissing($file);
    }

    public function test_the_system_tab_gets_its_health_list_and_history(): void
    {
        $this->save(['notice_text' => 'Hello readers'])->assertOk();
        $this->getJson(route('admin.system-settings.health'))->assertOk()->assertJsonFragment(['label' => 'ডেটাবেজ']);
        $items = $this->getJson(route('admin.system-settings.history'))->assertOk()->json('items');
        $this->assertCount(1, $items);
        $this->assertSame('Settings Admin', $items[0]['by']);
        $this->assertStringNotContainsString('ago', $items[0]['ago']);
    }

    public function test_switched_off_slides_are_kept_by_the_editor(): void
    {
        AdminDashboardSetting::create(['key' => 'home_hero_slides', 'value' => [['id' => '1', 'title' => 'On', 'is_active' => true], ['id' => '2', 'title' => 'Sleeping slide', 'is_active' => false]]]);
        SiteSetting::clearCache();
        $this->assertCount(1, SiteSetting::heroSlides());
        $this->get(route('admin.system-settings'))->assertSee('Sleeping slide');
    }

    public function test_a_change_made_within_the_same_second_is_noticed(): void
    {
        $this->travelTo(now()->startOfSecond());
        $version = $this->save(['notice_text' => 'one'])->json('version');
        $this->save(['notice_text' => 'two', '_version' => $version])->assertOk();
        $this->save(['notice_text' => 'three', '_version' => $version])->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame('two', $this->stored('system_notice')['text']);
        $this->save(['notice_text' => 'three', '_version' => $version, 'force' => 1])->assertOk();
    }

    public function test_saving_does_not_wipe_other_peoples_login_codes(): void
    {
        Cache::put('login_otp_77', '123456', 600);
        $this->save(['site_name' => 'নতুন নাম'])->assertOk();
        $this->assertSame('123456', Cache::get('login_otp_77'));
        $this->assertSame('নতুন নাম', SiteSetting::name());
    }

    public function test_every_label_belongs_to_a_field(): void
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->get(route('admin.system-settings'))->getContent());
        $x = new \DOMXPath($dom);
        $form = '//form[@id="systemSettingsForm"]';
        $this->assertGreaterThan(100, $x->query("$form//label")->length);
        foreach ($x->query("$form//label") as $label) {
            $for = $label->getAttribute('for');
            $n = $for !== '' ? $x->query("//*[@id='$for']")->length : $x->query('.//input', $label)->length;
            $this->assertSame(1, $n, 'label: ' . trim($label->textContent) . " for=$for");
        }
        foreach ($x->query("$form//input[not(@type='hidden')] | $form//select | $form//textarea") as $field) {
            $named = $field->getAttribute('aria-label') !== '' || $x->query("//label[@for='" . $field->getAttribute('id') . "']")->length || $x->query('ancestor::label', $field)->length;
            $this->assertTrue($field->getAttribute('id') !== '' && $named || $field->getAttribute('aria-label') !== '' || $x->query('ancestor::label', $field)->length > 0, 'field without a name: ' . $field->getAttribute('name') . ' #' . $field->getAttribute('id'));
        }
    }

    public function test_the_page_as_shown_can_be_saved_as_it_is(): void
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->get(route('admin.system-settings'))->getContent());
        $x = new \DOMXPath($dom);
        $pairs = [];
        foreach ($x->query('//form[@id="systemSettingsForm"]//*[@name]') as $el) {
            $type = $el->getAttribute('type');
            if ($type === 'file' || in_array($el->getAttribute('name'), ['_token', 'header_menu_items', 'home_hero_slides'], true) || (in_array($type, ['checkbox', 'radio'], true) && ! $el->hasAttribute('checked'))) {
                continue;
            }
            $value = $el->getAttribute('value');
            if ($el->nodeName === 'textarea') {
                $value = $el->textContent;
            } elseif ($el->nodeName === 'select') {
                $o = $x->query('.//option[@selected]', $el)->item(0) ?? $x->query('.//option', $el)->item(0);
                $value = $o->getAttribute('value');
            }
            $pairs[] = urlencode($el->getAttribute('name')) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $data);
        $this->postJson(route('admin.system-settings.update'), $data)->assertOk();
    }
}
