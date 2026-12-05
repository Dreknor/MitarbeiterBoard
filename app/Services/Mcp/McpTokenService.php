<?php

namespace App\Services\Mcp;

use App\Models\Mcp\McpTokenHinweis;
use App\Models\User;
use App\Services\Api\ApiTokenService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * MCP-Tokens: Sanctum-Tokens mit genau der Ability „mcp“, Präfix „mb_mcp_“, fester Laufzeit
 * (keine Verlängerung) und höchstens config('mcp_server.max_tokens') gültigen Tokens je Person.
 * Beim Erstellen wird der Datenschutz-Hinweis mit Wortlaut und Zeitpunkt gespeichert.
 *
 * Die REST-API lehnt diese Tokens ab (ApiTokenService::istRestToken()), /mcp nimmt nur sie an.
 */
class McpTokenService
{
    public const ABILITY = ApiTokenService::MCP_ABILITY;

    public const PRAEFIX = 'mb_mcp_';

    public function __construct(private McpEinstellungen $einstellungen)
    {
    }

    /**
     * Erstellt ein Token und liefert den Klartext („{id}|mb_mcp_…“) – nur dieses eine Mal.
     *
     * @throws ValidationException
     */
    public function erstellen(User $user, string $name, int $minuten): string
    {
        if (! array_key_exists($minuten, (array) config('mcp_server.laufzeiten'))) {
            throw ValidationException::withMessages(['laufzeit' => 'Ungültige Laufzeit.'])->errorBag('mcpToken');
        }

        if ($this->gueltigeTokens($user)->count() >= (int) config('mcp_server.max_tokens', 3)) {
            throw ValidationException::withMessages([
                'name' => 'Sie haben bereits '.config('mcp_server.max_tokens', 3).' gültige Tokens. Widerrufen Sie zuerst eines.',
            ])->errorBag('mcpToken');
        }

        $geheim = self::PRAEFIX.Str::random(40);
        $geheim .= hash('crc32b', $geheim);

        $token = DB::transaction(function () use ($user, $name, $minuten, $geheim) {
            /** @var PersonalAccessToken $token */
            $token = $user->tokens()->create([
                'name' => mb_substr(trim($name), 0, 100),
                'token' => hash('sha256', $geheim),
                'abilities' => [self::ABILITY],
                'expires_at' => now()->addMinutes($minuten),
            ]);

            McpTokenHinweis::create([
                'personal_access_token_id' => $token->id,
                'user_id' => $user->id,
                'hinweis_text' => $this->einstellungen->hinweisText(),
                'bestaetigt_at' => now(),
            ]);

            return $token;
        });

        Log::info('MCP: Token erstellt', ['user_id' => $user->id, 'token_id' => $token->id, 'minuten' => $minuten]);

        return $token->id.'|'.$geheim;
    }

    /** Alle MCP-Tokens einer Person (neueste zuerst), auch abgelaufene bis zur Bereinigung. */
    public function tokensFuer(User $user): Collection
    {
        return $user->tokens()
            ->get()
            ->filter(fn (PersonalAccessToken $token) => $this->istMcpToken($token))
            ->sortByDesc('id')
            ->values();
    }

    public function gueltigeTokens(User $user): Collection
    {
        return $this->tokensFuer($user)->filter(fn (PersonalAccessToken $t) => $t->expires_at?->isFuture());
    }

    /** Widerruft ein eigenes MCP-Token. */
    public function widerrufen(User $user, int $tokenId): bool
    {
        $token = $user->tokens()->whereKey($tokenId)->first();

        if (! $token || ! $this->istMcpToken($token)) {
            return false;
        }

        $token->delete();
        McpTokenHinweis::where('personal_access_token_id', $tokenId)->delete();
        Log::info('MCP: Token widerrufen', ['user_id' => $user->id, 'token_id' => $tokenId]);

        return true;
    }

    /** Genau die Ability „mcp“ – nichts sonst, auch kein „*“. */
    public function istMcpToken(PersonalAccessToken $token): bool
    {
        return (array) $token->abilities === [self::ABILITY];
    }

    /**
     * Prüft ein Bearer-Token für /mcp. Liefert das Token nur, wenn es ein gültiges MCP-Token
     * einer vorhandenen (nicht gelöschten) Person mit fester, nicht abgelaufener Laufzeit ist.
     */
    public function pruefen(?string $bearer): ?PersonalAccessToken
    {
        if (! is_string($bearer) || $bearer === '' || strlen($bearer) > 200) {
            return null;
        }

        $token = PersonalAccessToken::findToken($bearer);

        if (! $token instanceof PersonalAccessToken || ! $this->istMcpToken($token)) {
            return null;
        }

        if (! $token->expires_at || ! $token->expires_at->isFuture()) {
            return null;
        }

        if ($token->tokenable_type !== (new User)->getMorphClass()) {
            return null;
        }

        // tokenable ohne gelöschte Konten (SoftDeletes-Scope)
        $user = User::query()->find($token->tokenable_id);

        if (! $user instanceof User) {
            return null;
        }

        $token->setRelation('tokenable', $user);

        return $token;
    }

    /** Täglich: abgelaufene MCP-Tokens und Hinweise verwaister Tokens entfernen. */
    public function bereinigen(): int
    {
        $ids = PersonalAccessToken::query()
            ->where('expires_at', '<', now()->subDay())
            ->get(['id', 'abilities'])
            ->filter(fn (PersonalAccessToken $t) => $this->istMcpToken($t))
            ->pluck('id');

        PersonalAccessToken::whereIn('id', $ids)->delete();
        McpTokenHinweis::whereNotIn('personal_access_token_id', PersonalAccessToken::query()->select('id'))->delete();

        return $ids->count();
    }
}
