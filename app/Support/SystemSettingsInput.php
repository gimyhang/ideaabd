<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** What Admin → Settings accepts, in one place: the rules, the names shown in messages, and the checks that need more than one field. */
class SystemSettingsInput
{
    public const HEX = '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i';

    public const SIDEBARS = ['theme-deep-navy', 'theme-midnight-slate', 'theme-emerald-forest', 'theme-royal-purple', 'theme-crimson-night', 'theme-minimal-light'];

    public const FONTS = ['Hind Siliguri', 'Kalpurush', 'Nikosh', 'Inter'];

    /** Payment methods edited on this page. */
    public const GATEWAYS = ['bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'cod' => 'ক্যাশ অন ডেলিভারি', 'bank' => 'ব্যাংক'];

    private const PHONE = 'regex:/^[0-9০-৯+\-–\s(),\/.]{6,60}$/u';

    /** A field left out of the request keeps its stored value ("sometimes"); a field sent empty is refused. */
    public static function rules(): array
    {
        $money = ['sometimes', 'required', 'numeric', 'min:0', 'max:1000000'];
        $phone = ['sometimes', 'required', 'string', 'max:60', self::PHONE];
        $color = ['sometimes', 'required', 'string', 'regex:' . self::HEX];

        return [
            'site_name'       => 'sometimes|required|string|max:100',
            'site_tagline'    => 'nullable|string|max:200',
            'show_designer_credit' => 'nullable|boolean',
            'designer_author_id'   => 'nullable|integer',
            'designer_name'        => 'nullable|string|max:100',
            'designer_slug'        => 'nullable|string|max:150',
            'designer_url'         => 'nullable|string|max:255',
            'notice_text'     => 'nullable|string|max:500',
            'notice_active'   => 'nullable|boolean',
            'notice_type'     => 'required|in:info,warning,success,danger',

            'site_logo'       => ['nullable', 'file', 'max:3072', self::picture(svg: true)],
            'site_login_logo' => ['nullable', 'file', 'max:3072', self::picture(svg: true)],
            'site_favicon'    => ['nullable', 'file', 'max:1024', self::picture(svg: true, ico: true)],
            'banner_1'        => ['nullable', 'file', 'max:3072', self::picture()],
            'banner_2'        => ['nullable', 'file', 'max:3072', self::picture()],
            'blog_og_banner'  => ['nullable', 'file', 'max:4096', self::picture()],

            'delivery_dhaka'  => $money,
            'delivery_sub'    => $money,
            'delivery_outside'=> $money,
            'gift_wrap_fee'   => $money,
            'free_delivery_threshold' => $money,

            'coupon_enabled'     => 'nullable|boolean',
            'coupon_code'        => ['nullable', 'required_if_accepted:coupon_enabled', 'string', 'max:40', 'regex:/^\S+$/u'],
            'coupon_type'        => 'nullable|in:percent,fixed',
            'coupon_discount'    => $money,
            'coupon_min_order'   => $money,
            'coupon_description' => 'nullable|string|max:200',
            'threshold_offer_enabled'  => 'nullable|boolean',
            'threshold_offer_type'     => 'nullable|in:free_delivery,flat_discount,percent_discount',
            'threshold_offer_amount'   => $money,
            'threshold_offer_discount' => $money,
            'threshold_offer_title'    => 'nullable|string|max:200',

            'order_alert_phone'  => ['nullable', 'string', 'max:20', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'order_alert_emails' => 'nullable|string|max:500',
            'helpline_phone'  => $phone,
            'contact_phone'   => $phone,
            'whatsapp_number' => $phone,
            'contact_whatsapp'=> $phone,
            'helpline_email'  => 'sometimes|required|email|max:100',
            'contact_email'   => 'sometimes|required|email|max:100',
            'contact_address' => 'sometimes|required|string|max:300',
            'contact_dept_editorial' => 'nullable|email|max:100',
            'contact_dept_accounts'  => 'nullable|email|max:100',
            'contact_dept_wholesale' => ['nullable', 'string', 'max:60', self::PHONE],
            'contact_map_url'        => ['nullable', 'string', 'max:1000', 'regex:~^https?://~i'],

            'about_page_title'   => 'sometimes|required|string|max:250',
            'contact_hero_title' => 'sometimes|required|string|max:250',
            'webzine_hero_title' => 'sometimes|required|string|max:250',

            'primary_color'   => $color,
            'secondary_color' => $color,
            'default_mode'    => 'nullable|in:light,dark,auto',
            'sidebar_theme'   => ['nullable', Rule::in(self::SIDEBARS)],
            'font_family'     => ['nullable', Rule::in(self::FONTS)],

            'editorial_publisher' => 'sometimes|required|string|max:120',
            'editorial_editor'    => 'sometimes|required|string|max:120',
            'board_role'      => 'nullable|array|max:30',
            'board_name'      => 'nullable|array|max:30',
            'board_role.*'    => 'nullable|string|max:80',
            'board_name.*'    => 'nullable|string|max:120',

            'gateways'            => 'nullable|array',
            'gateways.*.enabled'  => 'nullable|boolean',
            'gateways.*.number'   => 'nullable|string|max:60',

            'maintenance_mode'=> 'nullable|boolean',
            'maintenance_reason' => 'nullable|string|max:300',
            'ideapatra_section_badge' => 'nullable|string|max:150',
            'ideapatra_section_title' => 'nullable|string|max:250',
            'ideapatra_section_subtitle' => 'nullable|string|max:500',
            'terms_badge'     => 'nullable|string|max:200',
            'terms_title'     => 'nullable|string|max:250',
            'terms_subtitle'  => 'nullable|string|max:1000',
            'terms_version'   => 'nullable|string|max:100',
            'terms_return_days' => 'nullable|integer|min:1|max:90',
            'terms_refund_timeline' => 'nullable|string|max:100',
            'terms_return_conditions' => 'nullable|string|max:5000',
            'terms_return_excluded' => 'nullable|string|max:5000',
            'terms_shipping_note' => 'nullable|string|max:3000',
            'terms_ebook_drm_note' => 'nullable|string|max:3000',
            'terms_author_royalty_note' => 'nullable|string|max:3000',
            'terms_custom_notice' => 'nullable|string|max:5000',
        ];
    }

    public static function messages(): array
    {
        $free = ':attribute খালি রাখা যাবে না। ফ্রি করতে চাইলে 0 লিখুন।';

        return [
            'required'              => ':attribute খালি রাখা যাবে না।',
            'required_if_accepted'  => 'কুপন চালু থাকলে :attribute দিতে হবে।',
            'delivery_dhaka.required'   => $free,
            'delivery_sub.required'     => $free,
            'delivery_outside.required' => $free,
            'gift_wrap_fee.required'    => $free,
            'free_delivery_threshold.required' => ':attribute খালি রাখা যাবে না। 0 দিলে সব অর্ডারে ডেলিভারি ফ্রি হবে।',
            'min'                   => ':attribute 0-এর কম হতে পারে না।',
            'terms_return_days.min' => ':attribute অন্তত 1 দিন হতে হবে।',
            'coupon_code.regex'     => 'কুপন কোডের মাঝে ফাঁকা জায়গা রাখা যাবে না।',
            'primary_color.regex'   => ':attribute #0066cc-এর মতো করে লিখুন।',
            'secondary_color.regex' => ':attribute #0099ff-এর মতো করে লিখুন।',
            'contact_map_url.regex' => 'ম্যাপের লিংক https:// দিয়ে শুরু হতে হবে।',
            'helpline_phone.regex'  => ':attribute ঠিক নয়।',
            'contact_phone.regex'   => ':attribute ঠিক নয়।',
            'whatsapp_number.regex' => ':attribute ঠিক নয়।',
            'contact_whatsapp.regex'=> ':attribute ঠিক নয়।',
            'contact_dept_wholesale.regex' => ':attribute ঠিক নয়।',
        ];
    }

    public static function attributes(): array
    {
        return [
            'site_name' => 'সাইটের নাম', 'site_tagline' => 'ট্যাগলাইন', 'notice_text' => 'নোটিশের লেখা', 'notice_type' => 'নোটিশের ধরন',
            'site_logo' => 'লোগো', 'site_login_logo' => 'লগইন পাতার লোগো', 'site_favicon' => 'ফেভিকন', 'banner_1' => 'ব্যানার ১', 'banner_2' => 'ব্যানার ২', 'blog_og_banner' => 'শেয়ারের ছবি',
            'delivery_dhaka' => 'ঢাকার ডেলিভারি চার্জ', 'delivery_sub' => 'ঢাকার আশপাশের ডেলিভারি চার্জ', 'delivery_outside' => 'ঢাকার বাইরের ডেলিভারি চার্জ',
            'gift_wrap_fee' => 'গিফট র‍্যাপের খরচ', 'free_delivery_threshold' => 'ফ্রি ডেলিভারির সীমা',
            'coupon_code' => 'কুপন কোড', 'coupon_type' => 'কুপনের ধরন', 'coupon_discount' => 'কুপনের ছাড়', 'coupon_min_order' => 'কুপনের সর্বনিম্ন অর্ডার', 'coupon_description' => 'কুপনের বিবরণ',
            'threshold_offer_type' => 'অফারের ধরন', 'threshold_offer_amount' => 'অফারের অর্ডার-সীমা', 'threshold_offer_discount' => 'অফারের ছাড়', 'threshold_offer_title' => 'অফারের শিরোনাম',
            'helpline_phone' => 'হেল্পলাইন নম্বর', 'contact_phone' => 'হেল্পলাইন নম্বর', 'whatsapp_number' => 'হোয়াটসঅ্যাপ নম্বর', 'contact_whatsapp' => 'হোয়াটসঅ্যাপ নম্বর',
            'order_alert_phone' => 'নতুন অর্ডারের এসএমএস নম্বর', 'order_alert_emails' => 'নতুন অর্ডারের ই-মেইল', 'helpline_email' => 'ইমেইল', 'contact_email' => 'ইমেইল', 'contact_address' => 'ঠিকানা', 'contact_map_url' => 'ম্যাপের লিংক',
            'contact_dept_editorial' => 'সম্পাদকীয় বিভাগের ইমেইল', 'contact_dept_accounts' => 'হিসাব বিভাগের ইমেইল', 'contact_dept_wholesale' => 'বিক্রয় বিভাগের নম্বর',
            'about_page_title' => '"আমাদের সম্পর্কে" পাতার শিরোনাম', 'contact_hero_title' => 'যোগাযোগ পাতার শিরোনাম', 'webzine_hero_title' => 'ওয়েবজিন পাতার শিরোনাম',
            'primary_color' => 'প্রধান রং', 'secondary_color' => 'দ্বিতীয় রং', 'default_mode' => 'মোড', 'sidebar_theme' => 'সাইডবারের রং', 'font_family' => 'ফন্ট',
            'editorial_publisher' => 'প্রকাশকের নাম', 'editorial_editor' => 'সম্পাদকের নাম', 'board_role.*' => 'সদস্যের পদ', 'board_name.*' => 'সদস্যের নাম',
            'gateways.*.number' => 'পেমেন্ট নম্বর', 'maintenance_reason' => 'মেইনটেন্যান্সের বার্তা', 'terms_return_days' => 'রিটার্নের দিন',
        ];
    }

    /** Checks that depend on more than one field. */
    public static function after(Validator $v): void
    {
        $d = $v->getData();
        $on = fn (string $key) => filter_var(data_get($d, $key), FILTER_VALIDATE_BOOLEAN);
        $num = fn (string $key) => is_numeric($d[$key] ?? null) ? (float) $d[$key] : null;

        if (($d['coupon_type'] ?? 'percent') !== 'fixed' && $num('coupon_discount') > 100) {
            $v->errors()->add('coupon_discount', 'কুপনের ছাড় 100 শতাংশের বেশি হতে পারে না।');
        }
        if ($on('coupon_enabled') && $num('coupon_discount') === 0.0) {
            $v->errors()->add('coupon_discount', 'কুপন চালু থাকলে ছাড় 0-এর বেশি দিতে হবে।');
        }
        if (($d['threshold_offer_type'] ?? '') === 'percent_discount' && $num('threshold_offer_discount') > 100) {
            $v->errors()->add('threshold_offer_discount', 'অফারের ছাড় 100 শতাংশের বেশি হতে পারে না।');
        }

        foreach ((array) ($d['board_role'] ?? []) as $i => $role) {
            $name = trim((string) data_get($d, "board_name.$i"));
            if ((trim((string) $role) === '') !== ($name === '')) {
                $v->errors()->add($name === '' ? "board_name.$i" : "board_role.$i", 'সম্পাদনা পর্ষদের প্রতি সদস্যের পদ ও নাম দুটোই দিন।');
            }
        }

        $gateways = (array) ($d['gateways'] ?? []);
        foreach (['bkash', 'nagad', 'rocket'] as $key) {
            $number = trim((string) data_get($gateways, "$key.number"));
            $sent = isset($gateways[$key]) && array_key_exists('number', (array) $gateways[$key]);
            if ($sent && $on("gateways.$key.enabled") && ! preg_match(substr(self::PHONE, 6), $number)) {
                $v->errors()->add("gateways.$key.number", self::GATEWAYS[$key] . ' চালু থাকলে সঠিক নম্বর দিতে হবে।');
            }
        }
        if ($on('gateways.bank.enabled') && array_key_exists('account_no', (array) $gateways['bank']) && trim((string) $gateways['bank']['account_no']) === '') {
            $v->errors()->add('gateways.bank.account_no', 'ব্যাংক চালু থাকলে অ্যাকাউন্ট নম্বর দিতে হবে।');
        }
    }

    /** Really a picture of an accepted kind, judged by its content and not by its name. */
    private static function picture(bool $svg = false, bool $ico = false): \Closure
    {
        return function (string $attribute, mixed $file, \Closure $fail) use ($svg, $ico) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                $fail(':attribute আপলোড হয়নি। আবার চেষ্টা করুন।');

                return;
            }
            $kind = self::pictureKind($file);
            $allowed = array_merge(['jpg', 'png', 'webp'], $svg ? ['svg'] : [], $ico ? ['ico'] : []);
            if (! in_array($kind, $allowed, true)) {
                $fail(':attribute হিসেবে শুধু ' . strtoupper(implode(', ', $allowed)) . ' ছবি দেওয়া যাবে।');
            } elseif ($kind === 'svg' && SafeSvg::clean((string) file_get_contents($file->getRealPath())) === null) {
                $fail('এই SVG ফাইলটি পড়া যাচ্ছে না বা নিরাপদ নয়। PNG দিয়ে চেষ্টা করুন।');
            }
        };
    }

    /** jpg | png | webp | ico | svg, or null for anything else. */
    public static function pictureKind(UploadedFile $file): ?string
    {
        $path = (string) $file->getRealPath();
        $info = @getimagesize($path);
        if ($info !== false) {
            return [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_ICO => 'ico'][$info[2]] ?? null;
        }
        $head = ltrim((string) file_get_contents($path, false, null, 0, 4096), "\xEF\xBB\xBF \t\r\n");

        return strtolower((string) $file->getClientOriginalExtension()) === 'svg' && preg_match('/^<(\?xml|!--|!DOCTYPE|svg)/i', $head) ? 'svg' : null;
    }

    /** #abc → #aabbcc (the colour picker needs six digits); anything that is not a colour → the default. */
    public static function color(mixed $value, string $default): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';
        if (! preg_match(self::HEX, $value)) {
            return $default;
        }

        return strlen($value) === 4 ? '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3] : $value;
    }
}
