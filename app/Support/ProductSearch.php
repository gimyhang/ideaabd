<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds shop products the way people type: Bangla or English word for the same thing ("চাল" = "rice" = "chal"),
 * inside the product's details too, and, when nothing matches, the nearest spelling that does.
 */
final class ProductSearch
{
    /** Words that mean the same on a grocery shelf. */
    private const SAME = [
        ['চাল', 'চাউল', 'rice', 'chal', 'chaul'], ['ডাল', 'dal', 'daal', 'lentil'], ['আটা', 'atta', 'ata'], ['ময়দা', 'maida', 'flour'], ['সুজি', 'suji', 'semolina'],
        ['চিনি', 'sugar', 'chini'], ['লবণ', 'লবন', 'salt', 'lobon'], ['তেল', 'oil', 'tel'], ['সরিষা', 'সরিষার', 'mustard', 'sorisha'], ['সয়াবিন', 'soybean', 'soyabean'], ['ঘি', 'ghee', 'ghi'],
        ['মসলা', 'মশলা', 'spice', 'spices', 'masala', 'moshla'], ['হলুদ', 'turmeric', 'holud'], ['মরিচ', 'chili', 'chilli', 'morich'], ['জিরা', 'cumin', 'jira'], ['ধনিয়া', 'coriander', 'dhonia'],
        ['পেঁয়াজ', 'পিঁয়াজ', 'onion', 'peyaj'], ['রসুন', 'garlic', 'roshun'], ['আদা', 'ginger', 'ada'], ['আলু', 'potato', 'alu'],
        ['দুধ', 'milk', 'dudh'], ['ডিম', 'egg', 'eggs', 'dim'], ['মাখন', 'butter'], ['পনির', 'cheese', 'ponir'], ['দই', 'yogurt', 'curd', 'doi'],
        ['চা', 'tea', 'cha'], ['কফি', 'coffee'], ['বিস্কুট', 'biscuit', 'biscuits', 'cookies'], ['চানাচুর', 'chanachur'], ['নুডলস', 'নুডুলস', 'noodles'], ['চকলেট', 'চকোলেট', 'chocolate'],
        ['মধু', 'honey', 'modhu'], ['বাদাম', 'nut', 'nuts', 'badam', 'almond'], ['খেজুর', 'date', 'dates', 'khejur'], ['আম', 'mango', 'aam'], ['ফল', 'fruit', 'fruits'],
        ['মাছ', 'fish', 'mach'], ['মাংস', 'meat', 'mangsho'], ['মুরগি', 'chicken', 'murgi'], ['গরু', 'beef', 'goru'], ['সাবান', 'soap', 'saban'], ['পানি', 'water', 'pani'],
        ['প্রাণ', 'pran'], ['রাঁধুনী', 'রাঁধুনি', 'radhuni'], ['তীর', 'teer'], ['রূপচাঁদা', 'rupchanda'], ['ফ্রেশ', 'fresh'], ['ইস্পাহানি', 'ispahani'], ['আড়ং', 'aarong'], ['নেসলে', 'nestle', 'nestlé'],
        ['কলম', 'pen', 'kolom'], ['খাতা', 'notebook', 'khata'], ['কাগজ', 'paper'], ['ফ্যান', 'fan'], ['বাতি', 'light', 'bulb'], ['চার্জার', 'charger'],
    ];

    private const TEXT = ['products.title', 'products.brand', 'products.model', 'products.sku', 'products.summary', 'products.variant_label'];

    /** @return string[] the word itself and the others that mean the same */
    public static function same(string $word): array
    {
        $w = self::plain($word);
        foreach (self::SAME as $set) {
            if (in_array($w, array_map(self::plain(...), $set), true)) {
                return array_values(array_unique([$word, ...$set]));
            }
        }

        return [$word];
    }

    /** Every word has to be somewhere in the product. */
    public static function apply(Builder $query, string $text): Builder
    {
        $barcode = SchemaCache::hasColumn('products', 'barcode');
        foreach (self::words($text) as $word) {
            $query->where(function ($q) use ($word, $barcode) {
                foreach (self::same($word) as $w) {
                    foreach (self::TEXT as $column) {
                        self::like($q, $column, $w);
                    }
                    // details are kept as JSON, where Bangla letters are written as \u…
                    self::like($q, 'products.specifications', trim((string) json_encode($w), '"'));
                    $q->orWhereHas('category', fn ($c) => $c->where(fn ($cc) => self::like($cc, 'name', $w)));
                }
                if ($barcode) {
                    $q->orWhere('products.barcode', Bn::latin($word));
                }
            });
        }

        return $query;
    }

    /** OR column LIKE %word%, where % and _ in the word are only themselves. */
    public static function like($q, string $column, string $word): void
    {
        $q->orWhereRaw($column . " LIKE ? ESCAPE '!'", ['%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']);
    }

    /** The search somebody probably meant, or null: each unknown word becomes the nearest word the shelf really has. */
    public static function nearest(string $text, string $type): ?string
    {
        $known = [];
        foreach (Product::where('type', $type)->active()->with('category:id,name')->limit(3000)->get(['id', 'title', 'brand', 'category_id']) as $p) {
            foreach (self::words($p->title . ' ' . $p->brand . ' ' . $p->category?->name) as $w) {
                $known[self::plain($w)] = $w;
            }
        }
        foreach (array_merge(...self::SAME) as $w) {
            $known += [self::plain($w) => $w];
        }
        $out = [];
        $moved = false;
        foreach (self::words($text) as $word) {
            $a = self::plain($word);
            if (isset($known[$a]) || mb_strlen($a) < 3) {
                $out[] = $word;
                continue;
            }
            [$best, $near] = [null, mb_strlen($a) >= 6 ? 3 : 2];
            foreach ($known as $b => $shown) {
                if (abs(mb_strlen((string) $b) - mb_strlen($a)) < $near && ($d = self::distance($a, (string) $b)) < $near) {
                    [$best, $near] = [$shown, $d];
                }
            }
            $moved = $moved || $best !== null;
            $out[] = $best ?? $word;
        }

        return $moved ? implode(' ', $out) : null;
    }

    /** @return string[] */
    private static function words(string $text): array
    {
        return array_slice(array_values(array_filter(preg_split('/[\s,।()\/·]+/u', trim($text)) ?: [], fn ($w) => $w !== '')), 0, 8);
    }

    private static function plain(string $s): string
    {
        return mb_strtolower(strtr($s, ["\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}", 'ী' => 'ি', 'ূ' => 'ু', 'ণ' => 'ন', 'ঁ' => '', 'শ' => 'স', 'ষ' => 'স']));
    }

    /** Letters to change to turn one word into the other (levenshtein() counts bytes, which is three for one Bangla letter). */
    private static function distance(string $a, string $b): int
    {
        [$a, $b] = [mb_str_split($a), mb_str_split($b)];
        $row = range(0, count($b));
        foreach ($a as $i => $x) {
            $next = [$i + 1];
            foreach ($b as $j => $y) {
                $next[] = min($row[$j + 1] + 1, $next[$j] + 1, $row[$j] + ($x === $y ? 0 : 1));
            }
            $row = $next;
        }

        return end($row);
    }
}
