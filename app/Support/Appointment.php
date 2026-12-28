<?php

namespace App\Support;

use App\Models\AppointmentLetter;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The book fair appointment letter of a sales representative: what it starts with, and how the wording
 * is filled in. Each line of the wording is one point, written as "heading: sentence".
 */
class Appointment
{
    public const TIMINGS = ['end' => 'মেলা শেষে এককালীন', 'two' => 'দুই কিস্তিতে', 'monthly' => 'মাসিক'];

    /** the parts of a letter that are wording, and can be kept as the default for the next letters */
    public const WORDING = ['clauses' => 'নিয়োগপত্রের শর্ত', 'duties' => 'দায়িত্বসমূহ', 'terms' => 'বিস্তারিত শর্তাবলি'];

    public const PLACEHOLDERS = ['{সাল}', '{প্রকাশনী}', '{শুরু}', '{শেষ}', '{দিন}', '{পারিশ্রমিক}', '{মিনিট}'];

    /** the printed sentences around the wording. Letters signed on an earlier form keep that form's sentences. */
    public const FORM = '2';

    /** kept in the letter by the site itself, not written in the form */
    public const OWN_NOTES = ['form', 'org_address', 'org_phone', 'org_email'];

    private const BLANK = '__________';

    private const CLAUSES = <<<'TXT'
মেয়াদ: এই নিয়োগ {শুরু} থেকে {শেষ} পর্যন্ত (মোট {দিন} দিন) কার্যকর থাকবে। মেলা বর্ধিত হলে কর্তৃপক্ষের সিদ্ধান্ত অনুযায়ী মেয়াদ বাড়তে পারে।
সম্মানী ও ভাতা: {পারিশ্রমিক}
উপস্থিতি ও ছুটি: প্রতিদিন মেলা শুরু হওয়ার অন্তত {মিনিট} মিনিট পূর্বে স্টলে উপস্থিত থাকতে হবে এবং মেলা শেষ হওয়া পর্যন্ত দায়িত্ব পালন করতে হবে। মেলা চলাকালীন সাপ্তাহিক বা ব্যক্তিগত ছুটি নেই; জরুরি প্রয়োজনে আগে অনুমতি নিতে হবে। অনুপস্থিত দিনের সম্মানী আনুপাতিক হারে কর্তন করা হবে।
নীতিমালা ও শৃঙ্খলা: বাংলা একাডেমি ও প্রকাশনী কর্তৃপক্ষ কর্তৃক নির্ধারিত বইমেলার সকল নীতিমালা কঠোরভাবে অনুসরণ করতে হবে। প্রতিষ্ঠানের দেওয়া আইডি কার্ড সর্বদা সাথে রাখতে হবে।
দায়বদ্ধতা: ক্রেতাদের সাথে মার্জিত আচরণ, বই ও স্টলের নিরাপত্তা নিশ্চিত করা এবং প্রতিদিনের বিক্রয়ের সঠিক হিসাব স্টল ইনচার্জের কাছে বুঝিয়ে দেওয়া আপনার প্রধান দায়িত্ব। কোনো আর্থিক অসংগতি বা অবহেলার কারণে ক্ষতি হলে তার দায় আপনাকেই বহন করতে হবে।
বাতিলকরণ: শৃঙ্খলা ভঙ্গ বা অসদাচরণের কারণে কর্তৃপক্ষ কোনো পূর্ব নোটিশ ছাড়াই এই নিয়োগ বাতিল করতে পারবেন।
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
চাকরির মেয়াদ: নিয়োগটি সম্পূর্ণ অস্থায়ী এবং কেবল অমর একুশে বইমেলা {সাল}-এর নির্ধারিত সময়ের ({দিন} দিন, বা মেলা বর্ধিত হলে সেই সময় পর্যন্ত) জন্য প্রযোজ্য। মেলা শেষে নিয়োগের মেয়াদ আপনা-আপনি শেষ হবে।
ছুটি ও উপস্থিতি: বইমেলা চলাকালীন কোনো ধরনের সাপ্তাহিক বা ব্যক্তিগত ছুটি মঞ্জুর করা হবে না। অত্যন্ত জরুরি বা অসুস্থতার কারণে অনুপস্থিত থাকলে পূর্বানুমতি নিতে হবে এবং অনুপস্থিত দিনের জন্য আনুপাতিক হারে সম্মানী কর্তন করা হবে।
বইমেলার নীতিমালা অনুসরণ: বাংলা একাডেমি কর্তৃক নির্ধারিত অমর একুশে বইমেলার সকল নীতিমালা ও শৃঙ্খলা কঠোরভাবে মেনে চলতে হবে। স্টলের ভেতরে ধূমপান, অশোভন আচরণ, বা অননুমোদিত কোনো পণ্য/বই বিক্রি সম্পূর্ণ নিষিদ্ধ। মেলা কর্তৃপক্ষের দেওয়া আইডি কার্ড সর্বদা গলায় ঝুলিয়ে রাখতে হবে।
আর্থিক ও সম্পদগত দায়বদ্ধতা: বিক্রিত বইয়ের টাকা বা স্টলের কোনো সম্পদের হিসাব গরমিল হলে কিংবা অবহেলার কারণে কোনো বই/সামগ্রী হারালে তার দায়ভার সংশ্লিষ্ট প্রতিনিধিকে বহন করতে হবে (প্রয়োজনে সম্মানী থেকে সমন্বয় করা হবে)।
অব্যাহতি: কোনো প্রতিনিধি শৃঙ্খলা ভঙ্গ করলে, অসদাচরণ করলে বা অসততার প্রমাণ পাওয়া গেলে প্রতিষ্ঠান কোনো প্রকার নোটিশ ছাড়াই তাৎক্ষণিকভাবে তাকে অব্যাহতি দেওয়ার ক্ষমতা রাখে।
TXT;

