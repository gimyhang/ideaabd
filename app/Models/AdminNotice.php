<?php

namespace App\Models;

use App\Support\SchemaCache;
use Illuminate\Database\Eloquent\Model;

/** News from the counters for the administrator, shown in the bell until it has been read. */
class AdminNotice extends Model
{
    public const ICONS = ['register' => 'fa-cash-register', 'void' => 'fa-rotate-left', 'discount' => 'fa-tag', 'unsent' => 'fa-cloud-arrow-up', 'posting' => 'fa-user-clock', 'letter' => 'fa-file-signature', 'target' => 'fa-bullseye', 'delivery' => 'fa-box-open'];

    protected $fillable = ['type', 'message', 'link', 'mark', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public static function ready(): bool
    {
        return SchemaCache::has('admin_notices');
    }

    /** $mark: the same news is told once. Never stops what the caller is doing. */
    public static function tell(string $type, string $message, ?string $link = null, ?string $mark = null): void
    {
        if (!self::ready()) {
            return;
        }
        rescue(function () use ($type, $message, $link, $mark) {
            $row = ['type' => $type, 'message' => mb_substr($message, 0, 500), 'link' => $link];
            $mark ? self::insertOrIgnore($row + ['mark' => mb_substr($mark, 0, 120), 'created_at' => now(), 'updated_at' => now()]) : self::create($row);
        });
    }

    public static function unread()
    {
        return self::whereNull('read_at')->latest('id');
    }
}
