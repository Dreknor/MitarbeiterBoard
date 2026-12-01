<?php

namespace App\Exports;

use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageFrage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ergebnisse einer Umfrage als Excel. Daten aus UmfrageService::ergebnisse() –
 * Namen nur, wenn die exportierende Person sie sehen darf; anonyme Freitexte gemischt.
 * Oben stehen die Kopfdaten, darunter eine Zeile je Antwortmöglichkeit mit Zahlen
 * (Anzahl, Anteil in % der Beantwortenden), damit sich in Excel weiterrechnen lässt.
 */
class UmfrageErgebnisseExport implements FromArray, ShouldAutoSize, WithTitle, WithStrictNullComparison, WithStyles
{
    /** @param array{teilgenommen: int, berechtigt: int} $stand */
    public function __construct(private readonly Umfrage $umfrage, private readonly array $ergebnisse, private readonly array $stand)
    {
    }

    public function array(): array
    {
        $u = $this->umfrage;
        $namen = $this->ergebnisse['namen'];

        $zeilen = [
            ['Umfrage', $u->titel],
            ['Thema', $u->theme?->theme],
            ['Art', $u->anonym ? 'anonym' : ($namen ? 'namentlich (mit Namen)' : 'namentlich (Summen ohne Namen)')],
            ['Zeitraum', $u->start_at->format('d.m.Y H:i').' – '.($u->endeZeitpunkt()?->format('d.m.Y H:i') ?? 'offen').' ('.$u->statusLabel().')'],
            ['Teilnahme', $this->stand['teilgenommen'].' von '.$this->stand['berechtigt'].' Teilnahmeberechtigten'],
            ['Ausgewertete Teilnahmen', $this->ergebnisse['teilnahmen']],
            ['Stand', now()->format('d.m.Y H:i')],
        ];
        if ($u->texte_geaendert_at) {
            $zeilen[] = ['Hinweis', 'Texte nach den ersten Antworten geändert am '.$u->texte_geaendert_at->format('d.m.Y H:i').' (Antwortmöglichkeiten unverändert)'];
        }
        $zeilen[] = [];

        $kopf = ['Nr.', 'Frage', 'Art', 'Antwort', 'Anzahl', 'Anteil (%)', 'Beantwortet von'];
        if ($namen) {
            $kopf[] = 'Namen';
        }
        $zeilen[] = $kopf; // Zeile 9 bzw. 10 – siehe styles()

        foreach ($this->ergebnisse['fragen'] as $nr => $frage) {
            $basis = [$nr + 1, $frage['text'], UmfrageFrage::TYPEN[$frage['typ']] ?? $frage['typ']];
            $zeile = function (string $antwort, ?int $anzahl, ?int $prozent, ?string $namenText) use ($basis, $frage, $namen) {
                $z = array_merge($basis, [$antwort, $anzahl, $prozent, $frage['antworten']]);
                if ($namen) {
                    $z[] = $namenText ?? '';
                }

                return $z;
            };

            if ($frage['skala']) {
                foreach ($frage['skala']['verteilung'] as $v) {
                    $zeilen[] = $zeile((string) $v['wert'], $v['anzahl'], $v['prozent'], $namen ? implode(', ', $v['namen'] ?? []) : null);
                }
                $durchschnitt = $zeile('Durchschnitt', null, null, null);
                $durchschnitt[4] = $frage['skala']['mittel'];
                $zeilen[] = $durchschnitt;
            } elseif (! empty($frage['optionen'])) {
                foreach ($frage['optionen'] as $o) {
                    $zeilen[] = $zeile($o['text'], $o['anzahl'], $o['prozent'], $namen ? implode(', ', $o['namen'] ?? []) : null);
                }
                foreach ($frage['sonstiges'] as $t) {
                    $zeilen[] = $zeile('Sonstiges: '.$t['text'], null, null, $t['name']);
                }
            } else {
                foreach ($frage['texte'] as $t) {
                    $zeilen[] = $zeile($t['text'], null, null, $t['name']);
                }
            }
            if ($frage['ohne_angabe'] > 0) {
                $zeilen[] = $zeile('(keine Angabe)', $frage['ohne_angabe'], null, null);
            }
        }

        return $zeilen;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            'A1:A8' => ['font' => ['bold' => true]],
            ($this->umfrage->texte_geaendert_at ? 10 : 9) => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return $this->umfrage->anonym ? 'Ergebnisse (anonym)' : 'Ergebnisse';
    }
}
