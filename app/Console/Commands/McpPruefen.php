<?php

namespace App\Console\Commands;

use App\Services\Mcp\McpPruefung;
use Illuminate\Console\Command;

/**
 * Prüft die Einrichtung des MCP-Servers (HTTPS, Hauptschalter, Leseverbindung, Rechte).
 * Exit-Code 1, wenn etwas zu tun ist.
 */
class McpPruefen extends Command
{
    protected $signature = 'mcp:pruefen';

    protected $description = 'Prüft die Einrichtung des read-only MCP-Servers';

    public function handle(McpPruefung $pruefung): int
    {
        foreach ($pruefung->punkte() as $punkt) {
            match ($punkt['stufe']) {
                'ok' => $this->info('✓ '.$punkt['text']),
                'warnung' => $this->error('✗ '.$punkt['text']),
                default => $this->line('• '.$punkt['text']),
            };
        }

        return $pruefung->allesOk() ? self::SUCCESS : self::FAILURE;
    }
}
