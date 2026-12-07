<?php

namespace App\Console\Commands\Personal;

use App\Models\personal\Roster;
use App\Services\Personal\Zeit\DienstKalenderService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Trägt Dienste nach, die noch nicht im Google-Kalender stehen – z. B. aus Plänen, die vor der
 * Korrektur angelegt/kopiert wurden, oder nachdem eine Person ihre Kalender-ID hinterlegt hat.
 */
class DienstplanGoogleKalender extends Command
{
    protected $signature = 'dienstplan:google-kalender
        {--ab= : Erste Woche (Datum, Standard: aktuelle Woche)}
        {--vorhandene : Auch bestehende Einträge aktualisieren (Titel mit Funktion, Zeiten)}';

    protected $description = 'Trägt fehlende Dienste aller Dienstpläne ab einer Woche in die hinterlegten Google-Kalender ein.';

    public function handle(DienstKalenderService $kalender): int
    {
        $ab = Carbon::parse($this->option('ab') ?: 'now')->startOfWeek()->startOfDay();

        $summe = ['eingetragen' => 0, 'fehler' => 0];
        Roster::where('type', '!=', 'template')
            ->whereDate('start_date', '>=', $ab->toDateString())
            ->orderBy('start_date')
            ->each(function (Roster $roster) use ($kalender, &$summe) {
                $ergebnis = $kalender->planAbgleichen($roster, (bool) $this->option('vorhandene'));
                $summe['eingetragen'] += $ergebnis['eingetragen'];
                $summe['fehler'] += $ergebnis['fehler'];
            });

        $this->info("Eingetragen/aktualisiert: {$summe['eingetragen']}, fehlgeschlagen: {$summe['fehler']} (ab {$ab->format('d.m.Y')}).");

        return $summe['fehler'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
