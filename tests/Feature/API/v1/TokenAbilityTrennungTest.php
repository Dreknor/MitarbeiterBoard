<?php

namespace Tests\Feature\API\v1;

use App\Models\User;
use App\Services\Api\ApiTokenService;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

/**
 * REST-API nimmt nur App- und Anwendungstokens an. MCP-Tokens (read-only, Ability „mcp“)
 * und Tokens mit unbekannten Abilities werden abgewiesen und erscheinen nicht in der Geräteliste.
 */
class TokenAbilityTrennungTest extends ApiTestCase
{
    private function nutzer(): User
    {
        $user = User::factory()->create();
        Permission::findOrCreate('view paed diary', 'web');
        $user->givePermissionTo('view paed diary');

        return $user;
    }

    private function bearer(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /** @test */
    public function app_und_anwendungstokens_funktionieren_weiter(): void
    {
        $user = $this->nutzer();

        $this->bearer($user->createToken('iPad', [ApiTokenService::ABILITY])->plainTextToken)
            ->getJson(self::API.'/auth/me')->assertOk();
        $this->bearer(app(ApiTokenService::class)->issueApiToken($user, 'Skript', 30)->plainTextToken)
            ->getJson(self::API.'/auth/me')->assertOk();
    }

    /** @test */
    public function mcp_token_wird_von_der_rest_api_abgewiesen(): void
    {
        $user = $this->nutzer();
        $token = $user->createToken('Claude', [ApiTokenService::MCP_ABILITY])->plainTextToken;

        $this->bearer($token)->getJson(self::API.'/auth/me')->assertForbidden();
        $this->bearer($token)->getJson(self::API.'/posts')->assertForbidden();
        $this->bearer($token)->getJson(self::API.'/themes')->assertForbidden();

        // Auch in Kombination mit einer REST-Ability nie
        $gemischt = $user->createToken('Gemischt', [ApiTokenService::MCP_ABILITY, ApiTokenService::ABILITY])->plainTextToken;
        $this->bearer($gemischt)->getJson(self::API.'/auth/me')->assertForbidden();
    }

    /** @test */
    public function unbekannte_abilities_werden_abgewiesen(): void
    {
        $token = $this->nutzer()->createToken('Sonstiges', ['irgendwas'])->plainTextToken;

        $this->bearer($token)->getJson(self::API.'/auth/me')->assertForbidden();
    }

    /** @test */
    public function mcp_tokens_erscheinen_nicht_in_der_geraeteliste(): void
    {
        $user = $this->nutzer();
        $user->createToken('Claude', [ApiTokenService::MCP_ABILITY]);
        $app = $user->createToken('iPad', [ApiTokenService::ABILITY])->plainTextToken;

        $namen = $this->bearer($app)->getJson(self::API.'/auth/devices')->assertOk()->json('data.*.device_name');

        $this->assertSame(['iPad'], $namen);

        [$geraete, $apiTokens] = app(ApiTokenService::class)->tokensFor($user);
        $this->assertSame(['iPad'], $geraete->pluck('name')->all());
        $this->assertSame([], $apiTokens->pluck('name')->all());
    }

    /**
     * Jede Route mit auth:sanctum muss auch api.staff oder api.student tragen –
     * sonst würde ein MCP-Token dort angenommen.
     *
     * @test
     */
    public function jede_sanctum_route_prueft_die_token_art(): void
    {
        $ohne = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->reject(fn ($route) => array_intersect(['api.staff', 'api.student'], $route->gatherMiddleware()) !== [])
            ->map(fn ($route) => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $ohne);
    }
}
