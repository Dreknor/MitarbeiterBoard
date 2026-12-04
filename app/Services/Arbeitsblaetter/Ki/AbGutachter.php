<?php

namespace App\Services\Arbeitsblaetter\Ki;

/**
 * KI-Gutachter: prüft eine erkannte Struktur unabhängig gegen die Originalseiten (Vollständigkeit,
 * Abschreibfehler, Zuordnung, sehgerechte Form) und liefert Befunde und – falls nötig – eine korrigierte
 * Struktur. Läuft nach der Erkennung, abschaltbar über die Einstellung `ab_ki_gutachten`.
 */
interface AbGutachter
{
    public function gutachterBereit(): bool;

    /**
     * @param  array<int, array{inhalt: string, mime: string}>  $seiten
     */
    public function gutachten(array $seiten, array $struktur, ?string $textHinweis = null): AbGutachten;
}