    /** A sales representative (or a seller who has not said which kind): a shop or company is not an employee. */
    public static function appliesTo(User $user): bool
    {
        return ($user->role === User::ROLE_SELLER || $user->reg_type === 'seller')
            && SellerProfile::type(is_array($user->reg_data) ? $user->reg_data : []) !== 'business';
    }

    /** The saved letter, or a new one filled from the representative's own records. */
    public static function dataFor(User $user): array
    {
        $saved = AppointmentLetter::where('user_id', $user->id)->first()?->data;

        return ($saved ?? []) + self::fresh($user);
    }

    public static function defaultWording(): array
    {
        $kept = AppointmentLetter::whereNull('user_id')->first()?->data ?? [];

        return array_filter($kept) + self::siteWording();
    }

    /** The wording the site came with, whatever has been kept as the default since. */
    public static function siteWording(): array
    {
        return ['clauses' => self::CLAUSES, 'duties' => self::DUTIES, 'terms' => self::TERMS];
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

    /** Past its last day: signing it would mean nothing. */
    public static function expired(array $data): bool
    {
        return filled($data['end_date'] ?? null) && Carbon::parse($data['end_date'])->endOfDay()->isPast();
    }

    /** Why the pay about to be started is not the pay of the signed letter; null when it is. */
    public static function payDifference(array $data, float $salary, float $percent): ?string
    {
        $signedPercent = (float) ($data['commission_percent'] ?? 0);
        $signedSalary = (float) ($data['salary'] ?? 0);
        if (abs($signedPercent - $percent) > 0.001) {
            return 'স্বাক্ষরিত পত্রে কমিশন ' . Bn::digits((string) $signedPercent) . '%, এখানে ' . Bn::digits((string) $percent) . '%।';
        }
        // a lump sum for more than one month is not the same figure as a month's pay
        $oneMonth = ($data['timing'] ?? '') === 'monthly'
            || Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) <= 31;

        return $oneMonth && abs($signedSalary - $salary) > 0.009
            ? 'স্বাক্ষরিত পত্রে সম্মানী ' . Bn::money($signedSalary, 0) . ', এখানে ' . Bn::money($salary, 0) . '।' : null;
    }

