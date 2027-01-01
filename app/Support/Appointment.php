<?php

namespace App\Support;

use App\Models\AppointmentLetter;
use App\Models\SellerPayPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The appointment letter of a sales representative: what it starts with, and how the wording is filled in. Each line
 * of the wording is one point, written as "heading: sentence". What happens to a letter is in App\Services\AppointmentFlow.
 */
class Appointment
{
    /** for a book fair, or for selling all year */
    public const KINDS = ['fair' => 'বইমেলার জন্য', 'regular' => 'সারা বছরের বিক্রয়'];

    public const TIMINGS = ['end' => 'মেয়াদ শেষে এককালীন', 'two' => 'দুই কিস্তিতে', 'monthly' => 'প্রতি মাসে'];

    public const SALUTATIONS = ['জনাব', 'জনাবা', 'প্রিয় প্রার্থী'];

    /** the longest an appointment can run, in days */
    public const LONGEST = ['fair' => 120, 'regular' => 366];

    /** the parts of a letter that are wording, and can be kept as the default for the next letters */
    public const WORDING = ['clauses' => 'নিয়োগপত্রের শর্ত', 'duties' => 'দায়িত্বসমূহ', 'terms' => 'বিস্তারিত শর্তাবলি'];

    public const PLACEHOLDERS = ['{সাল}', '{প্রকাশনী}', '{শুরু}', '{শেষ}', '{দিন}', '{পারিশ্রমিক}', '{মিনিট}', '{মেলা}'];

    /** without these the paper would not say what was agreed */
    private const NEEDED = ['{পারিশ্রমিক}' => 'সম্মানী', '{শুরু}' => 'শুরুর তারিখ', '{শেষ}' => 'শেষের তারিখ'];

    /** the way of an appointment, the same words wherever it is shown */
    public const STEPS = ['তথ্য পূরণ', 'প্রার্থীকে পাঠানো', 'প্রার্থীর স্বাক্ষর', 'কর্তৃপক্ষের স্বাক্ষর', 'নিয়োগ চূড়ান্ত'];

    public const OWN_STEPS = ['পত্র পেয়েছেন', 'আপনার স্বাক্ষর', 'কর্তৃপক্ষের অনুমোদন', 'নিয়োগ চূড়ান্ত'];

    /** the printed sentences around the wording. Letters written on an earlier form keep that form's sentences. */
    public const FORM = '3';

    /** kept in the letter by the site itself, not written in the form */
    public const OWN_NOTES = ['form', 'org_address', 'org_phone', 'org_email', 'org_logo', 'papers'];

    /** what each field is called, on the form, in messages and in the list of changes */
    public const FIELDS = [
        'kind' => 'নিয়োগের ধরন', 'event' => 'মেলার নাম', 'year' => 'সাল', 'publisher' => 'প্রকাশনীর নাম', 'letter_date' => 'পত্রের তারিখ',
        'name' => 'প্রার্থীর নাম', 'father' => 'পিতার নাম', 'mother' => 'মাতার নাম', 'address' => 'ঠিকানা', 'phone' => 'মোবাইল', 'salutation' => 'সম্বোধন',
        'start_date' => 'শুরুর তারিখ', 'end_date' => 'শেষের তারিখ', 'salary' => 'সম্মানী', 'timing' => 'সম্মানী দেওয়ার সময়',
        'pay1_date' => 'প্রথম কিস্তির তারিখ', 'pay1_amount' => 'প্রথম কিস্তির টাকা', 'pay2_date' => 'শেষ কিস্তির তারিখ',
        'commission_percent' => 'কমিশনের হার', 'commission_base' => 'কমিশনের ভিত্তি', 'monthly_target' => 'মাসিক টার্গেট', 'target_rule' => 'টার্গেটের নিয়ম',
        'target_bonus' => 'টার্গেট বোনাস', 'team_target' => 'সবার মিলে টার্গেট', 'target' => 'কমিশনের বাড়তি শর্ত', 'allowance_daily' => 'দৈনিক ভাতা', 'allowance' => 'অন্য সুবিধা',
        'arrive_minutes' => 'উপস্থিতির সময় (মিনিট)', 'signatory' => 'স্বাক্ষরকারীর নাম', 'signatory_title' => 'স্বাক্ষরকারীর পদবি',
        'clauses' => 'নিয়োগপত্রের শর্ত', 'duties' => 'দায়িত্বসমূহ', 'terms' => 'বিস্তারিত শর্তাবলি',
    ];

