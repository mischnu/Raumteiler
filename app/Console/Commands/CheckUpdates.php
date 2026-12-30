<?php

namespace App\Console\Commands;

use App\Installation\Updates;
use Illuminate\Console\Command;

class CheckUpdates extends Command
{
    protected $signature = 'raumteiler:check-updates';

    protected $description = 'Sucht nach einer neuen Version und löscht alte Datenbank-Sicherungen (nur Webhoster)';

    public function handle(Updates $updates): int
    {
        if (! $updates->supported()) {
            $this->info('Diese Installation wird nicht über die App aktualisiert.');

            return self::SUCCESS;
        }
        $updates->check();
        $updates->pruneBackups();
        $this->info($updates->status()['error'] ?? 'Neue Version: '.($updates->available()['version'] ?? 'keine'));

        return self::SUCCESS;
    }
}
