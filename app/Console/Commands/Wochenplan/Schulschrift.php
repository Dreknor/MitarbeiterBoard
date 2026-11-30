<?php

namespace App\Console\Commands\Wochenplan;

use App\Services\Wochenplan\WpSchulschriftService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Schulausgangsschrift für die Wochenplan-PDFs bereitstellen – wie auf der Seite wp/einstellungen.
 *
 *   php artisan wochenplan:schulschrift                    Stand anzeigen
 *   php artisan wochenplan:schulschrift --laden            freie „Playwrite DE SAS“ (OFL) laden
 *   php artisan wochenplan:schulschrift --datei=/pfad.ttf  eigene, lizenzierte Schrift übernehmen
 *   php artisan wochenplan:schulschrift --entfernen
 */
class Schulschrift extends Command
{
    protected $signature = 'wochenplan:schulschrift
                            {--laden : Freie Schulausgangsschrift „Playwrite DE SAS“ (SIL Open Font License) laden}
                            {--datei= : Eigene TrueType-Datei (.ttf) übernehmen}
                            {--fett= : Optional: fetter Schnitt zur eigenen Datei}
                            {--entfernen : Installierte Schulausgangsschrift entfernen}';

    protected $description = 'Schulausgangsschrift für Wochenplan-PDFs laden, übernehmen oder entfernen';

    public function handle(WpSchulschriftService $service): int
    {
        try {
            if ($this->option('entfernen')) {
                $service->entfernen();
                $this->info('Schulausgangsschrift entfernt.');
            } elseif ($this->option('laden')) {
                $this->info('„'.$service->laden().'“ installiert.');
            } elseif ($datei = $this->option('datei')) {
                $fett = $this->option('fett');
                foreach (array_filter([$datei, $fett]) as $pfad) {
                    if (! is_file($pfad)) {
                        throw new RuntimeException('Datei nicht gefunden: '.$pfad);
                    }
                }
                $name = $service->hochladen(new UploadedFile($datei, basename($datei), null, null, true),
                    $fett ? new UploadedFile($fett, basename($fett), null, null, true) : null);
                $this->info('„'.$name.'“ installiert.');
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $stand = $service->stand();
        $this->line($stand['vorhanden']
            ? 'Installiert: '.$stand['name'].' ('.($stand['quelle'] === 'playwrite' ? 'Playwrite DE SAS, OFL' : 'eigene Datei').')'
            : 'Keine Schulausgangsschrift installiert – Pläne werden serifenlos gedruckt.');
        $this->line('Ordner: '.$stand['ordner']);

        return self::SUCCESS;
    }
}
