<?php

namespace App\Exports;

use App\Models\Umfragen\Umfrage;
use App\Models\Umfragen\UmfrageFrage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Ergebnisse einer Umfrage als Excel. Daten aus UmfrageService::ergebnisse() –
 * Namen nur, wenn die exportierende Person sie sehen darf; anonyme Freitexte gemischt.
 */
class UmfrageErgebnisseExport implements FromArray, WithHeadings, ShouldAutoSize, WithTitle
{
    public function __construct(private readonly Umfrage $umfrage, private readonly array $ergebnisse)
    {
    }

    public function array(): array
    {
        $zeilen = [];
        $namen = $this->ergebnisse['namen'];

        foreach ($this->ergebnisse['fragen'] as $nr => $frage) {
            $titel = ($nr + 1).'. '.$frage['text'];
            $typ = UmfrageFrage::TYPEN[$frage['typ']] ?? $frage['typ'];

            if ($frage['skala']) {
                foreach ($frage['skala']['verteilung'] as $v) {
                    $zeilen[] = $this->zeile($titel, $typ, (string) $v['wert'], $v['anzahl'], $v['prozent'], $namen ? implode(', ', $v['namen'] ?? []) : null);
                }
                $zeilen[] = $this->zeile($titel, $typ, 'Durchschnitt', $frage['skala']['mittel'] !== null ? str_replace('.', ',', (string) $frage['skala']['mittel']) : '–', null, null);
            } elseif (! empty($frage['optionen'])) {
                foreach ($frage['optionen'] as $o) {
                    $zeilen[] = $this->zeile($titel, $typ, $o['text'], $o['anzahl'], $o['prozent'], $namen ? implode(', ', $o['namen'] ?? []) : null);
                }
                foreach ($frage['sonstiges'] as $t) {
                    $zeilen[] = $this->zeile($titel, $typ, 'Sonstiges: '.$t['text'], null, null, $t['name']);
                }
            } else {
                foreach ($frage['texte'] as $t) {
                    $zeilen[] = $this->zeile($titel, $typ, $t['text'], null, null, $t['name']);
                }
                if (empty($frage['texte'])) {
                    $zeilen[] = $this->zeile($titel, $typ, '(keine Antworten)', null, null, null);
                }
            }
        }

        return $zeilen;
    }

    private function zeile(string $frage, string $typ, string $antwort, $anzahl, $prozent, ?string $namen): array
    {
        $zeile = [$frage, $typ, $antwort, $anzahl ?? '', $prozent !== null ? $prozent.' %' : ''];
        if ($this->ergebnisse['namen']) {
            $zeile[] = $namen ?? '';
        }

        return $zeile;
    }

    public function headings(): array
    {
        $kopf = ['Frage', 'Art', 'Antwort', 'Anzahl', 'Anteil'];
        if ($this->ergebnisse['namen']) {
            $kopf[] = 'Namen';
        }

        return $kopf;
    }

    public function title(): string
    {
        return $this->umfrage->anonym ? 'Ergebnisse (anonym)' : 'Ergebnisse';
    }
}
