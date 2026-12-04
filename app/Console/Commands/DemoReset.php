<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Day 50 — wipe the synthetic demo data (see DemoSeeder).
 *
 *   php artisan demo:reset          # asks for confirmation
 *   php artisan demo:reset --force  # no prompt (scripts/tests)
 *
 * Deletes the demo organization (documents, chunks,
 * conversations, messages, usage rows and memberships cascade
 * with it), the stored demo files, and the demo user when it
 * has no other organizations left. Real user data is never
 * touched: the wipe keys only on the demo org slug and the
 * demo user email.
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset {--force : Skip the confirmation prompt}';

    protected $description = 'Delete the synthetic demo organization, user, and files created by DemoSeeder';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm(
            'Delete the demo organization, demo user, and demo files? Real data is not affected.'
        )) {
            $this->info('Aborted — demo data was left in place.');

            return self::SUCCESS;
        }

        DemoSeeder::wipe();

        $this->info('Demo data removed. Re-seed with: php artisan db:seed --class=DemoSeeder');

        return self::SUCCESS;
    }
}
