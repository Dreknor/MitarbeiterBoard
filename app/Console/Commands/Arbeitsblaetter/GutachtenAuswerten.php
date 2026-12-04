<?php

namespace App\Console\Commands\Arbeitsblaetter;

use App\Models\Arbeitsblaetter\AbGutachtenLog;
use App\Services\Arbeitsblaetter\Ki\ErkennerVorgaben;
use Illuminate\Console\Command;

/**
 * Wertet das Gutachter-Log aus (Weiterentwicklung von Erkennung und Prompt): wie oft der Gutachter korrigiert,
 * welche Fehlerarten die Erkennung macht, häufigste Befunde, Unterschiede je Modell/Prompt-Version.
 * Mit --export entsteht eine JSONL-Datei (eine Begutachtung je Zeile, inkl. Struktur vor/nach) zur Analyse.
 */
class GutachtenAuswerten extends Command
{
    protected $signature = 'arbeitsblaetter:gutachten-auswerten
        {--tage=30 : Zeitraum in Tagen}
        {--prompt= : nur diese Erkennungs-Prompt-Version}
        {--export= : Pfad einer JSONL-Datei für die Rohdaten}
        {--ohne-struktur : im Export Struktur vor/nach weglassen}';

    protected $description = 'Wertet die Befunde des KI-Gutachters der Angepassten Arbeitsblätter aus (optional JSONL-Export)';

    public function handle(): int
    {
        $tage = max(1, (int) $this->option('tage'));
        $abfrage = AbGutachtenLog::query()->where('created_at', '>=', now()->subDays($tage))
            ->when($this->option('prompt'), fn ($q, $p) => $q->where('erkennung_prompt', $p));
        $eintraege = $abfrage->orderBy('id')->get();

        $this->info('Gutachter-Log der letzten '.$tage.' Tage: '.$eintraege->count().' Begutachtungen');
        if ($eintraege->isEmpty()) {
            return self::SUCCESS;
        }

        $anzahl = $eintraege->count();
        $this->table(['Ergebnis', 'Anzahl', 'Anteil'], $eintraege->groupBy('ergebnis')->map(fn ($g, $e) => [$e, $g->count(), round($g->count() / $anzahl * 100).' %'])->values());
        $this->line(sprintf('Kosten: %.2f € · Ø Dauer: %d s · Seiten: %d',
            $eintraege->sum('kosten_cent') / 100, (int) round($eintraege->avg('dauer_ms') / 1000), $eintraege->sum('seiten')));

        $befunde = $eintraege->flatMap(fn ($e) => $e->befunde ?? []);
        $this->newLine();
        $this->info('Befunde: '.$befunde->count().' (Ø '.round($befunde->count() / $anzahl, 1).' je Blatt)');
        $zeilen = [];
        foreach (ErkennerVorgaben::BEFUND_KATEGORIEN as $kategorie => $label) {
            $teil = $befunde->where('kategorie', $kategorie);
            if ($teil->isNotEmpty()) {
                $zeilen[] = [$label, $teil->where('schwere', 'kritisch')->count(), $teil->where('schwere', 'wichtig')->count(), $teil->where('schwere', 'klein')->count(), $teil->count()];
            }
        }
        $this->table(['Kategorie', 'kritisch', 'wichtig', 'klein', 'gesamt'], $zeilen);

        // häufigste Befunde: Zahlen und Anführungen entfernt, damit gleiche Fehlerbilder zusammenfallen
        $muster = $befunde->map(fn ($b) => ($b['kategorie'] ?? 'sonstiges').': '.mb_strimwidth(trim(preg_replace(['/„[^“]*“|"[^"]*"/u', '/\d+([.,]\d+)?/u', '/\s+/u'], ['„…“', '#', ' '], $b['text']) ?? ''), 0, 110, '…'))
            ->countBy()->sortDesc()->take(15);
        $this->newLine();
        $this->info('Häufigste Befunde');
        $this->table(['Anzahl', 'Befund (vereinfacht)'], $muster->map(fn ($n, $t) => [$n, $t])->values());

        $this->newLine();
        $this->info('Je Erkennungsmodell und Prompt-Version');
        $this->table(['Modell', 'Prompt', 'Blätter', 'korrigiert', 'Ø Befunde', 'Ø kritisch'],
            $eintraege->groupBy(fn ($e) => $e->erkennung_modell.'|'.$e->erkennung_prompt)->map(fn ($g, $k) => [
                explode('|', $k)[0], explode('|', $k)[1] ?: '–', $g->count(),
                round($g->where('ergebnis', AbGutachtenLog::KORRIGIERT)->count() / $g->count() * 100).' %',
                round($g->avg(fn ($e) => count($e->befunde ?? [])), 1),
                round($g->avg('befunde_kritisch'), 1),
            ])->values());

        if ($pfad = $this->option('export')) {
            $datei = fopen($pfad, 'w');
            if (! $datei) {
                $this->error('Datei kann nicht geschrieben werden: '.$pfad);

                return self::FAILURE;
            }
            foreach ($eintraege as $e) {
                $zeile = $e->only(['id', 'blatt_id', 'created_at', 'anbieter', 'erkennung_modell', 'gutachter_modell', 'erkennung_prompt', 'gutachter_prompt',
                    'seiten', 'ergebnis', 'befunde', 'bausteine_vorher', 'bausteine_nachher', 'kosten_cent', 'dauer_ms', 'fehler']);
                if (! $this->option('ohne-struktur')) {
                    $zeile['struktur_vorher'] = $e->struktur_vorher;
                    $zeile['struktur_nachher'] = $e->struktur_nachher;
                }
                fwrite($datei, json_encode($zeile, JSON_UNESCAPED_UNICODE)."\n");
            }
            fclose($datei);
            $this->newLine();
            $this->info('Export: '.$pfad.' ('.$eintraege->count().' Zeilen)');
        }

        return self::SUCCESS;
    }
}
