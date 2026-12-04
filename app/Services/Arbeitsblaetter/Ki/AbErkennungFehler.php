<?php

namespace App\Services\Arbeitsblaetter\Ki;

use RuntimeException;

/**
 * Erkennung fehlgeschlagen. `$wiederholbar` = vorübergehender Fehler (Netz, 429, 5xx),
 * `$status` = HTTP-Status (null = keine Antwort, z. B. Zeitüberschreitung).
 */
class AbErkennungFehler extends RuntimeException
{
    public const ZU_LANG = 'Das Blatt ist zu umfangreich für eine Erkennung. Bitte in mehreren Teilen erfassen.';

    /** Antwort an der Längengrenze abgebrochen – mit weniger Seiten je Anfrage kann es klappen. */
    public function zuLang(): bool
    {
        return $this->getMessage() === self::ZU_LANG;
    }

    public function __construct(string $meldung, public readonly bool $wiederholbar = false, public readonly ?int $status = null)
    {
        parent::__construct($meldung);
    }
}
