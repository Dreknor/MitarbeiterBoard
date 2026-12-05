<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\personal\Holiday;
use App\Models\User;
use App\Services\Personal\Zeit\UrlaubskontoService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Eigenes Urlaubskonto und eigene Urlaubsanträge eines Jahres – nie Daten anderer Personen.
 */
class MeinUrlaub extends McpTool
{
    protected string $name = 'mein_urlaub';

    protected string $title = 'Mein Urlaub';

    protected string $description = 'Zeigt das eigene Urlaubskonto (Anspruch, Übertrag, genommen, beantragt, Rest) und die eigenen Urlaubsanträge eines Jahres. Nur eigene Daten.';

    protected ?string $recht = 'has holidays';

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
        $konto = app(UrlaubskontoService::class)->uebersicht($user, $jahr);

        $antraege = $user->holidays()->withTrashed()
            ->ueberschneidet("$jahr-01-01", "$jahr-12-31")
            ->orderBy('start_date')
            ->get();

        $antwort->ids('urlaub', $antraege->pluck('id'));

        return [
            'jahr' => $jahr,
            'konto' => [
                'anspruch' => $konto['anspruch'],
                'uebertrag' => $konto['uebertrag'],
                'buchungen' => $konto['buchungen'],
                'genommen' => $konto['genommen'],
                'beantragt' => $konto['beantragt'],
                'verfallen' => $konto['verfallen'],
                'verfall_droht' => $konto['verfall_droht'],
                'verfallsdatum' => McpText::datum($konto['verfallsdatum']),
                'rest' => $konto['rest'],
                'rest_nach_antraegen' => $konto['rest_nach_antraegen'],
            ],
            'antraege' => $antraege->map(fn (Holiday $h) => [
                'id' => $h->id,
                'von' => McpText::datum($h->start_date),
                'bis' => McpText::datum($h->end_date),
                'tage' => $h->days,
                'halber_tag' => (bool) $h->half_day,
                'status' => $h->trashed() ? 'Storniert' : $h->status_label,
                'kommentar' => McpText::kuerzen($h->comment, 1000),
                'ablehnungsgrund' => $h->rejected ? McpText::kuerzen($h->rejection_reason, 1000) : null,
            ])->all(),
            'link' => McpText::link(route('self-service.index')),
        ];
    }
}
