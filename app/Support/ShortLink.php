<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Short, permanent share addresses: www.ideaabd.com/p/12 instead of /products/electronics/long-product-name.
 * The short address redirects (301) to the item's page, so WhatsApp / Facebook still show that page's
 * picture and title. Books keep their own short form /books/{id} (it is printed in QR codes).
 *
 *   p = product, e = e-book, w = webzine issue, a = author, l = blog post (লেখা)
 */
class ShortLink
{
    /** prefix => share type (App\Support\Share) */
    public const PREFIXES = ['p' => 'product', 'e' => 'ebook', 'w' => 'webzine', 'a' => 'author', 'l' => 'post'];

    /** The short address for a share type + id, or null when that type has none. */
    public static function url(string $type, string|int $id): ?string
    {
        $prefix = array_search($type, self::PREFIXES, true);
        if ($type === 'book') {
            return url('/books/' . (int) $id);
        }
        if ($prefix === false || ! ctype_digit((string) $id)) {
            return null;
        }

        return url('/' . $prefix . '/' . (int) $id);
    }

    /** The full page address of a publicly visible item, or null (unknown, hidden or unpublished). */
    public static function target(string $prefix, int $id): ?string
    {
        $type = self::PREFIXES[$prefix] ?? null;
        $model = $type ? (Share::MODELS[$type] ?? null) : null;
        if (! $model || ! class_exists($model)) {
            return null;
        }

        $query = $model::query()->whereKey($id);
        $query = match ($type) {
            'post', 'webzine' => $query->published(),
            'product', 'ebook', 'author' => $query->active(),
            default => $query,
        };
        /** @var Model|null $item */
        $item = rescue(fn () => $query->first(), null, false);
        if (! $item) {
            return null;
        }

        return match ($type) {
            'product' => $item->slug ? route('products.show', ['type' => $item->type ?: 'electronics', 'slug' => $item->slug]) : null,
            'ebook'   => route('ebook.show', $item->slug ?: $item->id),
            'webzine' => $item->slug ? route('webzine.show', $item->slug) : null,
            'author'  => route('authors.show', $item->slug ?: $item->id),
            'post'    => $item->slug ? route('blog.show', $item->slug) : null,
            default   => null,
        };
    }
}
