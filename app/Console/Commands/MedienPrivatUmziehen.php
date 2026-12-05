<?php

namespace App\Console\Commands;

use App\Services\Medien\MedienUmzugService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Verschiebt Media-Library-Dateien von der öffentlichen Disk `public` auf die private Disk `medien`.
 * Läuft bei jedem Online-Update (config/updater.php) und in deploy.sh; ohne offene Dateien tut er nichts.
 */
class MedienPrivatUmziehen extends Command
{
    protected $signature = 'medien:privat-umziehen
        {--dry-run : Nur anzeigen, was verschoben würde}
        {--automatisch : Für Updater/Deploy: endet immer mit Exit 0, Probleme stehen im Log}';

    protected $description = 'Verschiebt hochgeladene Dateien (Media Library) von storage/app/public auf die private Disk „medien“';

    public function handle(MedienUmzugService $dienst): int
    {
        try {
            if (config('media-library.disk_name') === MedienUmzugService::QUELLE) {
                $this->warn('MEDIA_DISK=public in der .env: neue Uploads landen weiter öffentlich – bitte den Eintrag entfernen oder auf „medien“ setzen.');
            }

            $offen = $dienst->offen();
            if ($offen === 0) {
                $this->info('Keine Dateien auf der öffentlichen Disk – nichts zu tun.');

                return self::SUCCESS;
            }

            $this->info(($this->option('dry-run') ? '[Probelauf] ' : '')."{$offen} Datei(en) liegen noch auf der öffentlichen Disk.");

            $stand = $dienst->umziehen((bool) $this->option('dry-run'), fn (string $text) => $this->warn($text));

            $this->info(sprintf(
                'Verschoben: %d · nur Datenbank nachgezogen: %d · ohne Datei: %d · Fehler: %d',
                $stand['verschoben'], $stand['nachgezogen'], $stand['ohne_datei'], $stand['fehler']
            ));

            if ($stand['fehler'] > 0) {
                report(new \RuntimeException("medien:privat-umziehen: {$stand['fehler']} Datei(en) nicht verschoben."));

                return $this->option('automatisch') ? self::SUCCESS : self::FAILURE;
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error('Umzug abgebrochen: '.$e->getMessage());

            return $this->option('automatisch') ? self::SUCCESS : self::FAILURE;
        }
    }
}
