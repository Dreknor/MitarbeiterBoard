<?php

namespace App\Services\Api;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Pädagogen-App: Ausstellung und Laufzeit von App-Tokens (Laravel Sanctum).
 *
 * Genutzt von POST /auth/token (Passwort) und POST /auth/sso/exchange (SSO), damit beide
 * Wege identische Tokens und Antworten liefern.
 *
 * Zusätzlich: Anwendungstokens (API-Tokens), die Benutzer unter „Mein Profil“ selbst erstellen
 * (z.B. für Skripte/Integrationen). Sie tragen die Ability API_TOKEN_ABILITY, haben eine feste
 * Laufzeit (keine gleitende Verlängerung) und erscheinen nicht in der Geräteliste der App.
 */
class ApiTokenService
{
    public const ABILITY = 'paed-app';
    public const API_TOKEN_ABILITY = 'api-token';

    /** Read-only-Tokens des MCP-Servers (nur /mcp, nie die REST-API) */
    public const MCP_ABILITY = 'mcp';

    /**
     * Abilities, mit denen ein Token die REST-API (api.staff) nutzen darf. MCP-Tokens („mcp“)
     * und alle unbekannten Abilities sind dort ausgeschlossen; „*“ nur für ältere Tokens.
     */
    public const REST_ABILITIES = [self::ABILITY, self::API_TOKEN_ABILITY, '*'];

    /** Wählbare Laufzeiten für Anwendungstokens (Tage => Bezeichnung) */
    public const API_TOKEN_LAUFZEITEN = [
        30 => '30 Tage',
        90 => '90 Tage',
        180 => '180 Tage',
        365 => '1 Jahr',
    ];

    /** Apps, die Tokens erhalten können: Pädagogen-App und Dienstplan-App */
    public const APP_PAED = 'paed';
    public const APP_DIENSTPLAN = 'dienstplan';
    public const APPS = [self::APP_PAED, self::APP_DIENSTPLAN];

    /**
     * Zugang zur jeweiligen App: Pädagogen-App mit "view paed diary", Dienstplan-App für Planende
     * ("create roster"), Mitglieder einer Abteilung mit Dienstplan sowie alle mit Zeitwirtschaft
     * (Arbeitszeitnachweis, Urlaub, Abwesenheiten).
     */
    public function hasAppAccess(User $user, string $app = self::APP_PAED): bool
    {
        if ($app === self::APP_DIENSTPLAN) {
            return $this->can($user, 'create roster')
                || $this->hatZeitwirtschaft($user)
                || $user->groups_rel()->where('needsRoster', true)->exists();
        }

        return $this->can($user, 'view paed diary');
    }

    /** Zugang zu mindestens einer App (z.B. für gespeicherte Idempotenz-Antworten). */
    public function hasAnyAppAccess(User $user): bool
    {
        foreach (self::APPS as $app) {
            if ($this->hasAppAccess($user, $app)) {
                return true;
            }
        }

        return false;
    }

    private function hatZeitwirtschaft(User $user): bool
    {
        foreach (['has timesheet', 'lock timesheets', 'has holidays', 'approve holidays', 'view absences'] as $recht) {
            if ($this->can($user, $recht)) {
                return true;
            }
        }

        return false;
    }

