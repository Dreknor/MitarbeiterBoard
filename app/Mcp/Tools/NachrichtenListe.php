<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Post;
use App\Models\PostLesestatus;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Nachrichten der eigenen Gruppen (Post::sichtbarFuer) – liest nur, markiert nichts als gelesen.
 */
class NachrichtenListe extends McpTool
{
    protected string $name = 'nachrichten_liste';

    protected string $title = 'Nachrichten';

    protected string $description = 'Listet Nachrichten aus den eigenen Gruppen (aktuell oder Archiv, neueste zuerst) mit Kurzfassung und eigenem Lese-/Bestätigungsstand. Markiert nichts als gelesen.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'bereich' => $schema->string()->enum(['aktuell', 'archiv'])->description('aktuell (Standard) oder archiv'),
            'gruppe_id' => $schema->integer()->min(1)->description('Nur Nachrichten an diese Gruppe'),
            ...$this->seitenSchema($schema),
        ];
    }

    protected function regeln(): array
    {
        return [
            'bereich' => ['sometimes', 'string', 'in:aktuell,archiv'],
            'gruppe_id' => ['sometimes', 'integer:strict', 'min:1'],
            ...$this->seitenRegeln(),
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $query = Post::query()
            ->sichtbarFuer($user)
            ->where('archived', ($daten['bereich'] ?? 'aktuell') === 'archiv')
            ->when(isset($daten['gruppe_id']), fn ($q) => $q->whereHas('groups', fn ($g) => $g->where('groups.id', $daten['gruppe_id'])))
            ->with(['author', 'groups'])
            ->orderByRaw('COALESCE(veroeffentlicht_at, created_at) DESC')
            ->orderByDesc('id');

        [$posts, $naechste] = $this->seitenweise($query, $daten);

        $status = PostLesestatus::query()->where('user_id', $user->id)->whereIn('post_id', $posts->pluck('id'))->get()->keyBy('post_id');

        $antwort->ids('nachricht', $posts->pluck('id'));

        return [
            'nachrichten' => $posts->map(fn (Post $p) => [
                ...self::kopf($p, $status->get($p->id)),
                'kurzfassung' => McpText::kuerzen($p->kurztext, 500),
            ])->all(),
            'naechste_seite' => $naechste,
        ];
    }

    /** Gemeinsame Felder für Liste und Einzelansicht. */
    public static function kopf(Post $p, ?PostLesestatus $status): array
    {
        return [
            'id' => $p->id,
            'titel' => $p->header,
            'autor' => McpText::person($p->author),
            'gruppen' => $p->groups->pluck('name')->values()->all(),
            'datum' => McpText::zeit($p->datum()),
            'entwurf' => ! $p->released,
            'archiviert' => (bool) $p->archived,
            'lesebestaetigung' => $p->bestaetigung_erforderlich ? [
                'frist' => McpText::datum($status?->frist ?? $p->bestaetigung_frist),
                'von_mir_bestaetigt' => $status?->bestaetigt_at !== null,
                'mir_zugewiesen' => $status?->zugewiesen_at !== null,
            ] : null,
            'gelesen' => $status?->gelesen_at !== null,
            'link' => McpText::link($p->url()),
        ];
    }
}
