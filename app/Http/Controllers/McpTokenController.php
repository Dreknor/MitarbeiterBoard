<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMcpTokenRequest;
use App\Services\Mcp\McpTokenService;
use Illuminate\Http\Request;

/**
 * Mein Profil → KI-Assistent (MCP): eigene MCP-Tokens erstellen und widerrufen.
 * Logik in App\Services\Mcp\McpTokenService.
 */
class McpTokenController extends Controller
{
    public function __construct(private McpTokenService $tokens)
    {
    }

    public function store(StoreMcpTokenRequest $request)
    {
        $klartext = $this->tokens->erstellen(
            $request->user(),
            $request->validated('name'),
            (int) $request->validated('laufzeit')
        );

        // Klartext nur einmalig anzeigen (Flash, nächster Request)
        return redirectBack('success', 'Das MCP-Token wurde erstellt. Kopieren Sie es jetzt – es wird nur einmal angezeigt.', '#mcp-tokens')
            ->with('mcpTokenPlain', $klartext)
            ->with('mcpTokenName', mb_substr((string) $request->validated('name'), 0, 100));
    }

    public function destroy(Request $request, int $token)
    {
        if (! $this->tokens->widerrufen($request->user(), $token)) {
            return redirectBack('warning', 'Token nicht gefunden.', '#mcp-tokens');
        }

        return redirectBack('success', 'Das MCP-Token wurde widerrufen.', '#mcp-tokens');
    }
}
