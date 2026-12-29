<?php

declare(strict_types=1);

namespace App\Support;

/** Does the written address fit the delivery area that was picked (and so the fee)? */
final class DeliveryArea
{
    /** Districts outside Dhaka, in the spellings people type. Names that are also Dhaka roads or shops are left out. */
    private const OUTSIDE = [
        'চট্টগ্রাম' => ['চট্টগ্রাম', 'চিটাগাং', 'chattogram', 'chittagong'], 'সিলেট' => ['সিলেট', 'sylhet'], 'রাজশাহী' => ['রাজশাহী', 'rajshahi'],
        'খুলনা' => ['খুলনা', 'khulna'], 'বরিশাল' => ['বরিশাল', 'barishal', 'barisal'], 'রংপুর' => ['রংপুর', 'rangpur'],
        'ময়মনসিংহ' => ['ময়মনসিংহ', 'mymensingh'], 'কুমিল্লা' => ['কুমিল্লা', 'cumilla', 'comilla'], 'কক্সবাজার' => ['কক্সবাজার', "cox's bazar", 'coxs bazar'],
        'বগুড়া' => ['বগুড়া', 'bogura', 'bogra'], 'যশোর' => ['যশোর', 'jashore', 'jessore'], 'নোয়াখালী' => ['নোয়াখালী', 'noakhali'],
        'ফেনী' => ['ফেনী', 'feni'], 'দিনাজপুর' => ['দিনাজপুর', 'dinajpur'], 'পাবনা' => ['পাবনা', 'pabna'], 'টাঙ্গাইল' => ['টাঙ্গাইল', 'tangail'],
        'কুষ্টিয়া' => ['কুষ্টিয়া', 'kushtia'], 'ফরিদপুর' => ['ফরিদপুর', 'faridpur'], 'জামালপুর' => ['জামালপুর', 'jamalpur'], 'নেত্রকোনা' => ['নেত্রকোনা', 'netrokona', 'netrakona'],
        'কিশোরগঞ্জ' => ['কিশোরগঞ্জ', 'kishoreganj'], 'হবিগঞ্জ' => ['হবিগঞ্জ', 'habiganj'], 'সুনামগঞ্জ' => ['সুনামগঞ্জ', 'sunamganj'], 'মৌলভীবাজার' => ['মৌলভীবাজার', 'moulvibazar'],
        'লক্ষ্মীপুর' => ['লক্ষ্মীপুর', 'lakshmipur', 'laxmipur'], 'চাঁদপুর' => ['চাঁদপুর', 'chandpur'], 'ব্রাহ্মণবাড়িয়া' => ['ব্রাহ্মণবাড়িয়া', 'brahmanbaria'],
        'সাতক্ষীরা' => ['সাতক্ষীরা', 'satkhira'], 'বাগেরহাট' => ['বাগেরহাট', 'bagerhat'], 'পটুয়াখালী' => ['পটুয়াখালী', 'patuakhali'], 'পিরোজপুর' => ['পিরোজপুর', 'pirojpur'],
        'ঝালকাঠি' => ['ঝালকাঠি', 'jhalokati'], 'বরগুনা' => ['বরগুনা', 'barguna'], 'ভোলা' => ['ভোলা জেলা', 'bhola'], 'গাইবান্ধা' => ['গাইবান্ধা', 'gaibandha'],
        'কুড়িগ্রাম' => ['কুড়িগ্রাম', 'kurigram'], 'লালমনিরহাট' => ['লালমনিরহাট', 'lalmonirhat'], 'নীলফামারী' => ['নীলফামারী', 'nilphamari'], 'পঞ্চগড়' => ['পঞ্চগড়', 'panchagarh'],
        'ঠাকুরগাঁও' => ['ঠাকুরগাঁও', 'thakurgaon'], 'সিরাজগঞ্জ' => ['সিরাজগঞ্জ', 'sirajganj'], 'নাটোর' => ['নাটোর', 'natore'], 'নওগাঁ' => ['নওগাঁ', 'naogaon'],
        'জয়পুরহাট' => ['জয়পুরহাট', 'joypurhat'], 'চাঁপাইনবাবগঞ্জ' => ['চাঁপাইনবাবগঞ্জ', 'chapainawabganj'], 'মাগুরা' => ['মাগুরা', 'magura'], 'ঝিনাইদহ' => ['ঝিনাইদহ', 'jhenaidah'],
        'নড়াইল' => ['নড়াইল', 'narail'], 'চুয়াডাঙ্গা' => ['চুয়াডাঙ্গা', 'chuadanga'], 'মেহেরপুর' => ['মেহেরপুর', 'meherpur'], 'গোপালগঞ্জ' => ['গোপালগঞ্জ', 'gopalganj'],
        'মাদারীপুর' => ['মাদারীপুর', 'madaripur'], 'শরীয়তপুর' => ['শরীয়তপুর', 'shariatpur'], 'রাজবাড়ী' => ['রাজবাড়ী', 'rajbari'], 'শেরপুর' => ['শেরপুর', 'sherpur'],
        'রাঙ্গামাটি' => ['রাঙ্গামাটি', 'rangamati'], 'খাগড়াছড়ি' => ['খাগড়াছড়ি', 'khagrachhari'], 'বান্দরবান' => ['বান্দরবান', 'bandarban'],
    ];

