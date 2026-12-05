<?php

use App\Http\Middleware\McpLesemodus;
use App\Http\Middleware\McpZugang;
use App\Mcp\MitarbeiterBoardServer;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| MCP-Server (read-only) – geladen von laravel/mcp, ohne web/api-Gruppe
|--------------------------------------------------------------------------
| Keine Session, keine Cookies, kein CORS. Zugang nur mit eigenem MCP-Token (Ability „mcp“)
| und Recht „use mcp“ (McpZugang), jeder Aufruf in einer zurückgerollten Transaktion
| (McpLesemodus). Siehe AGENTS.md → MCP-Server.
*/

Mcp::web('/mcp', MitarbeiterBoardServer::class)
    ->middleware([McpZugang::class, McpLesemodus::class])
    ->name('mcp');