    private function can(User $user, string $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist $e) {
            return false;
        }
    }

    /**
     * Stellt ein App-Token aus und liefert den Antwort-Body (Status 201).
     */
    public function issue(User $user, string $deviceName, string $via = 'password'): array
    {
        $deviceName = mb_substr($deviceName, 0, 100);
        $token = $user->createToken($deviceName, [self::ABILITY], $this->nextExpiry());

        Log::info('API v1: Token ausgestellt', ['user_id' => $user->id, 'device' => $deviceName, 'via' => $via]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $this->userPayload($user),
        ];
    }

    /**
     * Erstellt ein Anwendungstoken mit fester Laufzeit. Der Klartext ist nur im Rückgabewert enthalten.
     */
    public function issueApiToken(User $user, string $name, int $days): NewAccessToken
    {
        $name = mb_substr($name, 0, 100);
        $token = $user->createToken($name, [self::API_TOKEN_ABILITY], now()->addDays(max(1, $days)));

        Log::info('API v1: Anwendungstoken erstellt', ['user_id' => $user->id, 'name' => $name, 'days' => $days]);

        return $token;
    }

    public function isApiToken(PersonalAccessToken $token): bool
    {
        return in_array(self::API_TOKEN_ABILITY, (array) $token->abilities, true);
    }

    /**
     * Darf das Token die REST-API nutzen? Exakter Vergleich der gespeicherten Abilities
     * (nicht $token->can(), das bei „*“ alles erlaubt). MCP-Tokens nie.
     */
    public function istRestToken(PersonalAccessToken $token): bool
    {
        // Nicht gespeicherte Tokens gibt es nur in Tests (Sanctum::actingAs() mit Mock) –
        // echte Anfragen tragen immer ein aus der Datenbank geladenes Token.
        if (! $token->exists) {
            return $token->can(self::ABILITY) || $token->can(self::API_TOKEN_ABILITY);
        }

        $abilities = (array) $token->abilities;

        return ! in_array(self::MCP_ABILITY, $abilities, true)
            && array_intersect($abilities, self::REST_ABILITIES) !== [];
    }

    /**
     * Tokens eines Benutzers getrennt nach App-Geräten und Anwendungstokens.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection} [Geräte, Anwendungstokens]
     */
    public function tokensFor(User $user): array
    {
        [$apiTokens, $devices] = $user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            // MCP-Tokens werden im Profil-Abschnitt „KI-Assistent (MCP)“ verwaltet
            ->filter(fn (PersonalAccessToken $token) => $this->istRestToken($token))
            ->partition(fn (PersonalAccessToken $token) => $this->isApiToken($token));

        return [$devices->values(), $apiTokens->values()];
    }

    /**
     * Gleitende Laufzeit: Bei Nutzung auf "jetzt + token_days" verlängern,
     * höchstens einmal pro Tag in die Datenbank schreiben.
     */
    public function extend(PersonalAccessToken $token): void
    {
        // Nur gespeicherte Tokens (nicht z.B. Sanctum::actingAs() in Tests)
        if (!$token->exists) {
            return;
        }

        // Anwendungstokens behalten ihre beim Erstellen gewählte Laufzeit
        if ($this->isApiToken($token)) {
            return;
        }

        $target = $this->nextExpiry();
        $expiresAt = $token->expires_at;

        if (!$expiresAt instanceof \DateTimeInterface || $expiresAt->lt($target->copy()->subDay())) {
            $token->forceFill(['expires_at' => $target])->save();
        }
    }

    public function nextExpiry(): \Illuminate\Support\Carbon
    {
        return now()->addDays(max(1, (int) config('paed_app.token_days', 90)));
    }

    public function userPayload(User $user): array
    {
        $can = fn (string $perm): bool => $this->can($user, $perm);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'permissions' => [
                'view_diagnostics' => $can('view diagnostics'),
                'manage_grading' => $can('manage grading systems'),
                'view_all_students' => $user->canAccessAllStudents(),
                'view_confidential_entries' => $user->canViewConfidentialDiaryEntries(),
                'plan_rosters' => $can('create roster'),
                // Dienstplan-App: Zeitwirtschaft
                'timesheets' => $can('has timesheet') || $can('lock timesheets') || $can('edit employe'),
                'holidays' => $can('has holidays') || $can('approve holidays'),
                'approve_holidays' => $can('approve holidays'),
                'absences' => $can('view absences'),
                'create_absences' => $can('create absences'),
            ],
            'apps' => [
                self::APP_PAED => $this->hasAppAccess($user, self::APP_PAED),
                self::APP_DIENSTPLAN => $this->hasAppAccess($user, self::APP_DIENSTPLAN),
            ],
        ];
    }
}