    private const BLANK = '__________';

    private const CLAUSES = <<<'TXT'
মেয়াদ: এই নিয়োগ {শুরু} থেকে {শেষ} পর্যন্ত (মোট {দিন} দিন) কার্যকর থাকবে এবং মেয়াদ শেষে আপনা-আপনি শেষ হবে। মেলা বর্ধিত হলে কর্তৃপক্ষের সিদ্ধান্ত অনুযায়ী মেয়াদ বাড়তে পারে।
সম্মানী ও ভাতা: {পারিশ্রমিক}
উপস্থিতি ও ছুটি: প্রতিদিন মেলা শুরু হওয়ার অন্তত {মিনিট} মিনিট পূর্বে স্টলে উপস্থিত থাকতে হবে এবং মেলা শেষ হওয়া পর্যন্ত দায়িত্ব পালন করতে হবে। মেলা চলাকালীন সাপ্তাহিক বা ব্যক্তিগত ছুটি নেই; অসুস্থতা বা জরুরি প্রয়োজনে আগে অনুমতি নিতে হবে। অনুপস্থিত দিনের সম্মানী আনুপাতিক হারে কর্তন করা হবে।
নীতিমালা ও শৃঙ্খলা: বাংলা একাডেমি ও প্রকাশনী কর্তৃপক্ষ কর্তৃক নির্ধারিত বইমেলার সকল নীতিমালা কঠোরভাবে অনুসরণ করতে হবে।
দায়বদ্ধতা: বই, নগদ টাকা ও স্টলের সম্পদের নিরাপত্তা নিশ্চিত করতে হবে। হিসাবের গরমিল বা অবহেলার কারণে ক্ষতি হলে তার দায় আপনাকে বহন করতে হবে; প্রয়োজনে সম্মানী থেকে সমন্বয় করা হবে।
অব্যাহতি: শৃঙ্খলা ভঙ্গ, অসদাচরণ বা অসততার প্রমাণ পাওয়া গেলে কর্তৃপক্ষ পূর্ব নোটিশ ছাড়াই এই নিয়োগ বাতিল করতে পারবেন।
TXT;

    private const DUTIES = <<<'TXT'
বই বিক্রয় ও ক্রেতা সেবা: স্টলে আসা পাঠক ও ক্রেতাদের সাথে হাসিমুখে ও বিনয়ের সাথে কথা বলা, তাদের পছন্দের বই খুঁজে দেওয়া এবং বইয়ের বিষয়বস্তু সম্পর্কে সংক্ষেপে ধারণা দেওয়া।
স্টল ও বই সাজানো: প্রতিদিন মেলা শুরুর আগে বইগুলো নির্দিষ্ট ক্যাটাগরি ও লেখক অনুযায়ী সুন্দরভাবে সাজিয়ে রাখা এবং স্টলের পরিচ্ছন্নতা বজায় রাখা।
হিসাবরক্ষণ: প্রতিটি বিক্রির হিসাব (মেমো বা ডিজিটাল এন্ট্রি) সঠিকভাবে রাখা এবং দিনশেষে নগদ টাকা, বিকাশ/নগদ/কার্ড পেমেন্টের হিসাব স্টল ইনচার্জের কাছে বুঝিয়ে দেওয়া।
স্টক পর্যবেক্ষণ: কোন বইয়ের কপি শেষ হয়ে যাচ্ছে বা কম আছে, তা স্টল ইনচার্জ বা গুদামে তাৎক্ষণিকভাবে জানানো যাতে দ্রুত নতুন কপি আনা যায়।
নিরাপত্তা ও সতর্কতা: বই চুরি বা ক্ষতিগ্রস্ত হওয়া রোধে সতর্ক থাকা এবং স্টলে ভিড়ের সময় শৃঙ্খলা বজায় রাখা।
প্রচারণা ও লেখক সমন্বয়: নতুন বই ও ছাড়ের (ডিসকাউন্ট) তথ্য ক্রেতাদের জানানো এবং স্টলে লেখকদের অটোগ্রাফ সেশন বা আড্ডার সময় শৃঙ্খলা বজায় রাখতে সহায়তা করা।
TXT;

