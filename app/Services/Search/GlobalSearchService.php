<?php

namespace App\Services\Search;

use App\Models\Group;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Globale Suche über Nachrichten, Wiki-Seiten, Gruppen-Themen, Meetings sowie Themen und
 * Protokolle aus Meetings, an denen der Nutzer teilnimmt – auch wenn er nicht
 * Mitglied der Gruppe ist, zu der ein Thema gehört (freie Meetings).
 */
class GlobalSearchService
{
    private const LIMIT_PER_SECTION = 30;

    /**
     * @return array<int, array{key: string, title: string, icon: string, items: array}>
     */
    public function search(User $user, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 3) {
            return [];
        }

        $sections = [];
        $seenThemeIds = collect();

        if ($posts = $this->posts($user, $term)) {
            $sections[] = ['key' => 'posts', 'title' => 'Nachrichten', 'icon' => 'far fa-newspaper', 'items' => $posts];
        }

        if ($wiki = $this->wiki($user, $term)) {
            $sections[] = ['key' => 'wiki', 'title' => 'Wiki', 'icon' => 'fa fa-book', 'items' => $wiki];
        }

        if ($boards = $this->ergebnisboards($user, $term)) {
            $sections[] = ['key' => 'ergebnisboards', 'title' => 'Boards', 'icon' => 'fas fa-th-large', 'items' => $boards];
        }

        if ($umfragen = $this->umfragen($user, $term)) {
            $sections[] = ['key' => 'umfragen', 'title' => 'Umfragen', 'icon' => 'fas fa-poll', 'items' => $umfragen];
        }

        if ($meetings = $this->meetings($user, $term)) {
            $sections[] = ['key' => 'meetings', 'title' => 'Meetings', 'icon' => 'far fa-calendar-alt', 'items' => $meetings];
        }

        foreach ($user->groups_rel as $group) {
            $items = $this->groupThemes($group, $term);
            if (! empty($items)) {
                $seenThemeIds = $seenThemeIds->merge(array_column($items, 'id'));
                $sections[] = ['key' => 'group-' . $group->id, 'title' => $group->name, 'icon' => 'fas fa-users', 'items' => $items];
            }
        }

        $meetingThemes = $this->meetingThemes($user, $term, $seenThemeIds);
        if (! empty($meetingThemes)) {
            $sections[] = ['key' => 'meeting-themes', 'title' => 'Themen & Protokolle aus Meetings', 'icon' => 'fas fa-comments', 'items' => $meetingThemes];
        }

