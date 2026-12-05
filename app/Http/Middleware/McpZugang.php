<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpProtokollService;
use App\Services\Mcp\McpTokenService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP-Server: Zugangsprüfung für POST /mcp – in dieser Reihenfolge:
 *
 * 1. kein Origin-Header (Browser-Anfragen/DNS-Rebinding) – kein CORS, keine Cookies
 * 2. nur HTTPS (config mcp_server.nur_https)
 * 3. Hauptschalter (Setting mcp_aktiv)
 * 4. Bearer-Token mit genau der Ability „mcp“, feste Laufzeit, nicht abgelaufen, Konto vorhanden
 * 5. Recht „use mcp“ – bei jeder Anfrage neu geprüft
 * 6. Rate-Limit je Token (Minute) und je Person (Tag)
 *
 * Danach steht die Person für den Rest der Anfrage fest (Auth::user()); Tools prüfen ihre
 * Modulrechte und Policies gegen genau diese Person. Antworten mit Status ≥ 500 werden durch
 * eine allgemeine Meldung ersetzt (keine Stacktraces, auch nicht mit APP_DEBUG).
 */
class McpZugang
{
    public function __construct(
        private McpTokenService $tokens,
        private McpEinstellungen $einstellungen,
        private McpProtokollService $protokoll,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has('Origin')) {
            return $this->fehler(403, 'Anfragen aus dem Browser sind nicht erlaubt.');
        }

        if (config('mcp_server.nur_https', true) && ! $request->secure()) {
            return $this->fehler(403, 'Der MCP-Server ist nur über HTTPS erreichbar.');
        }

        if (! $this->einstellungen->aktiv()) {
            return $this->fehler(503, 'Der MCP-Server ist abgeschaltet.');
        }

        $token = $this->tokens->pruefen($request->bearerToken());

        if (! $token) {
            return $this->fehler(401, 'Nicht authentifiziert.')
                ->header('WWW-Authenticate', 'Bearer realm="mcp"');
        }

        /** @var User $user */
        $user = $token->tokenable;
        $ip = $request->ip();

        if (! $user->can('use mcp')) {
            $this->protokoll->abgelehnt('Recht „use mcp“ fehlt', $user->id, $token->id, $ip);

            return $this->fehler(403, 'Keine Berechtigung für den MCP-Server.');
        }

        $minute = 'mcp-token:'.$token->id;
        $tag = 'mcp-user:'.$user->id;

        if (RateLimiter::tooManyAttempts($minute, $this->einstellungen->limitMinute())
            || RateLimiter::tooManyAttempts($tag, $this->einstellungen->limitTag())) {
            $this->protokoll->abgelehnt('Rate-Limit erreicht', $user->id, $token->id, $ip);

            return $this->fehler(429, 'Zu viele Anfragen. Bitte später erneut versuchen.');
        }

        RateLimiter::hit($minute, 60);
        RateLimiter::hit($tag, 86400);

        $token->forceFill(['last_used_at' => now()])->save();

        $user->withAccessToken($token);
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $this->protokoll->kontext($user->id, $token->id, $ip);

        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            return $this->fehler(500, 'Interner Fehler.');
        }

        return $response;
    }

    private function fehler(int $status, string $meldung): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32000, 'message' => $meldung],
        ], $status);
    }
}
