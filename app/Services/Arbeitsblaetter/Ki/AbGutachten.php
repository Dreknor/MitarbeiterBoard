<?php

namespace App\Services\Arbeitsblaetter\Ki;

/**
 * Ergebnis des KI-Gutachters. `$struktur` = korrigierte, normalisierte Struktur oder null (keine Änderung bzw.
 * Korrektur verworfen); `$befunde` = [['schwere' => kritisch|wichtig|klein, 'text' => …]].
 */
class AbGutachten
{
    public function __construct(
        public readonly ?array $struktur,
        public readonly array $befunde,
        public readonly float $kostenCent,
        public readonly string $modell,
        public readonly bool $korrekturVerworfen = false,
        public readonly ?string $prompt = null,
    ) {
    }

    /** Einstellung `ab_ki_gutachten` – ohne Eintrag an. */
    public static function aktiv(): bool
    {
        $wert = settings('ab_ki_gutachten');

        return $wert === null || $wert === '' || (bool) (int) $wert;
    }

    /** Befunde als Hinweise für die Lehrkraft (kritische zuerst). */
    public function hinweise(): array
    {
        $rang = ['kritisch' => 0, 'wichtig' => 1, 'klein' => 2];
        $befunde = $this->befunde;
        usort($befunde, fn ($a, $b) => ($rang[$a['schwere']] ?? 3) <=> ($rang[$b['schwere']] ?? 3));
        $hinweise = array_map(fn ($b) => 'Gutachten ('.$b['schwere'].'): '.$b['text'], $befunde);
        if ($this->struktur !== null) {
            array_unshift($hinweise, 'Der KI-Gutachter hat die Erkennung geprüft und korrigiert – die Befunde unten sind schon eingearbeitet, bitte kurz gegenlesen.');
        } elseif ($this->korrekturVerworfen) {
            array_unshift($hinweise, 'Der KI-Gutachter hat eine Korrektur vorgeschlagen, die zu viel Inhalt entfernt hätte – sie wurde nicht übernommen. Bitte die Befunde selbst prüfen.');
        }

        return $hinweise;
    }
}
