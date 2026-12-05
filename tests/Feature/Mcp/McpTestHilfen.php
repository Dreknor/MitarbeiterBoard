<?php

namespace Tests\Feature\Mcp;

use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpTokenService;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;

/**
 * Hilfen für MCP-Tests: Person mit Rechten, Token, JSON-RPC-Aufrufe über HTTPS.
 */
trait McpTestHilfen
{
    protected function mcpAn(): void
    {
        app(McpEinstellungen::class)->speichern('mcp_aktiv', '1');
    }

    protected function mcpNutzer(string ...$rechte): User
    {
        $user = User::factory()->create();
        $rechte = ['use mcp', ...$rechte];

        foreach ($rechte as $recht) {
            Permission::findOrCreate($recht, 'web');
        }

        $user->givePermissionTo($rechte);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    protected function mcpToken(User $user, int $minuten = 1440): string
    {
        return app(McpTokenService::class)->erstellen($user, 'Test', $minuten);
    }

    protected function mcpAnfrage(?string $token, string $methode, array $params = [], array $header = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        // Je Anfrage frische Einstellungen/Protokoll-Puffer (scoped wie im echten Betrieb)
        $this->app->forgetScopedInstances();

        $header = ['Accept' => 'application/json, text/event-stream', ...$header];
        if ($token !== null) {
            $header['Authorization'] = 'Bearer '.$token;
        }

        return $this->withHeaders($header)->postJson('https://localhost/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $methode,
            'params' => (object) $params,
        ]);
    }

    protected function mcpTool(?string $token, string $tool, array $argumente = []): TestResponse
    {
        return $this->mcpAnfrage($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $argumente]);
    }

    /** Strukturierte Antwort eines erfolgreichen Tool-Aufrufs. */
    protected function mcpErgebnis(TestResponse $response): array
    {
        $response->assertOk();
        $this->assertFalse((bool) $response->json('result.isError'), 'Tool meldet Fehler: '.json_encode($response->json('result.content')));

        return (array) $response->json('result.structuredContent');
    }

    protected function mcpFehlertext(TestResponse $response): string
    {
        $response->assertOk();
        $this->assertTrue((bool) $response->json('result.isError'), 'Fehler erwartet: '.$response->getContent());

        return (string) $response->json('result.content.0.text');
    }

    /** @return list<string> */
    protected function mcpToolNamen(string $token): array
    {
        return collect($this->mcpAnfrage($token, 'tools/list')->assertOk()->json('result.tools'))->pluck('name')->all();
    }
}
