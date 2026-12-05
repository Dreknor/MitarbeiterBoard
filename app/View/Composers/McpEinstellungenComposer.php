<?php

namespace App\View\Composers;

use App\Mcp\MitarbeiterBoardServer;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpPruefung;
use Illuminate\View\View;

/**
 * Reiter „MCP“ in den Einstellungen (settings/MCP).
 */
class McpEinstellungenComposer
{
    public function __construct(private McpEinstellungen $einstellungen, private McpPruefung $pruefung)
    {
    }

    public function compose(View $view): void
    {
        $view->with([
            'mcpAktiv' => $this->einstellungen->aktiv(),
            'mcpTools' => collect(MitarbeiterBoardServer::TOOLS)->map(fn (string $klasse) => app($klasse))
                ->map(fn ($tool) => ['name' => $tool->name(), 'titel' => $tool->title(), 'beschreibung' => $tool->description()])
                ->values(),
            'mcpDeaktiviert' => $this->einstellungen->deaktivierteTools(),
            'mcpLimitMinute' => $this->einstellungen->limitMinute(),
            'mcpLimitTag' => $this->einstellungen->limitTag(),
            'mcpHinweis' => $this->einstellungen->hinweisText(),
            'mcpPunkte' => $this->pruefung->punkte(),
            'mcpEndpunkt' => url('/mcp'),
        ]);
    }
}
