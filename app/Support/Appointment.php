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

    private const BLANK = '__________';

    private const CLAUSES = <<<'TXT'
মেয়াদ: এই নিয়োগ {শুরু} থেকে {শেষ} পর্যন্ত (মোট {দিন} দিন) কার্যকর থাকবে। মেলা বর্ধিত হলে কর্তৃপক্ষের সিদ্ধান্ত অনুযায়ী মেয়াদ বাড়তে পারে।
বেতন ও ভাতা: {পারিশ্রমিক}
উপস্থিতি ও ছুটি: প্রতিদিন মেলা শুরু হওয়ার অন্তত {মিনিট} মিনিট পূর্বে স্টলে উপস্থিত থাকতে হবে এবং মেলা শেষ হওয়া পর্যন্ত দায়িত্ব পালন করতে হবে। মেলা চলাকালীন কোনো প্রকার ছুটি গ্রহণযোগ্য হবে না। বিনা অনুমতিতে অনুপস্থিত থাকলে উক্ত দিনের বেতন কর্তন করা হবে।
নীতিমালা ও শৃঙ্খলা: বাংলা একাডেমি ও প্রকাশনী কর্তৃপক্ষ কর্তৃক নির্ধারিত বইমেলার সকল নীতিমালা কঠোরভাবে অনুসরণ করতে হবে। প্রতিষ্ঠানের দেওয়া আইডি কার্ড সর্বদা সাথে রাখতে হবে।
দায়বদ্ধতা: ক্রেতাদের সাথে মার্জিত আচরণ, বই ও স্টলের নিরাপত্তা নিশ্চিত করা এবং প্রতিদিনের বিক্রয়ের সঠিক হিসাব স্টল ইনচার্জের কাছে বুঝিয়ে দেওয়া আপনার প্রধান দায়িত্ব। কোনো আর্থিক অসংগতি বা অবহেলার কারণে ক্ষতি হলে তার দায় আপনাকেই বহন করতে হবে।
বাতিলকরণ: শৃঙ্খলা ভঙ্গ বা অসদাচরণের কারণে কর্তৃপক্ষ কোনো পূর্ব নোটিশ ছাড়াই এই নিয়োগ বাতিল করতে পারবেন।
TXT;

    private const DUTIES = <<<'TXT'
বই বিক্রয় ও ক্রেতা সেবা: স্টলে আসা পাঠক ও ক্রেতাদের সাথে হাসিমুখে ও বিনয়ের সাথে কথা বলা, তাদের পছন্দের বই খুঁজে দেওয়া এবং বইয়ের বিষয়বস্তু সম্পর্কে সংক্ষেপে ধারণা দেওয়া।
স্টল ও বই সাজানো: প্রতিদিন মেলা শুরুর আগে বইগুলো নির্দিষ্ট ক্যাটাগরি ও লেখক অনুযায়ী সুন্দরভাবে সাজিয়ে রাখা এবং স্টলের পরিচ্ছন্নতা বজায় রাখা।
হিসাবরক্ষণ: প্রতিটি বিক্রির হিসাব (মেমো বা ডিজিটাল এন্ট্রি) সঠিকভাবে রাখা এবং দিনশেষে নগদ টাকা, বিকাশ/নগদ/কার্ড পেমেন্টের হিসাব ম্যানেজারের কাছে বুঝিয়ে দেওয়া।
স্টক পর্যবেক্ষণ: কোন বইয়ের কপি শেষ হয়ে যাচ্ছে বা কম আছে, তা স্টল ইনচার্জ বা গুদামে তাৎক্ষণিকভাবে জানানো যাতে দ্রুত নতুন কপি আনা যায়।
নিরাপত্তা ও সতর্কতা: বই চুরি বা ক্ষতিগ্রস্ত হওয়া রোধে সতর্ক থাকা এবং স্টলে ভিড়ের সময় শৃঙ্খলা বজায় রাখা।
প্রচারণা ও লেখক সমন্বয়: নতুন বই ও ছাড়ের (ডিসকাউন্ট) তথ্য ক্রেতাদের জানানো এবং স্টলে লেখকদের অটোগ্রাফ সেশন বা আড্ডার সময় শৃঙ্খলা বজায় রাখতে সহায়তা করা।
TXT;

    private const TERMS = <<<'TXT'
চাকরির মেয়াদ: নিয়োগটি সম্পূর্ণ অস্থায়ী এবং কেবল একুশে বইমেলার নির্ধারিত সময়কালের (১ মাস বা বাংলা একাডেমি কর্তৃক মেলা বর্ধিত হলে সেই সময় পর্যন্ত) জন্য প্রযোজ্য। মেলা শেষে এটি স্বয়ংক্রিয়ভাবে বাতিল বলে গণ্য হবে।
ছুটি ও উপস্থিতি: বইমেলা চলাকালীন কোনো ধরনের সাপ্তাহিক বা ব্যক্তিগত ছুটি মঞ্জুর করা হবে না। অত্যন্ত জরুরি বা অসুস্থতার কারণে অনুপস্থিত থাকলে পূর্বানুমতি নিতে হবে এবং অনুপস্থিত দিনের জন্য আনুপাতিক হারে বেতন কর্তন করা হবে।
বইমেলার নীতিমালা অনুসরণ: বাংলা একাডেমি কর্তৃক নির্ধারিত অমর একুশে বইমেলার সকল নীতিমালা ও শৃঙ্খলা কঠোরভাবে মেনে চলতে হবে। স্টলের ভেতরে ধূমপান, অশোভন আচরণ, বা অননুমোদিত কোনো পণ্য/বই বিক্রি সম্পূর্ণ নিষিদ্ধ। মেলা কর্তৃপক্ষের দেওয়া আইডি কার্ড সর্বদা গলায় ঝুলিয়ে রাখতে হবে।
আর্থিক ও সম্পদগত দায়বদ্ধতা: বিক্রিত বইয়ের টাকা বা স্টলের কোনো সম্পদের হিসাব গরমিল হলে কিংবা অবহেলার কারণে কোনো বই/সামগ্রী হারালে তার দায়ভার সংশ্লিষ্ট প্রতিনিধিকে বহন করতে হবে (প্রয়োজনে বেতন থেকে সমন্বয় করা হবে)।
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

        return array_filter($kept) + ['clauses' => self::CLAUSES, 'duties' => self::DUTIES, 'terms' => self::TERMS];
    }

    /** @return list<string> what a letter still lacks before anyone can be asked to sign it */
    public static function missing(array $data): array
    {
        return array_values(array_filter([
            (float) ($data['salary'] ?? 0) <= 0 && (float) ($data['commission_percent'] ?? 0) <= 0 ? 'সম্মানী অথবা কমিশনের হার' : null,
            blank($data['signatory'] ?? null) ? 'স্বাক্ষরকারী কর্তৃপক্ষের নাম' : null,
            blank($data['signatory_title'] ?? null) ? 'স্বাক্ষরকারীর পদবি' : null,
        ]));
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
            'signatory'          => '',
            'signatory_title'    => '',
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
