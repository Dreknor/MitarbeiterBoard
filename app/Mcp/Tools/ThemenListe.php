<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Themen, die die Person sehen darf (Theme::sichtbarFuer = ThemePolicy): offen, Themenspeicher oder abgeschlossen.
 */
class ThemenListe extends McpTool
{
    protected string $name = 'themen_liste';

    protected string $title = 'Themen';

    protected string $description = 'Listet sichtbare Themen (eigene Gruppen und Themen aus sichtbaren Meetings): offen (Standard), speicher (Themenspeicher) oder abgeschlossen; optional nur eine Gruppe oder mit Suchbegriff im Titel.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['offen', 'speicher', 'abgeschlossen'])->description('offen (Standard), speicher oder abgeschlossen'),
            'gruppe_id' => $schema->integer()->min(1)->description('Nur Themen dieser Gruppe'),
            'titel' => $schema->string()->max(100)->description('Teil des Titels'),
            ...$this->seitenSchema($schema),
        ];
    }

    protected function regeln(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:offen,speicher,abgeschlossen'],
            'gruppe_id' => ['sometimes', 'integer:strict', 'min:1'],
            'titel' => ['sometimes', 'string', 'min:1', 'max:100'],
            ...$this->seitenRegeln(),
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $status = $daten['status'] ?? 'offen';

        $query = Theme::query()->sichtbarFuer($user)->with(['group', 'type', 'ersteller'])
            ->when($status === 'offen', fn ($q) => $q->where('completed', 0)->where('memory', 0))
            ->when($status === 'speicher', fn ($q) => $q->where('completed', 0)->where('memory', 1))
            ->when($status === 'abgeschlossen', fn ($q) => $q->where('completed', 1))
            ->when(isset($daten['gruppe_id']), fn ($q) => $q->where('group_id', $daten['gruppe_id']))
            ->when(isset($daten['titel']), fn ($q) => $q->where('theme', 'like', '%'.addcslashes($daten['titel'], '%_\\').'%'))
            ->orderBy('date', $status === 'abgeschlossen' ? 'desc' : 'asc')
            ->orderBy('id');

        [$themen, $naechste] = $this->seitenweise($query, $daten);

        $antwort->ids('thema', $themen->pluck('id'));

        return [
            'themen' => $themen->map(fn (Theme $t) => self::kopf($t))->all(),
            'naechste_seite' => $naechste,
        ];
    }

    public static function kopf(Theme $t): array
    {
        return [
            'id' => $t->id,
            'titel' => $t->theme,
            'gruppe' => $t->group?->name,
            'gruppe_id' => $t->group_id,
            'typ' => $t->type?->type,
            'datum' => McpText::datum($t->date),
            'erstellt_von' => McpText::person($t->ersteller),
            'abgeschlossen' => (bool) $t->completed,
            'themenspeicher' => (bool) $t->memory,
            'link' => McpText::link($t->url()),
        ];
    }
}
