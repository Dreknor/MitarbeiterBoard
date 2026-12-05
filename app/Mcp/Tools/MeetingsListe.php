<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Meetings, die die Person sehen darf (Meeting::visibleTo): kommende oder vergangene.
 */
class MeetingsListe extends McpTool
{
    protected string $name = 'meetings_liste';

    protected string $title = 'Meetings';

    protected string $description = 'Listet sichtbare Meetings (eigene Gruppen, Einladungen, selbst erstellte): kommende ab heute (Standard) oder vergangene, neueste zuerst.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'zeitraum' => $schema->string()->enum(['kommend', 'vergangen'])->description('kommend (Standard) oder vergangen'),
            ...$this->seitenSchema($schema),
        ];
    }

    protected function regeln(): array
    {
        return [
            'zeitraum' => ['sometimes', 'string', 'in:kommend,vergangen'],
            ...$this->seitenRegeln(),
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $query = Meeting::query()->visibleTo($user)->with('group');
        $query = ($daten['zeitraum'] ?? 'kommend') === 'vergangen' ? $query->past() : $query->upcoming();

        [$meetings, $naechste] = $this->seitenweise($query, $daten);

        $antwort->ids('meeting', $meetings->pluck('id'));

        return [
            'meetings' => $meetings->map(fn (Meeting $m) => self::kopf($m))->all(),
            'naechste_seite' => $naechste,
        ];
    }

    public static function kopf(Meeting $m): array
    {
        return [
            'id' => $m->id,
            'titel' => $m->title,
            'datum' => McpText::datum($m->date),
            'beginn' => $m->start_time,
            'ende' => $m->end_time,
            'ort' => $m->location,
            'online' => filled($m->meeting_url),
            'gruppe' => $m->group?->name,
            'abgesagt' => (bool) $m->cancelled,
            'link' => McpText::link(route('meetings.show', $m->id)),
        ];
    }
}
