<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Console\Command;

/** For a lost phone with no spare codes left: run on the server itself. */
class TwoStepOff extends Command
{
    protected $signature = 'login:two-step-off {email}';

    protected $description = 'Switch off the second login step of one account';

    public function handle(): int
    {
        $user = User::where('email', strtolower((string) $this->argument('email')))->first();
        if (! $user) {
            $this->error('No account with this e-mail.');

            return self::FAILURE;
        }
        TwoStep::switchOff($user);
        $this->info('Switched off.');

        return self::SUCCESS;
    }
}
