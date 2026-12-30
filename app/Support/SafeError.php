<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

/**
 * What a person may read about a failure. A reason our own code wrote ("মজুদ কম") is shown as it is; anything from the
 * database, a library or the file system goes to the log, because it names tables, paths and servers.
 */
final class SafeError
{
    public static function text(Throwable $e): string
    {
        $message = trim($e->getMessage());
        $ours = in_array($e::class, [\RuntimeException::class, \InvalidArgumentException::class, \DomainException::class, \LogicException::class, \Exception::class], true)
            || $e instanceof \Illuminate\Validation\ValidationException || str_starts_with($e::class, 'App\\') || str_starts_with($e::class, 'Modules\\');
        if ($ours && $message !== '' && mb_strlen($message) <= 400 && ! preg_match('~SQLSTATE|[A-Za-z]:[\\\\/]|/(home|var|usr|tmp|public_html)/|\.php\b~', $message)) {
            return $message;
        }
        $ref = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        logger()->error("[{$ref}] " . $e::class . ': ' . $message, ['at' => $e->getFile() . ':' . $e->getLine()]);

        return "ভেতরের একটি সমস্যা হয়েছে (নম্বর {$ref})। আবার চেষ্টা করুন।";
    }
}
