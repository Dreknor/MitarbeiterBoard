<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Absence;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Eigene Abwesenheiten eines Jahres (ohne die aus Urlaubsanträgen – die liefert mein_urlaub).
 * Nur eigene Daten, keine Krankmeldungsdetails.
 */
class MeineAbwesenheiten extends McpTool
{
    protected string $name = 'meine_abwesenheiten';

    protected string $title = 'Meine Abwesenheiten';

    protected string $description = 'Listet die eigenen Abwesenheiten eines Jahres (Grund, Zeitraum, Arbeitstage) – ohne Urlaub aus Urlaubsanträgen. Nur eigene Daten.';

    public function schema(JsonSchema $schema): array
    {
        return ['jahr' => $schema->integer()->min(2000)->max(2100)->description('Jahr (Standard: aktuelles Jahr)')];
    }

    protected function regeln(): array
    {
        return ['jahr' => ['sometimes', 'integer:strict', 'min:2000', 'max:2100']];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $jahr = (int) ($daten['jahr'] ?? now()->year);

        $abwesenheiten = Absence::query()
            ->where('users_id', $user->id)
            ->whereNull('holiday_id')
            ->whereDate('start', '<=', "$jahr-12-31")
            ->whereDate('end', '>=', "$jahr-01-01")
            ->orderBy('start')
            ->get();

        $antwort->ids('abwesenheit', $abwesenheiten->pluck('id'));

        return [
            'jahr' => $jahr,
            'abwesenheiten' => $abwesenheiten->map(fn (Absence $a) => [
                'id' => $a->id,
                'grund' => $a->reason,
                'von' => McpText::datum($a->start),
                'bis' => McpText::datum($a->end),
                'arbeitstage' => $a->days,
                'serie' => $a->serie_id !== null,
            ])->all(),
            'link' => McpText::link(route('self-service.index')),
        ];
    }
}
