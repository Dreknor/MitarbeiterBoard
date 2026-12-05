<?php

namespace App\View\Composers;

use App\Models\Mcp\McpProtokoll;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpTokenService;
use Illuminate\View\View;

/**
 * Mein Profil → Reiter „KI-Assistent (MCP)“: eigene Tokens, Hinweis, eigenes Zugriffsprotokoll.
 */
class McpProfilComposer
{
    public function __construct(private McpTokenService $tokens, private McpEinstellungen $einstellungen)
    {
    }

    public function compose(View $view): void
    {
        $user = auth()->user();

        $view->with([
            'mcpTokens' => $user ? $this->tokens->tokensFuer($user) : collect(),
            'mcpLaufzeiten' => (array) config('mcp_server.laufzeiten'),
            'mcpMaxTokens' => (int) config('mcp_server.max_tokens', 3),
            'mcpHinweis' => $this->einstellungen->hinweisText(),
            'mcpAktiv' => $this->einstellungen->aktiv(),
            'mcpEndpunkt' => url('/mcp'),
            'mcpProtokoll' => $user
                ? McpProtokoll::where('user_id', $user->id)->latest('id')->limit(50)->get()
                : collect(),
        ]);
    }
}