    private const NEAR = ['সাভার', 'savar', 'গাজীপুর', 'gazipur', 'কেরানীগঞ্জ', 'keraniganj', 'নারায়ণগঞ্জ', 'narayanganj', 'টঙ্গী', 'tongi', 'আশুলিয়া', 'ashulia'];

    /** Parts of Dhaka city people write without the word Dhaka. */
    private const CITY = ['ধানমন্ডি', 'ধানমণ্ডি', 'dhanmondi', 'উত্তরা', 'uttara', 'গুলশান', 'gulshan', 'বনানী', 'banani', 'মোহাম্মদপুর', 'mohammadpur', 'মিরপুর', 'mirpur', 'যাত্রাবাড়ী', 'jatrabari',
        'মতিঝিল', 'motijheel', 'বাড্ডা', 'badda', 'রামপুরা', 'rampura', 'খিলগাঁও', 'khilgaon', 'বসুন্ধরা', 'bashundhara', 'তেজগাঁও', 'tejgaon', 'ফার্মগেট', 'farmgate', 'শাহবাগ', 'shahbagh',
        'পল্টন', 'paltan', 'মালিবাগ', 'malibagh', 'মগবাজার', 'moghbazar', 'লালবাগ', 'lalbagh', 'খিলক্ষেত', 'khilkhet', 'বাসাবো', 'basabo', 'আজিমপুর', 'azimpur', 'নিউমার্কেট', 'আগারগাঁও', 'agargaon'];

    /** Dhaka district, but not the city. */
    private const DISTRICT_ONLY = ['ধামরাই', 'dhamrai', 'দোহার', 'dohar', 'নবাবগঞ্জ', 'nawabganj'];

    public static function isKnown(string $area): bool
    {
        return isset(CartPricing::AREAS[$area]);
    }

    /** The area this address most likely belongs to, or null when nothing in it tells. */
    public static function guess(string $address): ?string
    {
        $has = self::finder($address);
        $any = fn (array $words) => (bool) array_filter($words, $has);
        if ($any(self::NEAR)) {
            return 'dhaka_sub';
        }
        if ($any(self::DISTRICT_ONLY)) {
            return 'outside';
        }
        if ($has('ঢাকা') || $has('dhaka')) {
            return 'dhaka';
        }
        foreach (self::OUTSIDE as $words) {
            if ($any($words)) {
                return 'outside';
            }
        }

        return $any(self::CITY) ? 'dhaka' : null;
    }

    /** Too short for a courier to find? One word ("গ্রাম") is not an address. */
    public static function tooShort(string $address): bool
    {
        $text = trim(preg_replace('/[\s,;।.\-]+/u', ' ', $address));

        return mb_strlen($text) < 8 || count(explode(' ', $text)) < 2;
    }

    /** Why this area cannot be right for this address, or null. Only clear cases: an address that also says Dhaka is let through. */
    public static function mismatch(string $address, string $area): ?string
    {
        if (! in_array($area, ['dhaka', 'dhaka_sub'], true)) {
            return null;
        }
        $has = self::finder($address);
        if ($has('ঢাকা') || $has('dhaka')) {
            return null;
        }
        foreach (self::OUTSIDE as $name => $words) {
            foreach ($words as $w) {
                if ($has($w)) {
                    return "ঠিকানায় “{$name}” লেখা, কিন্তু এলাকা বাছা হয়েছে ঢাকার ভেতরে। এলাকা “ঢাকার বাইরে” বাছুন, অথবা ঠিকানাটি ঢাকার হলে সঙ্গে “ঢাকা” লিখুন।";
                }
            }
        }
        if ($area === 'dhaka') {
            foreach (self::NEAR as $w) {
                if ($has($w)) {
                    return "ঠিকানায় “{$w}” লেখা। এলাকা “ঢাকার আশপাশ” বাছুন, অথবা ঠিকানাটি ঢাকা শহরের হলে সঙ্গে “ঢাকা” লিখুন।";
                }
            }
        }

        return null;
    }

    /** A test for "does the address name this place" (a road or house named after a town does not count). */
    private static function finder(string $address): \Closure
    {
        $text = self::plain($address);

        return function (string $word) use ($text): bool {
            return (bool) preg_match('/(?<![\p{L}\p{M}])' . preg_quote(self::plain($word), '/') . '(?!\s*(রোড|সড়ক|road|rd|লেন|lane|হাউজিং|হাউস|house|স্ট্রিট|street|bhaban|ভবন|কলোনি|colony))/u', $text);
        };
    }

    /** One spelling for the letters that can be typed two ways (য় র ড় ঢ়). */
    private static function plain(string $s): string
    {
        return mb_strtolower(strtr($s, ["\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}"]));
    }
}
