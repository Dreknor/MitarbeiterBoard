<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\User;
use App\Services\Wiki\WikiSuche;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Wiki-Suche über WikiSuche – liefert nur Seiten, die die Person sehen darf (WikiZugriff).
 */
class WikiSuchen extends McpTool
{
    protected string $name = 'wiki_suchen';

    protected string $title = 'Wiki durchsuchen';

    protected string $description = 'Sucht im Wiki (Titel, Tags, Text; alle Wörter müssen vorkommen). Liefert Treffer mit Ausschnitt; den Text liest wiki_seite_lesen.';

    protected ?string $recht = 'view wiki';

    public function schema(JsonSchema $schema): array
    {
        return [
            'begriff' => $schema->string()->min(2)->max(100)->required()->description('Suchbegriff (mind. 2 Zeichen)'),
            'anzahl' => $schema->integer()->min(1)->max((int) config('mcp_server.liste_max', 50))->description('Höchstzahl Treffer (Standard 20)'),
        ];
    }

    protected function regeln(): array
    {
        return [
            'begriff' => ['required', 'string', 'min:2', 'max:100'],
            'anzahl' => ['sometimes', 'integer:strict', 'min:1', 'max:'.(int) config('mcp_server.liste_max', 50)],
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $treffer = app(WikiSuche::class)->suchen($user, $daten['begriff'], (int) ($daten['anzahl'] ?? 20));

        $antwort->ids('wiki_seite', array_column($treffer, 'id'));

        return [
            'treffer' => array_map(fn (array $t) => [
                'id' => $t['id'],
                'titel' => $t['titel'],
                'pfad' => $t['pfad'],
                'ausschnitt' => McpText::klartext($t['snippet']),
                'tags' => $t['tags'],
                'geaendert' => $t['geaendert'],
                'link' => McpText::link($t['url']),
            ], $treffer),
        ];
    }
}