    private const TERMS = <<<'TXT'
নিয়োগের ধরন: নিয়োগটি সম্পূর্ণ অস্থায়ী এবং কেবল {মেলা}-এর জন্য প্রযোজ্য।
স্টলের আচরণবিধি: স্টলের ভেতরে ধূমপান, অশোভন আচরণ, বা অননুমোদিত কোনো পণ্য/বই বিক্রি সম্পূর্ণ নিষিদ্ধ।
পরিচয়পত্র: মেলায় দায়িত্ব পালনের সময় দেওয়া পরিচয়পত্র সর্বদা গলায় ঝুলিয়ে রাখতে হবে এবং মেয়াদ শেষে ফেরত দিতে হবে।
TXT;

    private const REGULAR_CLAUSES = <<<'TXT'
মেয়াদ: এই নিয়োগ {শুরু} থেকে {শেষ} পর্যন্ত (মোট {দিন} দিন) কার্যকর থাকবে। কর্তৃপক্ষের সিদ্ধান্ত অনুযায়ী মেয়াদ বাড়তে পারে।
সম্মানী ও ভাতা: {পারিশ্রমিক}
উপস্থিতি ও ছুটি: কর্তৃপক্ষের নির্ধারিত দিন ও সময়ে দায়িত্ব পালন করতে হবে। ছুটির প্রয়োজন হলে আগে অনুমতি নিতে হবে। অনুমতি ছাড়া অনুপস্থিত দিনের সম্মানী আনুপাতিক হারে কর্তন করা হবে।
নীতিমালা ও শৃঙ্খলা: {প্রকাশনী}-এর নির্ধারিত সকল নিয়ম ও মূল্যতালিকা অনুসরণ করতে হবে।
দায়বদ্ধতা: আপনার কাছে দেওয়া বই, নগদ টাকা ও অন্যান্য সম্পদের নিরাপত্তা নিশ্চিত করতে হবে। হিসাবের গরমিল বা অবহেলার কারণে ক্ষতি হলে তার দায় আপনাকে বহন করতে হবে; প্রয়োজনে সম্মানী থেকে সমন্বয় করা হবে।
অব্যাহতি: শৃঙ্খলা ভঙ্গ, অসদাচরণ বা অসততার প্রমাণ পাওয়া গেলে কর্তৃপক্ষ পূর্ব নোটিশ ছাড়াই এই নিয়োগ বাতিল করতে পারবেন।
TXT;

    private const REGULAR_DUTIES = <<<'TXT'
বই বিক্রয় ও ক্রেতা সেবা: ক্রেতা, দোকান ও প্রতিষ্ঠানের সাথে বিনয়ের সাথে যোগাযোগ রাখা, তাদের প্রয়োজনের বই খুঁজে দেওয়া এবং অর্ডার নেওয়া।
হিসাবরক্ষণ: প্রতিটি বিক্রি ও আদায়ের হিসাব সেলার ড্যাশবোর্ডে সঠিকভাবে লেখা এবং আদায় করা টাকা সময়মতো অফিসে জমা দেওয়া।
স্টক পর্যবেক্ষণ: নিজের কাছে থাকা বইয়ের হিসাব রাখা এবং কোনো বই শেষের দিকে এলে অফিসকে জানানো।
প্রচারণা: নতুন বই ও ছাড়ের (ডিসকাউন্ট) তথ্য ক্রেতাদের জানানো।
TXT;

    private const REGULAR_TERMS = <<<'TXT'
নিয়োগের ধরন: নিয়োগটি নির্দিষ্ট মেয়াদের জন্য; মেয়াদ শেষে উভয় পক্ষের সম্মতিতে নতুন পত্র দেওয়া যেতে পারে।
আচরণবিধি: প্রতিষ্ঠানের নামে অননুমোদিত কোনো পণ্য/বই বিক্রি বা অনুমোদিত ছাড়ের বেশি ছাড় দেওয়া নিষিদ্ধ।
পরিচয়পত্র: দায়িত্ব পালনের সময় প্রতিষ্ঠানের দেওয়া পরিচয়পত্র সাথে রাখতে হবে এবং মেয়াদ শেষে ফেরত দিতে হবে।
TXT;

    /** The site's wording before form 3 (sha1). A default kept unchanged from then is no choice of the office: the new text takes its place. */
    private const EARLIER = ['clauses' => 'ad0e9d40cbe8b9ba1cbbc69f7014221140393fd1', 'duties' => 'f6542676ceb5a3959ef2213da03ddad1a7b8aded', 'terms' => 'c09c684abe5fc9d68f8b69d733838d4e84c32a4d'];

    /** A sales representative (or a seller who has not said which kind): a shop or company is not an employee. */
    public static function appliesTo(User $user): bool
    {
        return AccountRole::has($user, 'seller') && !self::isShop($user);
    }