        return $sections;
    }

    private function posts(User $user, string $term): array
    {
        $like = '%' . $term . '%';

        return \App\Models\Post::query()
            ->sichtbarFuer($user)
            ->where(fn ($q) => $q->where('header', 'like', $like)
                ->orWhere('kurzfassung', 'like', $like)
                ->orWhere('text', 'like', $like))
            ->latest()
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->unique('id')
            ->map(fn ($post) => [
                'id'      => $post->id,
                'title'   => $post->header,
                'date'    => optional($post->datum())->format('d.m.Y'),
                'url'     => route('posts.show', $post),
                'meta'    => null,
                'snippet' => $this->snippet($post->text, $term),
            ])
            ->values()
            ->all();
    }

    /**
     * Wiki-Seiten (Titel, Tags, Inhalt) – nur mit `view wiki` und nur sichtbare (nicht eingeschränkte) Seiten.
     */
    private function wiki(User $user, string $term): array
    {
        if (! $user->can('view wiki')) {
            return [];
        }

        return collect(app(\App\Services\Wiki\WikiSuche::class)->suchen($user, $term, self::LIMIT_PER_SECTION))
            ->map(fn (array $t) => [
                'id'      => $t['id'],
                'title'   => $t['titel'],
                'date'    => $t['geaendert'],
                'url'     => $t['url'],
                'meta'    => $t['pfad'] !== '' ? $t['pfad'] : null,
                'snippet' => html_entity_decode(strip_tags($t['snippet']), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: null,
            ])
            ->all();
    }

    /**
     * Ergebnisboards (Titel, Untertitel, Kartentitel/-zusatz), nur mit Leserecht und `view result boards`.
     */
    private function ergebnisboards(User $user, string $term): array
    {
        if (! $user->can(\App\Support\ErgebnisboardVorlagen::PERMISSION_VIEW)) {
            return [];
        }
        $like = '%' . $term . '%';

        return \App\Models\Ergebnisboard::query()
            ->sichtbarFuer($user)
            ->where(fn ($q) => $q->where('titel', 'like', $like)
                ->orWhere('untertitel', 'like', $like)
                ->orWhereHas('karten', fn ($k) => $k->where('titel', 'like', $like)->orWhere('zusatz', 'like', $like)))
            ->with(['karten' => fn ($k) => $k->where(fn ($w) => $w->where('titel', 'like', $like)->orWhere('zusatz', 'like', $like))])
            ->latest('updated_at')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->map(fn (\App\Models\Ergebnisboard $b) => [
                'id'      => $b->id,
                'title'   => $b->titel,
                'date'    => $b->updated_at?->format('d.m.Y'),
                'url'     => route('ergebnisboards.show', $b),
                'meta'    => $b->vorlageTitel() . ($b->istArchiviert() ? ' · archiviert' : ''),
                'snippet' => $b->karten->isNotEmpty()
                    ? $this->snippet($b->karten->pluck('titel')->implode(' · '), $term)
                    : $this->snippet((string) $b->untertitel, $term),
            ])
            ->all();
    }

    /**
     * Umfragen (nur Titel und Beschreibung – niemals Antworten), nur wenn die Person sie sehen darf.
     */
    private function umfragen(User $user, string $term): array
    {
        $service = app(\App\Services\Umfragen\UmfrageService::class);
        $like = '%' . $term . '%';

        return \App\Models\Umfragen\Umfrage::query()
            ->fuerPerson($user)
            ->where(fn ($q) => $q->where('titel', 'like', $like)->orWhere('beschreibung', 'like', $like))
            ->with('theme')
            ->latest('start_at')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->filter(fn (\App\Models\Umfragen\Umfrage $u) => $service->darfSehen($user, $u))
            ->map(fn (\App\Models\Umfragen\Umfrage $u) => [
                'id'      => $u->id,
                'title'   => $u->titel,
                'date'    => $u->start_at?->format('d.m.Y'),
                'url'     => route('umfragen.show', $u),
                'meta'    => $u->statusLabel() . ' · ' . $u->modusLabel() . ' · Thema „' . $u->theme?->theme . '“',
                'snippet' => $this->snippet((string) $u->beschreibung, $term),
            ])
            ->values()
            ->all();
    }

    private function meetings(User $user, string $term): array
    {
        $like = '%' . $term . '%';

        return Meeting::query()
            ->visibleTo($user)
            ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like))
            ->with('group')
            ->orderByDesc('date')
            ->limit(self::LIMIT_PER_SECTION)
            ->get()
            ->map(fn (Meeting $m) => [
                'id'      => $m->id,
                'title'   => $m->title,
                'date'    => $m->date->format('d.m.Y'),
                'url'     => route('meetings.show', $m),
                'meta'    => $m->contextLabel() . ($m->cancelled ? ' · abgesagt' : ''),
                'snippet' => $this->snippet($m->description, $term),
            ])
            ->all();
    }

    private function groupThemes(Group $group, string $term): array
    {
        $themes = $this->matchingThemes(Theme::query()->where('group_id', $group->id), $term)
            ->orderByDesc('date')
            ->limit(self::LIMIT_PER_SECTION)
            ->get();

        return $themes->map(fn (Theme $t) => $this->themeItem(
            $t,
            url($group->name . '/themes/' . $t->id),
            $t->completed ? 'abgeschlossen' : null,
            $term
        ))->all();
    }

    /**
     * Themen aus sichtbaren Meetings (freie Themen und Themen fremder Gruppen).
     */
    private function meetingThemes(User $user, string $term, Collection $excludeIds): array
    {
        $meetingIds = Meeting::query()->visibleTo($user)->pluck('id');
        if ($meetingIds->isEmpty()) {
            return [];
        }

        $themes = $this->matchingThemes(
            Theme::query()
                ->whereNotIn('id', $excludeIds->unique()->all())
                ->whereHas('meetings', fn ($q) => $q->whereIn('meetings.id', $meetingIds)),
            $term
        )
            ->with(['group', 'meetings' => fn ($q) => $q->whereIn('meetings.id', $meetingIds)->orderByDesc('date')])
            ->orderByDesc('date')
            ->limit(self::LIMIT_PER_SECTION)
            ->get();

        return $themes->map(function (Theme $t) use ($term) {
            $meeting = $t->meetings->first();

            return $this->themeItem(
                $t,
                route('meetings.themes.show', [$meeting, $t]),
                $meeting->title . ' · ' . ($t->group?->name ?? 'freies Thema'),
                $term
            );
        })->all();
    }

    /**
     * Themen, deren Titel/Ziel/Information oder eines ihrer Protokolle den Begriff enthält.
     */
    private function matchingThemes(Builder $query, string $term): Builder
    {
        $like = '%' . $term . '%';

        return $query
            ->where(function (Builder $q) use ($like, $term) {
                $q->where('theme', 'like', $like)
                    ->orWhere('goal', 'like', $like)
                    ->orWhere('information', 'like', $like)
                    ->orWhereHas('protocols', fn (Builder $p) => $this->matchProtocol($p, $term));
            })
            ->with(['protocols' => fn ($p) => $this->matchProtocol($p, $term)->latest()]);
    }

    /**
     * Volltextsuche in Protokollen (MySQL FULLTEXT), sonst LIKE.
     */
    private function matchProtocol($query, string $term)
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return $query->whereRaw('MATCH (protocol) AGAINST (? IN BOOLEAN MODE)', [$this->booleanTerm($term)]);
        }

        return $query->where('protocol', 'like', '%' . $term . '%');
    }

    private function booleanTerm(string $term): string
    {
        return collect(preg_split('/\s+/', $term))
            ->map(fn ($word) => preg_replace('/[+\-><()~*"@]+/', '', $word))
            ->filter(fn ($word) => mb_strlen($word) >= 2)
            ->map(fn ($word) => '+' . $word . '*')
            ->implode(' ') ?: $term;
    }

    private function themeItem(Theme $theme, string $url, ?string $meta, string $term): array
    {
        /** @var Protocol|null $protocol */
        $protocol = $theme->relationLoaded('protocols') ? $theme->protocols->first() : null;

        $snippet = $this->snippet($theme->theme . ' ' . $theme->goal . ' ' . $theme->information, $term, false);
        $source  = null;
        if ($protocol && ! Str::contains(Str::lower($theme->theme . ' ' . $theme->goal), Str::lower($term))) {
            $snippet = $this->snippet($protocol->protocol, $term);
            $source  = 'Protokoll vom ' . $protocol->created_at->format('d.m.Y');
        }

        return [
            'id'      => $theme->id,
            'title'   => $theme->theme,
            'date'    => optional($theme->date)->format('d.m.Y'),
            'url'     => $url,
            'meta'    => collect([$meta, $source])->filter()->implode(' · ') ?: null,
            'snippet' => $snippet,
        ];
    }

    /**
     * Kurzer Textauszug rund um den ersten Treffer (ohne HTML).
     */
    private function snippet(?string $text, string $term, bool $fallbackToStart = true): ?string
    {
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $text))));
        if ($plain === '') {
            return null;
        }

        $pos = mb_stripos($plain, $term);
        if ($pos === false) {
            return $fallbackToStart ? Str::limit($plain, 160) : null;
        }

        $start  = max(0, $pos - 60);
        $excerpt = mb_substr($plain, $start, 180);

        return ($start > 0 ? '… ' : '') . $excerpt . (mb_strlen($plain) > $start + 180 ? ' …' : '');
    }
}
