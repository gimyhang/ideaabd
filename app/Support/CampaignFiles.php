<?php

namespace App\Support;

use App\Models\EventCampaign;
use App\Services\ImageOptimizerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pictures of a campaign (banner, form logo, card background). A file is never removed while anything still points at it. */
final class CampaignFiles
{
    /** Saves the new file; the caller drops the old one only after the campaign has been saved. */
    public static function store(UploadedFile $file, string $folder): string
    {
        $path = ImageOptimizerService::convertAndStore($file, $folder, 'public');
        if (! Storage::disk('public')->exists($path)) {
            throw new \RuntimeException('ছবিটি সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।');
        }

        return $path;
    }

    /** Removes a file no campaign uses any more (copies made before each had its own files still share one). */
    public static function drop(?string $path): void
    {
        $path = self::relative($path);
        if ($path === null || self::inUse($path) || ! Storage::disk('public')->exists($path)) {
            return;
        }
        Storage::disk('public')->delete($path);
    }

    public static function inUse(string $path): bool
    {
        $name = basename($path);

        return EventCampaign::withTrashed()->where(fn ($q) => $q->where('banner_image', 'like', '%' . $name)->orWhere('form_settings', 'like', '%' . $name . '%'))->exists();
    }

    /** A second copy of the file under a new name, or the same path when it is not one of our stored files. */
    public static function copy(?string $path): ?string
    {
        $rel = self::relative($path);
        if ($rel === null || ! Storage::disk('public')->exists($rel)) {
            return $path;
        }
        $new = trim(dirname($rel), '/.') . '/' . Str::random(32) . '.' . (pathinfo($rel, PATHINFO_EXTENSION) ?: 'jpg');

        return Storage::disk('public')->copy($rel, ltrim($new, '/')) ? ltrim($new, '/') : $path;
    }

    /** campaigns/logos/x.webp from any way the path was saved; null for an outside link or an empty value. */
    public static function relative(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || str_starts_with($path, 'data:')) {
            return null;
        }
        if (preg_match('#^https?://([^/]+)/(.+)$#i', $path, $m)) {
            $ours = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()]);
            $host = preg_replace('/:\d+$/', '', $m[1]);
            if (! in_array($host, $ours, true) || ! str_starts_with($m[2], 'storage/')) {
                return null;
            }
            $path = $m[2];
        }
        $path = ltrim(preg_replace('#^/?(public/|storage/)+#', '', $path), '/');

        return $path === '' || str_contains($path, '..') ? null : $path;
    }
}
