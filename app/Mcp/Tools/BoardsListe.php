<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Ergebnisboard;
use App\Models\User;
use App\Support\ErgebnisboardVorlagen;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Boards (Ergebnisboards), die die Person sehen darf (Ergebnisboard::sichtbarFuer).
 */
class BoardsListe extends McpTool
{
    protected string $name = 'boards_liste';

    protected string $title = 'Boards';

    protected string $description = 'Listet Boards, die die Person sehen darf (aktuell oder Archiv), optional mit Suchbegriff in Titel/Untertitel. Inhalt mit board_lesen.';

    protected ?string $recht = ErgebnisboardVorlagen::PERMISSION_VIEW;

    public function schema(JsonSchema $schema): array
    {
        return [
            'bereich' => $schema->string()->enum(['aktuell', 'archiv'])->description('aktuell (Standard) oder archiv'),
            'suche' => $schema->string()->max(100)->description('Teil von Titel oder Untertitel'),
            ...$this->seitenSchema($schema),
        ];
    }

    protected function regeln(): array
    {
        return [
            'bereich' => ['sometimes', 'string', 'in:aktuell,archiv'],
            'suche' => ['sometimes', 'string', 'min:1', 'max:100'],
            ...$this->seitenRegeln(),
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $suche = isset($daten['suche']) ? '%'.addcslashes($daten['suche'], '%_\\').'%' : null;

        $query = Ergebnisboard::query()->sichtbarFuer($user)
            ->when(($daten['bereich'] ?? 'aktuell') === 'archiv', fn ($q) => $q->whereNotNull('archiviert_at'), fn ($q) => $q->whereNull('archiviert_at'))
            ->when($suche, fn ($q) => $q->where(fn ($q) => $q->where('titel', 'like', $suche)->orWhere('untertitel', 'like', $suche)))
            ->with('ersteller')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        [$boards, $naechste] = $this->seitenweise($query, $daten);

        $antwort->ids('board', $boards->pluck('id'));

        return [
            'boards' => $boards->map(fn (Ergebnisboard $b) => [
                'id' => $b->id,
                'titel' => $b->titel,
                'untertitel' => $b->untertitel,
                'vorlage' => $b->vorlageTitel(),
                'erstellt_von' => McpText::person($b->ersteller),
                'aktualisiert' => McpText::zeit($b->updated_at),
                'archiviert' => $b->archiviert_at !== null,
                'link' => McpText::link(route('ergebnisboards.show', $b->id)),
            ])->all(),
            'naechste_seite' => $naechste,
        ];
    }
}