    public static function isShop(User $user): bool
    {
        return SellerProfile::type(is_array($user->reg_data) ? $user->reg_data : []) === 'business';
    }

    /** The saved letter, or a new one filled from the representative's own records. */
    public static function dataFor(User $user): array
    {
        $saved = AppointmentLetter::where('user_id', $user->id)->first()?->data;

        return $saved === null ? self::fresh($user) + ['form' => self::FORM] : self::whole($saved, $user);
    }

    /** A stored letter with every field of the form present. Which form it was written on is not changed by that. */
    public static function whole(array $data, User $user): array
    {
        if (self::form($data) < 3 && filled($data['guardian'] ?? null)) {
            // the earlier forms had one box for both parents
            [$father, $mother] = array_pad(array_map('trim', explode('/', (string) $data['guardian'], 2)), 2, '');
            $data += ['father' => $father, 'mother' => $mother];
        }

        return $data + self::fresh($user);
    }

    /** What a new letter of this kind starts with. */
    public static function defaultWording(string $kind = 'fair'): array
    {
        $kept = AppointmentLetter::shared()?->data ?? [];
        $kept = $kind === 'regular' ? (array) ($kept['regular'] ?? []) : array_intersect_key($kept, self::WORDING);
        $kept = array_filter($kept, fn ($text, $key) => is_string($text) && trim($text) !== ''
            && sha1(trim(str_replace("\r\n", "\n", $text))) !== (self::EARLIER[$key] ?? ''), ARRAY_FILTER_USE_BOTH);

        return $kept + self::siteWording($kind);
    }

    /** The wording the site came with, whatever has been kept as the default since. */
    public static function siteWording(string $kind = 'fair'): array
    {
        return $kind === 'regular'
            ? ['clauses' => self::REGULAR_CLAUSES, 'duties' => self::REGULAR_DUTIES, 'terms' => self::REGULAR_TERMS]
            : ['clauses' => self::CLAUSES, 'duties' => self::DUTIES, 'terms' => self::TERMS];
    }

    /** "নিয়োগ-২০২৭-০০৪০২", and "/সং-২" from the second text of the letter on */
    public static function reference(User $user, array $data, ?int $revision = 1): string
    {
        return 'নিয়োগ-' . Bn::digits($data['year'] ?? '') . '-' . Bn::digits(str_pad((string) $user->id, 5, '0', STR_PAD_LEFT))
            . ((int) $revision > 1 ? '/সং-' . Bn::digits((int) $revision) : '');
    }

    /** The publisher's address lines, as they stand on the site now. */
    public static function letterhead(): array
    {
        return ['org_address' => (string) SiteSetting::get('contact_address'), 'org_phone' => (string) SiteSetting::get('contact_phone'),
            'org_email' => (string) SiteSetting::get('contact_email')];
    }

