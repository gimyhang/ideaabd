<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\PrivateDocs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Moves identity documents uploaded before they were kept privately (public/storage/documents/nid,
 * public/storage/kyc_documents) to the private disk. Safe to run again: moved files are skipped.
 */
class SecurePrivateDocuments extends Command
{
    protected $signature = 'privacy:secure-documents {--dry-run : Only count, move nothing}';

    protected $description = 'Move uploaded NID / KYC documents off the public disk';

    public function handle(): int
    {
        $moved = 0;
        $dry = (bool) $this->option('dry-run');

        User::query()->whereNotNull('reg_data')->select(['id', 'reg_data'])->chunkById(200, function ($users) use (&$moved, $dry) {
            foreach ($users as $user) {
                $reg = (array) $user->reg_data;
                $stored = $reg['nid_file'] ?? null;
                if (! is_string($stored) || $stored === '' || PrivateDocs::isPrivate($stored)) {
                    continue;
                }
                $moved++;
                if ($dry) {
                    continue;
                }
                $reg['nid_file'] = PrivateDocs::secure($stored);
                $user->forceFill(['reg_data' => $reg])->saveQuietly();
            }
        });

        // Files left in the old public folders that no user row points to any more.
        $orphans = 0;
        foreach (['documents/nid', 'kyc_documents'] as $dir) {
            foreach (Storage::disk('public')->allFiles($dir) as $file) {
                $orphans++;
                if (! $dry) {
                    Storage::disk('local')->put('documents/orphaned/' . basename($file), Storage::disk('public')->get($file));
                    Storage::disk('public')->delete($file);
                }
            }
        }

        $this->info(($dry ? 'Would move' : 'Moved') . " {$moved} document(s) and {$orphans} unlinked file(s) to private storage.");

        return self::SUCCESS;
    }
}
