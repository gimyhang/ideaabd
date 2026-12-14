<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\CoverSignature;
use Illuminate\Console\Command;

/** Fingerprints for every cover that has none (or changed), for "find a book from a cover photo". */
class BuildCoverSignatures extends Command
{
    protected $signature = 'books:cover-signatures {--fresh : make every fingerprint again}';

    protected $description = 'Build the cover fingerprints used by admin/books/scan';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            \Modules\Book\Models\Book::query()->update(['cover_sig' => null, 'cover_sig_of' => null]);
        }
        $made = 0;
        do {
            $r = CoverSignature::build(200);
            $made += $r['made'];
            $this->line("done {$r['done']} · left {$r['remaining']}");
        } while ($r['done'] > 0 && $r['remaining'] > 0);
        $this->info("Fingerprints made: {$made}");

        return self::SUCCESS;
    }
}
