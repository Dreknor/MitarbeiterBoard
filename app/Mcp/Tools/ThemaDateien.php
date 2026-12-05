<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpNichtGefunden;
use App\Models\Theme;
use App\Models\User;
use App\Services\Mcp\McpDateiService;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Dateien eines Themas (Themendateien + Protokollanhänge, ohne archivierte) – nur Metadaten.
 */
class ThemaDateien extends McpTool
{
    protected string $name = 'thema_dateien';

    protected string $title = 'Dateien eines Themas';

    protected string $description = 'Listet die Dateien eines Themas und die Anhänge seiner Protokolle (nur Metadaten, keine archivierten Dateien). Inhalt mit datei_lesen.';

    public function schema(JsonSchema $schema): array
    {
        return ['thema_id' => $schema->integer()->min(1)->required()->description('ID des Themas')];
    }

    protected function regeln(): array
    {
        return ['thema_id' => ['required', 'integer:strict', 'min:1']];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $theme = Theme::query()->sichtbarFuer($user)->find($daten['thema_id']) ?? throw new McpNichtGefunden;
        $dienst = app(McpDateiService::class);
        $dateien = $dienst->dateien($theme);

        $antwort->ids('thema', [$theme->id])->ids('datei', $dateien->pluck('id'));

        return [
            'thema_id' => $theme->id,
            'thema' => $theme->theme,
            'dateien' => $dateien->map(fn ($m) => $dienst->metadaten($m))->values()->all(),
        ];
    }
}
