<?php

namespace VentureDrake\LaravelCrm\Console\Commands;

use Illuminate\Console\Command;
use VentureDrake\LaravelCrm\Services\AutomationService;

/** Jalankan aturan otomasi terjadwal (lead tidak tersentuh, invoice jatuh tempo). Dijadwalkan tiap pagi 08:00. */
class AutomationRun extends Command
{
    protected $signature = 'laravelcrm:automation-run';

    protected $description = 'Jalankan aturan otomasi terjadwal CRM';

    public function handle(AutomationService $automation): int
    {
        $result = $automation->runScheduled();

        foreach ($result as $rule => $count) {
            $this->line("{$rule}: {$count} pengingat");
        }

        $this->info('Selesai.');

        return self::SUCCESS;
    }
}
