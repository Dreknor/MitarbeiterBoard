<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Search\GlobalSearchService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Globale Suche (GlobalSearchService, wie die Suche in der Weboberfläche) – beschränkt auf die Bereiche,
 * deren Lese-Tool für die Person freigeschaltet ist; Umfragen sind nicht enthalten.
 */
class Suche extends McpTool
{
    /** Abschnitt der globalen Suche → Tool, mit dem der Treffer gelesen wird. */
    private const BEREICHE = [
        'posts' => ['nachricht', 'nachricht_lesen'],
        'wiki' => ['wiki_seite', 'wiki_seite_lesen'],
        'ergebnisboards' => ['board', 'board_lesen'],
        'meetings' => ['meeting', 'meeting_lesen'],
        'meeting-themes' => ['thema', 'thema_lesen'],
        'group-*' => ['thema', 'thema_lesen'],
    ];

    protected string $name = 'suche';

    protected string $title = 'Suche';

    protected string $description = 'Durchsucht Nachrichten, Wiki, Boards, Meetings und Themen/Protokolle, die die Person sehen darf. Jeder Treffer nennt das Tool, mit dem er gelesen wird.';

    public function schema(JsonSchema $schema): array
    {
        return ['begriff' => $schema->string()->min(3)->max(100)->required()->description('Suchbegriff (mind. 3 Zeichen)')];
    }

    protected function regeln(): array
    {
        return ['begriff' => ['required', 'string', 'min:3', 'max:100']];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $einstellungen = app(McpEinstellungen::class);
        $abschnitte = [];

        foreach (app(GlobalSearchService::class)->search($user, $daten['begriff']) as $abschnitt) {
            $schluessel = str_starts_with($abschnitt['key'], 'group-') ? 'group-*' : $abschnitt['key'];
            [$art, $tool] = self::BEREICHE[$schluessel] ?? [null, null];

            if ($tool === null || ! $einstellungen->toolAktiv($tool)) {
                continue;
            }

            $antwort->ids($art, array_column($abschnitt['items'], 'id'));

            $abschnitte[] = [
                'bereich' => $abschnitt['title'],
                'art' => $art,
                'lesen_mit' => $tool,
                'treffer' => array_map(fn (array $t) => [
                    'id' => $t['id'],
                    'titel' => $t['title'],
                    'datum' => $t['date'] ?? null,
                    'info' => $t['meta'] ?? null,
                    'ausschnitt' => McpText::kuerzen($t['snippet'] ?? null, 300),
                    'link' => McpText::link($t['url'] ?? null),
                ], $abschnitt['items']),
            ];
        }

        return ['abschnitte' => $abschnitte];
    }
}