    /** The site's logo as a picture a signed letter can carry with it, or the address of one too large for that. */
    public static function logo(bool $carry = false): ?string
    {
        // the letter's page only shows pictures of this site: the logo's own path, and only if the file is here
        $path = parse_url((string) SiteSetting::logoUrl(), PHP_URL_PATH);
        $file = $path ? public_path(ltrim(rawurldecode($path), '/')) : '';
        if ($file === '' || !is_file($file)) {
            return null;
        }
        $type = ['png' => 'png', 'jpg' => 'jpeg', 'jpeg' => 'jpeg', 'webp' => 'webp'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;

        return $carry && $type && filesize($file) <= 200 * 1024
            ? "data:image/{$type};base64," . base64_encode((string) file_get_contents($file)) : ($carry ? $path : url($path));
    }

    /** The logo kept with a signed letter: the picture itself, or its path on this site whatever the site's address is now. */
    public static function keptLogo(string $kept): ?string
    {
        if ($kept === '' || str_starts_with($kept, 'data:image/')) {
            return $kept ?: null;
        }
        $path = (string) parse_url($kept, PHP_URL_PATH);

        return $path !== '' && is_file(public_path(ltrim(rawurldecode($path), '/'))) ? url($path) : self::logo();
    }

    /** Which form the letter was written on; the first ones carried no number. */
    public static function form(array $data): int
    {
        return (int) ($data['form'] ?? 1);
    }

    public static function isFair(array $data): bool
    {
        return ($data['kind'] ?? 'fair') !== 'regular';
    }

    /** "অমর একুশে বইমেলা ২০২৭" */
    public static function eventName(array $data): string
    {
        return self::isFair($data)
            ? trim((filled($data['event'] ?? null) ? $data['event'] : 'অমর একুশে বইমেলা') . ' ' . Bn::digits($data['year'] ?? ''))
            : 'নির্দিষ্ট মেয়াদের বিক্রয় কার্যক্রম';
    }

    public static function past(?string $day): bool
    {
        return filled($day) && Carbon::parse($day)->endOfDay()->isPast();
    }

    /** Past its last day: signing it would mean nothing. */
    public static function expired(array $data): bool
    {
        return self::past($data['end_date'] ?? null);
    }

    /** @return array<string, string> field => what a letter still lacks before anyone can be asked to sign it */
    public static function missing(array $data): array
    {
        $blank = fn (string $key) => blank($data[$key] ?? null);
        $missing = [
            'salary' => (float) ($data['salary'] ?? 0) <= 0 && (float) ($data['commission_percent'] ?? 0) <= 0 ? 'সম্মানী অথবা কমিশনের হার' : null,
            'signatory' => $blank('signatory') ? 'স্বাক্ষরকারী কর্তৃপক্ষের নাম' : null,
            'signatory_title' => $blank('signatory_title') ? 'স্বাক্ষরকারীর পদবি' : null,
        ];
        if (self::form($data) >= 3) {
            $text = implode("\n", array_map(fn ($key) => (string) ($data[$key] ?? ''), array_keys(self::WORDING)));
            $lost = array_filter(self::NEEDED, fn ($_, $sign) => !str_contains((string) ($data['clauses'] ?? ''), $sign), ARRAY_FILTER_USE_BOTH);
            $two = ($data['timing'] ?? '') === 'two' && (float) ($data['salary'] ?? 0) > 0;
            $missing += [
                'phone' => $blank('phone') ? 'প্রার্থীর মোবাইল' : null,
                'address' => $blank('address') ? 'প্রার্থীর ঠিকানা' : null,
                'father' => $blank('father') && $blank('mother') ? 'পিতা অথবা মাতার নাম' : null,
                'pay1_date' => $two && ($blank('pay1_date') || $blank('pay1_amount') || $blank('pay2_date')) ? 'দুই কিস্তির তারিখ ও টাকা' : null,
                'arrive_minutes' => str_contains($text, '{মিনিট}') && (int) ($data['arrive_minutes'] ?? 0) < 1 ? 'কত মিনিট আগে উপস্থিতি' : null,
                'clauses' => $lost ? 'পত্রের শর্তে ' . implode(', ', $lost) . ' (চিহ্ন ' . implode(' ', array_keys($lost)) . ')' : null,
            ];
        }

        return array_filter($missing);
    }

    /** The permanent address, with the thana and district added only if it does not already end parts with them. */
    public static function address(?string $address, ?string ...$parts): string
    {
        $address = trim((string) $address, " \t\n\r,");
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '' || preg_match('/(^|[,،।])\s*' . preg_quote($part, '/') . '(\s*-\s*[\d০-৯]+)?\s*(?=$|[,،।])/u', $address)) {
                continue;
            }
            $address = $address === '' ? $part : "{$address}, {$part}";
        }