    /** @return array<string, string> field => what a letter still lacks before anyone can be asked to sign it */
    public static function missing(array $data): array
    {
        return array_filter([
            'salary' => (float) ($data['salary'] ?? 0) <= 0 && (float) ($data['commission_percent'] ?? 0) <= 0 ? 'সম্মানী অথবা কমিশনের হার' : null,
            'signatory' => blank($data['signatory'] ?? null) ? 'স্বাক্ষরকারী কর্তৃপক্ষের নাম' : null,
            'signatory_title' => blank($data['signatory_title'] ?? null) ? 'স্বাক্ষরকারীর পদবি' : null,
        ]);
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

    private static function fresh(User $user): array
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];
        $plan = $user->payPlan;
        // the fair is in February: from March on, the next letter is for next year's fair
        $year = now()->month >= 3 ? now()->year + 1 : now()->year;
        $start = Carbon::create($year, 2, 1);
        $parents = array_filter([$reg['father_name'] ?? null, $reg['mother_name'] ?? null]);
        // usually the same person signs every letter of a season
        $last = AppointmentLetter::whereNotNull('user_id')->latest('updated_at')->first()?->data ?? [];
        $address = self::address($reg['permanent_address'] ?? ($reg['address'] ?? $user->address), $reg['thana'] ?? null, $reg['district'] ?? null);

        return [
            'year'               => (string) $year,
            'publisher'          => SiteSetting::name(),
            'letter_date'        => now()->toDateString(),
            'name'               => $user->name,
            'guardian'           => implode(' / ', $parents),
            'address'            => $address,
            'phone'              => (string) $user->phone,
            'salutation'         => match ($reg['gender'] ?? null) { 'পুরুষ' => 'জনাব', 'নারী' => 'জনাবা', default => '' },
            'start_date'         => $start->toDateString(),
            'end_date'           => $start->copy()->endOfMonth()->toDateString(),
            'salary'             => $plan?->hasSalary() ? (string) round($plan->monthly_salary) : '',
            'timing'             => 'end',
            'commission_percent' => $plan?->hasCommission() ? (string) $plan->commission_percent : '',
            'target'             => $plan?->hasCommission() && $plan->monthly_target > 0
                ? '৳' . Bn::num($plan->monthly_target) . ' বিক্রয় লক্ষ্যমাত্রা' : '',
            'allowance'          => '',
            'arrive_minutes'     => '30',
            'signatory'          => (string) ($last['signatory'] ?? ''),
            'signatory_title'    => (string) ($last['signatory_title'] ?? ''),
        ] + self::defaultWording();
    }

    /** The pay paragraph, from the figures. Nothing is invented: a figure not given is left as a blank line. */
    public static function paySentence(array $data): string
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

    /** @return list<array{0: ?string, 1: string}> heading and sentence of each non-empty line, placeholders filled */
    public static function lines(string $wording, array $data): array
    {
        $start = self::date($data['start_date'] ?? null);
        $end = self::date($data['end_date'] ?? null);
        $days = filled($data['start_date'] ?? null) && filled($data['end_date'] ?? null)
            ? Bn::digits((int) Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1)
            : self::BLANK;
        $values = array_combine(self::PLACEHOLDERS, [
            filled($data['year'] ?? null) ? Bn::digits($data['year']) : self::BLANK,
            $data['publisher'] ?? self::BLANK,
            $start,
            $end,
            $days,
            self::paySentence($data),
            filled($data['arrive_minutes'] ?? null) ? Bn::digits($data['arrive_minutes']) : self::BLANK,
        ]);

        $lines = [];
        foreach (preg_split('/\R/u', $wording) as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            [$head, $body] = array_pad(explode(':', $line, 2), 2, null);
            // a colon far into a sentence is punctuation, not a heading
            if ($body === null || mb_strlen($head) > 60) {
                [$head, $body] = [null, $line];
            }
            $lines[] = [$head === null ? null : strtr($head, $values), strtr(trim($body), $values)];
        }

        return $lines;
    }

    public static function date(?string $date): string
    {
        return filled($date) ? Bn::date($date) : self::BLANK;
    }
}
