<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Tools\McpTool;
use App\Models\Mcp\McpProtokoll;
use App\Models\Mcp\McpTokenHinweis;
use App\Models\Post;
use App\Models\User;
use App\Services\Api\ApiTokenService;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpTokenService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * MCP-Server: Zugang (Token, Recht, Hauptschalter, HTTPS, Origin, Rate-Limit),
 * Read-only-Schutz, Protokoll und Token-Verwaltung im Profil.
 */
class McpZugangTest extends TestCase
{
    use McpTestHilfen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcpAn();
    }

    /** @test */
    public function gueltiges_token_listet_und_ruft_tools_auf(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user);

        $this->assertStringContainsString('|'.McpTokenService::PRAEFIX, $token);
        $this->assertContains('wer_bin_ich', $this->mcpToolNamen($token));

        $ergebnis = $this->mcpErgebnis($this->mcpTool($token, 'wer_bin_ich'));
        $this->assertSame($user->name, $ergebnis['name']);
        $this->assertArrayNotHasKey('email', $ergebnis);

        $eintrag = McpProtokoll::latest('id')->first();
        $this->assertSame($user->id, $eintrag->user_id);
        $this->assertSame('wer_bin_ich', $eintrag->tool);
        $this->assertSame('ok', $eintrag->status);
    }

    /** @test */
    public function tools_sind_als_read_only_gekennzeichnet(): void
    {
        $token = $this->mcpToken($this->mcpNutzer());
        $tool = collect($this->mcpAnfrage($token, 'tools/list')->json('result.tools'))->firstWhere('name', 'wer_bin_ich');

        $this->assertTrue($tool['annotations']['readOnlyHint']);
        $this->assertFalse($tool['annotations']['openWorldHint']);
    }

    /** @test */
    public function ohne_oder_mit_falschem_token_401(): void
    {
        $this->mcpAnfrage(null, 'tools/list')->assertStatus(401)->assertHeader('WWW-Authenticate');
        $this->mcpAnfrage('1|mb_mcp_falsch', 'tools/list')->assertStatus(401);
    }

    /** @test */
    public function rest_tokens_werden_von_mcp_abgewiesen(): void
    {
        $user = $this->mcpNutzer('view paed diary');

        $app = $user->createToken('iPad', [ApiTokenService::ABILITY])->plainTextToken;
        $api = app(ApiTokenService::class)->issueApiToken($user, 'Skript', 30)->plainTextToken;
        $stern = $user->createToken('Alt', ['*'])->plainTextToken;
        $gemischt = $user->createToken('Gemischt', ['mcp', 'paed-app'])->plainTextToken;

        foreach ([$app, $api, $stern, $gemischt] as $token) {
            $this->mcpAnfrage($token, 'tools/list')->assertStatus(401);
        }
    }

    /** @test */
    public function abgelaufenes_token_401(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user, 60);

        $this->travel(61)->minutes();

        $this->mcpAnfrage($token, 'tools/list')->assertStatus(401);
    }

    /** @test */
    public function token_ohne_laufzeit_wird_abgewiesen(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user);
        PersonalAccessToken::query()->update(['expires_at' => null]);

        $this->mcpAnfrage($token, 'tools/list')->assertStatus(401);
    }

    /** @test */
    public function entzogenes_recht_sperrt_sofort(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user);

        $user->revokePermissionTo('use mcp');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->mcpAnfrage($token, 'tools/list')->assertStatus(403);
        $this->assertSame('abgelehnt', McpProtokoll::latest('id')->value('status'));
    }

    /** @test */
    public function geloeschtes_konto_401(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user);
        $user->delete();

        $this->mcpAnfrage($token, 'tools/list')->assertStatus(401);
    }

    /** @test */
    public function hauptschalter_https_und_origin(): void
    {
        $token = $this->mcpToken($this->mcpNutzer());

        // Browser-Anfragen (Origin-Header) nie – auch nicht von der eigenen Domain
        $this->mcpAnfrage($token, 'tools/list', [], ['Origin' => config('app.url')])->assertStatus(403);

        // Nur HTTPS
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json, text/event-stream'])
            ->postJson('http://localhost/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(403);

        // Hauptschalter aus
        app(McpEinstellungen::class)->speichern('mcp_aktiv', '0');
        $this->mcpAnfrage($token, 'tools/list')->assertStatus(503);
    }

    /** @test */
    public function abgeschaltetes_tool_ist_weder_sichtbar_noch_aufrufbar(): void
    {
        $token = $this->mcpToken($this->mcpNutzer());
        app(McpEinstellungen::class)->speichern('mcp_tools_deaktiviert', json_encode(['wer_bin_ich']));

        $this->assertNotContains('wer_bin_ich', $this->mcpToolNamen($token));
        $this->mcpTool($token, 'wer_bin_ich')->assertJsonPath('error.code', -32602);
    }

    /** @test */
    public function rate_limit_je_token(): void
    {
        app(McpEinstellungen::class)->speichern('mcp_limit_minute', '2');
        $token = $this->mcpToken($this->mcpNutzer());

        $this->mcpAnfrage($token, 'tools/list')->assertOk();
        $this->mcpAnfrage($token, 'tools/list')->assertOk();
        $this->mcpAnfrage($token, 'tools/list')->assertStatus(429);
    }

    /** @test */
    public function unbekannte_parameter_werden_abgelehnt(): void
    {
        $token = $this->mcpToken($this->mcpNutzer());

        $text = $this->mcpFehlertext($this->mcpTool($token, 'wer_bin_ich', ['user_id' => 1]));
        $this->assertStringContainsString('Unbekannte Parameter', $text);
    }

    /** @test */
    public function lesemodus_rollt_schreibzugriffe_zurueck_und_versendet_nichts(): void
    {
        $user = $this->mcpNutzer();
        $token = $this->mcpToken($user);

        $schreibTool = new class extends McpTool
        {
            protected string $name = 'test_schreiben';

            protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
            {
                $user->forceFill(['name' => 'Geändert'])->save();
                \Illuminate\Support\Facades\Mail::raw('x', fn ($m) => $m->to('a@example.org'));

                return ['ok' => true];
            }
        };
        $this->zusatzTool($schreibTool);

        $name = $user->name;
        $this->mcpErgebnis($this->mcpTool($token, 'test_schreiben'));

        $this->assertSame($name, $user->fresh()->name);
        // Protokoll wird trotzdem (nach dem Rollback) geschrieben
        $this->assertSame('test_schreiben', McpProtokoll::latest('id')->value('tool'));
    }

    /** @test */
    public function interne_fehler_ohne_details(): void
    {
        config(['app.debug' => true]);
        $token = $this->mcpToken($this->mcpNutzer());

        $this->mcpAnfrage($token, 'gibt/es/nicht')->assertJsonPath('error.code', -32601);
        $this->mcpAnfrage($token, 'resources/list')->assertJsonPath('error.code', -32601);

        $this->zusatzTool(new class extends McpTool
        {
            protected string $name = 'test_fehler';

            protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
            {
                throw new \RuntimeException('Geheimes Detail /var/www/.env');
            }
        });

        $response = $this->mcpTool($token, 'test_fehler');
        $this->assertSame('Interner Fehler.', $this->mcpFehlertext($response));
        $this->assertStringNotContainsString('Geheimes Detail', $response->getContent());
        $this->assertStringContainsString('RuntimeException', McpProtokoll::latest('id')->value('meldung'));
    }

    private function zusatzTool(McpTool $tool): void
    {
        $tools = (new \ReflectionClass(\App\Mcp\MitarbeiterBoardServer::class))->getProperty('tools');
        $this->app->bind(\App\Mcp\MitarbeiterBoardServer::class, function ($app, $params) use ($tool, $tools) {
            $instanz = new \App\Mcp\MitarbeiterBoardServer(...$params);
            $tools->setValue($instanz, [...\App\Mcp\MitarbeiterBoardServer::TOOLS, $tool]);

            return $instanz;
        });
    }

    /** @test */
    public function profil_token_erstellen_braucht_hinweis_und_ist_begrenzt(): void
    {
        $user = $this->mcpNutzer();
        $this->actingAs($user);

        $this->get(route('self-service.index'))->assertOk()->assertSee('KI-Assistent (MCP)');

        $this->post(route('self-service.mcp-tokens.store'), ['name' => 'Claude', 'laufzeit' => 1440])
            ->assertSessionHasErrors('hinweis', null, 'mcpToken');
        $this->assertSame(0, PersonalAccessToken::count());

        $this->post(route('self-service.mcp-tokens.store'), ['name' => 'Claude', 'laufzeit' => 999, 'hinweis' => '1'])
            ->assertSessionHasErrors('laufzeit', null, 'mcpToken');

        foreach ([60, 1440, 259200] as $laufzeit) {
            $this->post(route('self-service.mcp-tokens.store'), ['name' => 'Claude '.$laufzeit, 'laufzeit' => $laufzeit, 'hinweis' => '1'])
                ->assertSessionHas('mcpTokenPlain');
        }

        $this->post(route('self-service.mcp-tokens.store'), ['name' => 'Viertes', 'laufzeit' => 60, 'hinweis' => '1'])
            ->assertSessionHasErrors('name', null, 'mcpToken');

        $this->assertSame(3, PersonalAccessToken::count());
        $this->assertSame([['mcp']], PersonalAccessToken::distinct()->pluck('abilities')->map(fn ($a) => (array) $a)->unique()->values()->all());
        $hinweis = McpTokenHinweis::first();
        $this->assertSame(app(McpEinstellungen::class)->hinweisText(), $hinweis->hinweis_text);
        $this->assertNotNull($hinweis->bestaetigt_at);

        $kurz = PersonalAccessToken::where('name', 'Claude 60')->first();
        $this->assertTrue($kurz->expires_at->between(now()->addMinutes(59), now()->addMinutes(61)));
    }

    /** @test */
    public function profil_ohne_recht_kein_reiter_und_kein_token(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('self-service.index'))->assertOk()->assertDontSee('KI-Assistent (MCP)');
        $this->post(route('self-service.mcp-tokens.store'), ['name' => 'X', 'laufzeit' => 60, 'hinweis' => '1'])->assertForbidden();
    }

    /** @test */
    public function widerrufen_nur_eigene_tokens(): void
    {
        $anna = $this->mcpNutzer();
        $ben = $this->mcpNutzer();
        $this->mcpToken($anna);
        $tokenId = PersonalAccessToken::first()->id;

        $this->actingAs($ben)->delete(route('self-service.mcp-tokens.destroy', $tokenId))->assertSessionHas('type', 'warning');
        $this->assertNotNull(PersonalAccessToken::find($tokenId));

        $this->actingAs($anna)->delete(route('self-service.mcp-tokens.destroy', $tokenId))->assertSessionHas('type', 'success');
        $this->assertNull(PersonalAccessToken::find($tokenId));
    }

    /** @test */
    public function einstellungen_und_protokoll_nur_mit_recht(): void
    {
        $this->actingAs(User::factory()->create())->get(route('mcp.protokoll'))->assertForbidden();

        $admin = $this->actingAsWithPermission('edit settings', 'view mcp log');
        $this->get(url('settings/MCP'))->assertOk()->assertSee('MCP-Server eingeschaltet');
        $this->get(route('mcp.protokoll'))->assertOk();

        $this->post(route('mcp.einstellungen.update'), [
            'aktiv' => '0',
            'tools' => [],
            'limit_minute' => 10,
            'limit_tag' => 100,
            'hinweis' => 'Bitte keine personenbezogenen Daten übertragen.',
        ])->assertRedirect(url('settings/MCP'));

        $einstellungen = new McpEinstellungen;
        $this->assertFalse($einstellungen->aktiv());
        $this->assertContains('wer_bin_ich', $einstellungen->deaktivierteTools());
        $this->assertSame(10, $einstellungen->limitMinute());
    }

    /** @test */
    public function bereinigung_loescht_altes_protokoll_und_abgelaufene_tokens(): void
    {
        $user = $this->mcpNutzer();
        $this->mcpToken($user, 60);
        McpProtokoll::forceCreate(['status' => 'ok', 'created_at' => now()->subDays(91)]);
        McpProtokoll::forceCreate(['status' => 'ok', 'created_at' => now()->subDays(10)]);

        $this->travel(2)->days();
        app(\App\Services\Mcp\McpProtokollService::class)->bereinigen();
        app(McpTokenService::class)->bereinigen();

        $this->assertSame(1, McpProtokoll::count());
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame(0, McpTokenHinweis::count());
    }
}