        return $address;
    }

    /** 12000.00 → 12000, 7.50 → 7.5 */
    public static function plain(mixed $number): string
    {
        $number = trim((string) $number);

        return is_numeric($number) && str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private static function fresh(User $user): array
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $plan = $user->payPlan;
        // the fair is in February: from March on, the next letter is for next year's fair
        $year = now()->month >= 3 ? now()->year + 1 : now()->year;
        $first = Carbon::create($year, 2, 1);
        // someone taken on while the fair is running starts today, not in the past
        $start = $first->isPast() ? today() : $first;
        // usually the same person signs every letter of a season
        $last = AppointmentLetter::whereNotNull('user_id')->latest('updated_at')->first()?->data ?? [];
        $address = self::address($reg['permanent_address'] ?? ($reg['address'] ?? $user->address), $reg['thana'] ?? null, $reg['district'] ?? null);
        $monthly = $plan?->hasSalary() && !$plan->forTerm();

        return [
            'kind'               => 'fair',
            'event'              => 'অমর একুশে বইমেলা',
            'year'               => (string) $year,
            'publisher'          => SiteSetting::name(),
            'letter_date'        => now()->toDateString(),
            'name'               => $user->name,
            'father'             => (string) ($reg['father_name'] ?? ''),
            'mother'             => (string) ($reg['mother_name'] ?? ''),
            'address'            => $address,
            'phone'              => (string) $user->phone,
            'salutation'         => match ($reg['gender'] ?? null) { 'পুরুষ' => 'জনাব', 'নারী' => 'জনাবা', default => 'প্রিয় প্রার্থী' },
            'start_date'         => $start->toDateString(),
            'end_date'           => $first->copy()->endOfMonth()->toDateString(),
            // the figures of the accounts as they are; paisa has to be decided by the office, not rounded away
            'salary'             => $plan?->hasSalary() ? self::plain($plan->monthly_salary) : '',
            'timing'             => $monthly ? 'monthly' : 'end',
            'pay1_date'          => '',
            'pay1_amount'        => '',
            'pay2_date'          => '',
            'commission_percent' => $plan?->hasCommission() ? self::plain($plan->commission_percent) : '',
            'commission_base'    => $plan?->commission_base ?: 'collected',
            'monthly_target'     => $plan?->hasCommission() && $plan->monthly_target > 0 ? self::plain($plan->monthly_target) : '',
            'target_rule'        => $plan?->target_rule ?: 'bonus',
            'target_bonus'       => $plan?->hasCommission() && $plan->target_bonus > 0 ? self::plain($plan->target_bonus) : '',
            'team_target'        => self::stallTarget(),
            'target'             => '',
            'allowance_daily'    => (float) ($plan?->daily_allowance ?? 0) > 0 ? self::plain($plan->daily_allowance) : '',
            'allowance'          => '',
            'arrive_minutes'     => '30',
            'signatory'          => (string) ($last['signatory'] ?? ''),
            'signatory_title'    => (string) ($last['signatory_title'] ?? ''),
        ] + self::defaultWording();
    }

    /** The shared target of the stall now at or before its fair, when there is just one. */
    private static function stallTarget(): string
    {
        $targets = FairTeam::ready() ? FairStall::stalls()->where('is_active', true)->where('team_target', '>', 0)->whereDate('open_to', '>=', today())->pluck('team_target') : collect();

        return $targets->count() === 1 ? self::plain((float) $targets[0]) : '';
    }

    /** The pay paragraph, from the same figures the accounts are given. A figure that is not there is left as a blank line, nothing is invented. */
    public static function paySentence(array $data): string
    {
        return self::form($data) >= 3 ? self::payTerms($data) : self::earlierPaySentence($data);
    }

    private static function payTerms(array $data): string
    {
        $value = fn (string $key) => (float) ($data[$key] ?? 0);
        $amount = fn (float $n) => Bn::tk($n) . ' (' . Bn::inWords($n) . ')';
        $salary = $value('salary');
        $parts = [];
        if ($salary > 0) {
            $timing = $data['timing'] ?? 'end';
            if ($timing === 'monthly') {
                $parts[] = 'আপনাকে মাসিক ' . $amount($salary) . ' সম্মানী প্রদান করা হবে; মাসের আংশিক সময় কাজ করলে সেই কয় দিনের হিসাবে।';
            } elseif ($timing === 'two') {
                $first = $value('pay1_amount');
                $parts[] = 'পুরো মেয়াদের জন্য আপনাকে মোট ' . $amount($salary) . ' সম্মানী দুই কিস্তিতে প্রদান করা হবে: প্রথম কিস্তি '
                    . ($first > 0 ? Bn::tk($first) : self::BLANK) . ', ' . self::date($data['pay1_date'] ?? null) . ' তারিখে এবং বাকি '
                    . ($first > 0 ? Bn::tk($salary - $first) : self::BLANK) . ', ' . self::date($data['pay2_date'] ?? null) . ' তারিখে।';
            } else {
                $on = filled($data['pay2_date'] ?? null) ? self::date($data['pay2_date']) . ' তারিখে' : 'মেয়াদ শেষে';
                $parts[] = "পুরো মেয়াদের জন্য আপনাকে এককালীন {$amount($salary)} সম্মানী {$on} প্রদান করা হবে।";
            }
        }

        $percent = $value('commission_percent');
        $target = $value('monthly_target');
        $sales = ($data['commission_base'] ?? 'collected') === 'sales';
        $goal = $target > 0 ? 'মাসে ' . Bn::tk($target) . ($sales ? ' বিক্রির' : ' আদায়ের') . ' টার্গেট পূরণ' : '';
        if ($goal && $value('team_target') > 0) {
            $goal .= ' অথবা মেলার সব দিন মিলিয়ে স্টলের সবার মোট ' . Bn::tk($value('team_target')) . ' বিক্রি';
        }
        $also = $parts ? 'এছাড়াও ' : '';
        if ($percent > 0) {
            $only = array_filter([$goal && ($data['target_rule'] ?? 'bonus') === 'required' ? $goal : null, filled($data['target'] ?? null) ? trim($data['target'], ' ।') : null]);
            $parts[] = $also . ($only ? implode(' ও ', $only) . ' সাপেক্ষে ' : '')
                . ($sales ? 'আপনার মোট বিক্রির ওপর ' : 'আপনার বিক্রির আদায় হওয়া টাকার ওপর ') . Bn::digits(self::plain($percent)) . '% হারে কমিশন দেওয়া হবে।';
        }
        if ($goal && $value('target_bonus') > 0) {
            $parts[] = "{$goal} হলে সেই মাসে " . Bn::tk($value('target_bonus')) . ' বোনাস দেওয়া হবে।';
        }
        if (!$parts) {
            $parts[] = 'সম্মানী ' . self::BLANK . ' টাকা (আলোচনা সাপেক্ষে)।';
        }
        if ($value('allowance_daily') > 0) {
            $parts[] = 'উপস্থিত প্রতিদিনের জন্য ' . Bn::tk($value('allowance_daily')) . ' ভাতা দেওয়া হবে।';
        }
        if (filled($data['allowance'] ?? null)) {
            $parts[] = rtrim($data['allowance'], ' ।.') . '।';
        }

        return implode(' ', $parts);
    }

    /** Forms 1 and 2, word for word: somebody has signed these sentences. */
    private static function earlierPaySentence(array $data): string
    {
        $salary = (float) ($data['salary'] ?? 0);
        $percent = (float) ($data['commission_percent'] ?? 0);
        $parts = [];

        if ($salary > 0) {
            $amount = Bn::money($salary, 0) . ' (' . Bn::inWords($salary) . ')';
            $parts[] = match ($data['timing'] ?? 'end') {
                'two'     => "আপনাকে মোট {$amount} সম্মানী দুই কিস্তিতে প্রদান করা হবে।",
                'monthly' => "আপনাকে মাসিক {$amount} সম্মানী প্রদান করা হবে।",
                default   => "মেলা শেষে আপনাকে এককালীন {$amount} সম্মানী প্রদান করা হবে।",
            };
        }
        if ($percent > 0) {
            $rate = Bn::digits((string) $percent);
            $condition = filled($data['target'] ?? null) ? $data['target'] . ' পূরণ সাপেক্ষে ' : '';
            $parts[] = ($parts ? 'এছাড়াও ' : '') . "{$condition}বিক্রির ওপর {$rate}% হারে কমিশন দেওয়া হবে।";
        }
        if (!$parts) {
            $parts[] = 'সম্মানী ' . self::BLANK . ' টাকা (আলোচনা সাপেক্ষে)।';
        }
        if (filled($data['allowance'] ?? null)) {
            $parts[] = rtrim($data['allowance'], " ।.") . '।';
        }

        return implode(' ', $parts);
    }

    /** @return array{0: ?string, 1: string} heading and sentence of one line */
    public static function split(string $line, bool $earlier = false): array
    {
        if ($earlier) {
            [$head, $body] = array_pad(explode(':', $line, 2), 2, null);

            // a colon far into a sentence is punctuation, not a heading
            return $body === null || mb_strlen($head) > 60 ? [null, $line] : [$head, trim($body)];
        }
        // a line that starts with a colon has no heading, whatever stands further on; "১০:৩০" is a time
        if (str_starts_with($line, ':')) {
            return [null, trim(substr($line, 1))];
        }

        return preg_match('/^(.{1,60}?)(?:(?<![0-9০-৯]):|:(?![0-9০-৯]))(.*)$/us', $line, $m) ? [trim($m[1]), trim($m[2])] : [null, $line];
    }

    /** @return list<array{0: ?string, 1: string}> heading and sentence of each non-empty line, placeholders filled */
    public static function lines(string $wording, array $data): array
    {
        $days = filled($data['start_date'] ?? null) && filled($data['end_date'] ?? null)
            ? Bn::digits((int) Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1)
            : self::BLANK;
        $values = array_combine(self::PLACEHOLDERS, [
            filled($data['year'] ?? null) ? Bn::digits($data['year']) : self::BLANK,
            $data['publisher'] ?? self::BLANK,
            self::date($data['start_date'] ?? null),
            self::date($data['end_date'] ?? null),
            $days,
            self::paySentence($data),
            filled($data['arrive_minutes'] ?? null) ? Bn::digits($data['arrive_minutes']) : self::BLANK,
            self::eventName($data),
        ]);

        $lines = [];
        foreach (preg_split('/\R/u', $wording) as $line) {
            if (($line = trim($line)) !== '') {
                [$head, $body] = self::split($line, self::form($data) < 3);
                $lines[] = [$head === null ? null : strtr($head, $values), strtr($body, $values)];
            }
        }

        return $lines;
    }

    public static function date(?string $date): string
    {
        return filled($date) ? Bn::date($date) : self::BLANK;
    }

    /**
     * The pay plan the letter stands for. $end: the last day when the appointment has been lengthened, $extra: pay for the added days.
     * Letters of the earlier forms had no base, rule, target or bonus in figures: $given brings those.
     */
    public static function plan(array $data, ?string $end = null, float $extra = 0.0, array $given = []): array
    {
        $value = fn (string $key) => (float) ($given[$key] ?? $data[$key] ?? 0);
        $salary = $value('salary');
        [$percent, $target, $bonus] = [$value('commission_percent'), $value('monthly_target'), $value('target_bonus')];
        $monthly = ($data['timing'] ?? 'end') === 'monthly';
        $commission = $percent > 0 || ($target > 0 && $bonus > 0);

        return [
            'pay_type'           => $commission ? ($salary > 0 ? 'both' : 'commission') : 'salary',
            'monthly_salary'     => $salary + ($monthly || $salary <= 0 ? 0.0 : $extra),
            'salary_mode'        => $monthly ? 'monthly' : 'term',
            'commission_percent' => $percent,
            'commission_base'    => ($given['commission_base'] ?? $data['commission_base'] ?? null) ?: 'collected',
            'monthly_target'     => $target,
            'target_rule'        => ($given['target_rule'] ?? $data['target_rule'] ?? null) ?: 'bonus',
            'target_bonus'       => $target > 0 ? $bonus : 0.0,
            'daily_allowance'    => $value('allowance_daily'),
            'start_date'         => $data['start_date'],
            'end_date'           => $end ?: $data['end_date'],
        ];
    }

    /** Where a pay plan is not what the letter says. Dates and the sum of a term may have been worked out again, so those are not compared. @return string[] */
    public static function differences(array $data, SellerPayPlan $plan): array
    {
        $agreed = self::plan($data);
        $out = [];
        $check = function (string $label, float $a, float $b, bool $money = true) use (&$out) {
            if (abs($a - $b) > 0.001) {
                $show = fn (float $n) => $money ? Bn::tk($n) : Bn::digits(self::plain($n)) . '%';
                $out[] = "{$label}: পত্রে {$show($a)}, হিসাবে {$show($b)}";
            }
        };
        if ($agreed['salary_mode'] === 'monthly' || $plan->salary_mode !== 'term') {
            $check('সম্মানী', $agreed['monthly_salary'], $plan->hasSalary() ? (float) $plan->monthly_salary : 0.0);
        }
        if ($agreed['monthly_salary'] > 0 && ($plan->salary_mode ?: 'monthly') !== $agreed['salary_mode']) {
            $out[] = 'সম্মানী: পত্রে ' . SellerPayPlan::SALARY_MODES[$agreed['salary_mode']] . ', হিসাবে ' . SellerPayPlan::SALARY_MODES[$plan->salary_mode ?: 'monthly'];
        }
        $check('কমিশন', $agreed['commission_percent'], $plan->hasCommission() ? (float) $plan->commission_percent : 0.0, false);
        if (self::form($data) >= 3) {
            $check('মাসিক টার্গেট', $agreed['monthly_target'], $plan->hasCommission() ? (float) $plan->monthly_target : 0.0);
            $check('টার্গেট বোনাস', $agreed['target_bonus'], $plan->hasCommission() ? (float) $plan->target_bonus : 0.0);
            $check('দৈনিক ভাতা', $agreed['daily_allowance'], (float) $plan->daily_allowance);
            if ($agreed['commission_percent'] > 0 && $plan->commission_base !== $agreed['commission_base']) {
                $out[] = 'কমিশনের ভিত্তি আলাদা';
            }
            if ($agreed['monthly_target'] > 0 && $plan->target_rule !== $agreed['target_rule']) {
                $out[] = 'টার্গেটের নিয়ম আলাদা';
            }
        }

        return $out;
    }
}
