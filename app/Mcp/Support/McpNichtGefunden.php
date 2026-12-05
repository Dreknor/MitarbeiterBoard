<?php

namespace App\Mcp\Support;

use RuntimeException;

/**
 * „Nicht gefunden“ und „kein Zugriff“ sehen nach außen gleich aus – niemand soll
 * herausfinden können, ob ein Datensatz existiert.
 */
class McpNichtGefunden extends RuntimeException
{
    public const MELDUNG = 'Nicht gefunden oder kein Zugriff.';

    public function __construct(string $grund = '')
    {
        parent::__construct($grund !== '' ? $grund : self::MELDUNG);
    }
}
