<?php

namespace App\Jobs\Arbeitsblaetter;

use App\Models\Arbeitsblaetter\AngepasstesBlatt;
use App\Services\Arbeitsblaetter\AngepasstesBlattService;
use App\Services\Arbeitsblaetter\Ki\AbErkenner;
use App\Services\Arbeitsblaetter\Ki\AbErkennung;
use App\Services\Arbeitsblaetter\Ki\AbErkennungFehler;
use App\Services\Arbeitsblaetter\Ki\ErkennerVorgaben;
use App\Support\AbStruktur;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * KI-Erkennung eines Blatts (3 Versuche mit Backoff bei vorübergehenden Fehlern).
 * Endgültiger Fehler → Status `fehler` + Benachrichtigung; manuell geht es im Editor weiter.
 */
class AbBlattErkennen implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @param  int|null  $basisVersion  Version des Blatts beim Start: Ist sie bei der Übernahme
     *                                  unverändert, ersetzt das Ergebnis die vorhandenen Bausteine;
     *                                  wurde inzwischen gespeichert, wird angehängt.
     */
    public function __construct(public int $blattId, public ?int $userId = null, public ?int $basisVersion = null)
    {
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AngepasstesBlattService $service, AbErkenner $erkenner): void
    {
        $blatt = AngepasstesBlatt::find($this->blattId);
        if (! $blatt || $blatt->status !== AngepasstesBlatt::ERKENNUNG) {
            return;
        }

        if ($this->synchron()) {
            // läuft ohne Worker nach der Antwort im Web-Prozess – nicht am PHP-Zeitlimit scheitern
            @set_time_limit(0);
            @ignore_user_abort(true);
        }

        // lange Blätter abschnittsweise erkennen (sonst sprengen sie die Antwortlänge der Modelle)
        $erkenner = new \App\Services\Arbeitsblaetter\Ki\SeitenweiseErkenner($erkenner);

        \App\Services\Arbeitsblaetter\Ki\KiProtokoll::fuer($blatt->id);
        try {
            $this->erkennen($blatt, $service, $erkenner);
        } finally {
            \App\Services\Arbeitsblaetter\Ki\KiProtokoll::fuer(null);
        }
    }

    private function erkennen(AngepasstesBlatt $blatt, AngepasstesBlattService $service, AbErkenner $erkenner): void
    {
        $pausen = (array) config('arbeitsblaetter.ki.wiederholung_sekunden', [5, 15]);
        $versuch = 0;
        while (true) {
            try {
                $erkennung = $erkenner->erkennen($service->seitenFuerErkennung($blatt), $blatt->textebene);
                break;
            } catch (AbErkennungFehler $e) {
                if (! $e->wiederholbar) {
                    $service->erkennungFehlgeschlagen($blatt, $e->getMessage());

                    return;
                }

                if ($this->synchron()) {
                    // Ohne Queue-Worker wird release() verworfen – deshalb hier direkt erneut versuchen
                    if ($versuch >= count($pausen)) {
                        $service->erkennungFehlgeschlagen($blatt, $e->getMessage().' (nach '.($versuch + 1).' Versuchen)');

                        return;
                    }
                    $service->erkennungHinweis($blatt, $e->getMessage().' Neuer Versuch …');
                    sleep(max(0, (int) $pausen[$versuch]));
                    $versuch++;
                    if (AngepasstesBlatt::whereKey($blatt->id)->value('status') !== AngepasstesBlatt::ERKENNUNG) {
                        return; // inzwischen abgebrochen
                    }

                    continue;
                }

                if ($this->attempts() < $this->tries) {
                    $warten = $this->backoff()[$this->attempts() - 1] ?? 300;
                    $service->erkennungHinweis($blatt, $e->getMessage().' Neuer Versuch in '.max(1, (int) round($warten / 60)).' Minute(n).');
                    $this->release($warten);

                    return;
                }
                $service->erkennungFehlgeschlagen($blatt, $e->getMessage().' (nach '.$this->tries.' Versuchen)');

                return;
            }
        }

        $erkennung = $this->vollstaendigkeitPruefen($blatt, $service, $erkenner, $erkennung);
        $erkennung = $this->gutachtenEinholen($blatt, $service, $erkenner, $erkennung);

        if (AngepasstesBlatt::whereKey($blatt->id)->value('status') !== AngepasstesBlatt::ERKENNUNG) {
            return; // während der Erkennung abgebrochen – Ergebnis verwerfen
        }
        $service->erkennungUebernehmen($blatt, $erkennung, $this->userId, $this->basisVersion);
    }

    /**
     * Wirkt das Ergebnis unvollständig (zu wenige Bausteine, viel weniger Text als die Textebene),
     * wird einmal neu angefragt und das umfangreichere Ergebnis genommen. Bleibt es unvollständig,
     * bekommt die Lehrkraft einen Hinweis im Editor.
     */
    private function vollstaendigkeitPruefen(AngepasstesBlatt $blatt, AngepasstesBlattService $service, AbErkenner $erkenner, AbErkennung $erkennung): AbErkennung
    {
        $seiten = max(1, (int) ($blatt->ki_seiten ?: $erkennung->seiten));
        // Lehrkraft-Material: dass (fast) nichts für das Kind übrig bleibt, ist dann richtig – keine Nachfrage
        $material = ErkennerVorgaben::lehrkraftMaterial($blatt->textebene, $erkennung->struktur);
        $luecken = $material ? [] : ErkennerVorgaben::unvollstaendig($erkennung->struktur, $seiten, $blatt->textebene);
        if ($luecken && config('arbeitsblaetter.ki.nachfragen', true)) {
            try {
                $service->erkennungHinweis($blatt, 'Das Ergebnis wirkt unvollständig – es wird ein zweites Mal erkannt …');
                $nachfrage = method_exists($erkenner, 'nachfrageErkenner') ? ($erkenner->nachfrageErkenner() ?? $erkenner) : $erkenner;
                $zweite = $nachfrage->erkennen($service->seitenFuerErkennung($blatt), $blatt->textebene);
                $umfang = fn (AbErkennung $e) => mb_strlen(AbStruktur::klartext($e->struktur)) + 20 * AbStruktur::anzahl($e->struktur['bausteine']);
                $besser = $umfang($zweite) > $umfang($erkennung) ? $zweite : $erkennung;
                $erkennung = new AbErkennung(
                    $besser->struktur, $besser->seiten, $erkennung->kostenCent + $zweite->kostenCent,
                    $besser->anbieter, $besser->modell, array_values(array_unique(array_merge($erkennung->hinweise, $zweite->hinweise))),
                );
                $luecken = ErkennerVorgaben::unvollstaendig($erkennung->struktur, $seiten, $blatt->textebene);
            } catch (AbErkennungFehler) {
                // erstes Ergebnis behalten
            }
        }

        if (! $luecken && ! $material) {
            return $erkennung;
        }

        return new AbErkennung($erkennung->struktur, $erkennung->seiten, $erkennung->kostenCent, $erkennung->anbieter, $erkennung->modell,
            array_merge($erkennung->hinweise, $material, $luecken, $luecken ? ['Bitte fehlende Teile ergänzen oder „Erkennen“ erneut starten.'] : []));
    }

    /**
     * Unabhängiger KI-Gutachter (Einstellung „ab_ki_gutachten“, Standard an): prüft das Ergebnis gegen die
     * Originalseiten, übernimmt seine Korrektur (wenn sie nichts Wesentliches verliert) und gibt die Befunde
     * als Hinweise an die Lehrkraft. Scheitert er, bleibt die Erkennung unverändert – mit Hinweis.
     */
    private function gutachtenEinholen(AngepasstesBlatt $blatt, AngepasstesBlattService $service, AbErkenner $erkenner, AbErkennung $erkennung): AbErkennung
    {
        $gutachter = match (true) {
            $erkenner instanceof \App\Services\Arbeitsblaetter\Ki\SeitenweiseErkenner => $erkenner->gutachter(),
            $erkenner instanceof \App\Services\Arbeitsblaetter\Ki\AbGutachter && $erkenner->gutachterBereit() => $erkenner,
            default => null,
        };
        if (! $gutachter || ! \App\Services\Arbeitsblaetter\Ki\AbGutachten::aktiv() || empty($erkennung->struktur['bausteine'])) {
            return $erkennung;
        }
        if (AngepasstesBlatt::whereKey($blatt->id)->value('status') !== AngepasstesBlatt::ERKENNUNG) {
            return $erkennung;
        }

        $service->erkennungHinweis($blatt, 'Erkannt – ein KI-Gutachter prüft das Ergebnis gegen das Original …');
        $start = microtime(true);
        try {
            $g = $gutachter->gutachten($service->seitenFuerErkennung($blatt), $erkennung->struktur, $blatt->textebene);
        } catch (AbErkennungFehler $e) {
            $this->gutachtenProtokollieren($blatt, $erkennung, null, $start, $e->getMessage());

            return new AbErkennung($erkennung->struktur, $erkennung->seiten, $erkennung->kostenCent, $erkennung->anbieter, $erkennung->modell,
                array_merge($erkennung->hinweise, ['Der KI-Gutachter konnte das Ergebnis nicht prüfen ('.$e->getMessage().') – bitte selbst gegen das Original prüfen.']));
        }
        $this->gutachtenProtokollieren($blatt, $erkennung, $g, $start);

        return new AbErkennung(
            $g->struktur ?? $erkennung->struktur,
            $erkennung->seiten,
            $erkennung->kostenCent + $g->kostenCent,
            $erkennung->anbieter,
            $erkennung->modell,
            array_values(array_unique(array_merge($g->hinweise(), $erkennung->hinweise))),
        );
    }

    /**
     * Gutachter-Log für die Weiterentwicklung (ab_gutachten_log): Befunde, Struktur vor/nach, Modelle, Prompt-Versionen.
     * Ein Fehler beim Schreiben hält die Erkennung nie auf.
     */
    private function gutachtenProtokollieren(AngepasstesBlatt $blatt, AbErkennung $erkennung, ?\App\Services\Arbeitsblaetter\Ki\AbGutachten $g, float $start, ?string $fehler = null): void
    {
        try {
            $befunde = $g?->befunde ?? [];
            $zaehlen = fn (string $schwere) => count(array_filter($befunde, fn ($b) => $b['schwere'] === $schwere));
            \App\Models\Arbeitsblaetter\AbGutachtenLog::create([
                'blatt_id' => $blatt->id,
                'anbieter' => $erkennung->anbieter,
                'erkennung_modell' => mb_substr($erkennung->modell, 0, 100),
                'gutachter_modell' => $g ? mb_substr($g->modell, 0, 100) : null,
                'erkennung_prompt' => ErkennerVorgaben::promptVersion(ErkennerVorgaben::PROMPT),
                'gutachter_prompt' => $g?->prompt,
                'seiten' => max(1, (int) ($blatt->ki_seiten ?: $erkennung->seiten)),
                'ergebnis' => match (true) {
                    $g === null => \App\Models\Arbeitsblaetter\AbGutachtenLog::FEHLER,
                    $g->struktur !== null => \App\Models\Arbeitsblaetter\AbGutachtenLog::KORRIGIERT,
                    $g->korrekturVerworfen => \App\Models\Arbeitsblaetter\AbGutachtenLog::VERWORFEN,
                    default => \App\Models\Arbeitsblaetter\AbGutachtenLog::OK,
                },
                'befunde_kritisch' => $zaehlen('kritisch'),
                'befunde_wichtig' => $zaehlen('wichtig'),
                'befunde_klein' => $zaehlen('klein'),
                'befunde' => $befunde,
                'bausteine_vorher' => AbStruktur::anzahl($erkennung->struktur['bausteine'] ?? []),
                'bausteine_nachher' => $g?->struktur ? AbStruktur::anzahl($g->struktur['bausteine']) : null,
                'struktur_vorher' => $erkennung->struktur,
                'struktur_nachher' => $g?->struktur,
                'kosten_cent' => $g?->kostenCent ?? 0,
                'dauer_ms' => (int) round((microtime(true) - $start) * 1000),
                'fehler' => $fehler ? mb_substr($fehler, 0, 1000) : null,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gutachter-Log konnte nicht geschrieben werden', ['blatt' => $blatt->id, 'fehler' => $e->getMessage()]);
        }
    }

    /** Läuft der Auftrag ohne Queue-Worker (QUEUE_CONNECTION=sync bzw. dispatchSync)? */
    private function synchron(): bool
    {
        return $this->job === null || $this->job instanceof \Illuminate\Queue\Jobs\SyncJob;
    }

    public function failed(\Throwable $e): void
    {
        $blatt = AngepasstesBlatt::find($this->blattId);
        if ($blatt && $blatt->status === AngepasstesBlatt::ERKENNUNG) {
            app(AngepasstesBlattService::class)->erkennungFehlgeschlagen($blatt, 'Die Erkennung ist fehlgeschlagen.');
        }
    }
}
