<?php

namespace App\Mcp\Support;

use Laravel\Mcp\Response;

/** Zusatzinhalte für Tool-Antworten (Response hat einen geschützten Konstruktor). */
class McpInhalt extends Response
{
    public static function eingebetteteDatei(string $daten, string $mimeType, string $uri): static
    {
        return new static(new EingebetteteDatei($daten, $mimeType, $uri));
    }
}
