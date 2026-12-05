<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpText;
use App\Models\Task;
use App\Models\Theme;
use App\Models\User;

/**
 * Eigene offene Aufgaben: persönliche und gemeinsame, bei denen die Person (noch) zuständig ist.
 */
class MeineAufgaben extends McpTool
{
    protected string $name = 'meine_aufgaben';

    protected string $title = 'Meine Aufgaben';

    protected string $description = 'Listet die eigenen offenen Aufgaben (persönliche und gemeinsame aus Gruppen/Meetings) mit Fälligkeit und Thema.';

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $persoenlich = $user->tasks()->with('theme')->get();
        $gemeinsam = $user->group_tasks()->with('task.theme', 'task.taskable')->get()->pluck('task')->filter();

        $aufgaben = $persoenlich->concat($gemeinsam)->unique('id')
            ->sortBy(fn (Task $t) => $t->date?->toDateString() ?? '9999-12-31')
            ->take((int) config('mcp_server.liste_max', 50) * 4)
            ->values();

        $sichtbareThemen = Theme::query()->sichtbarFuer($user)
            ->whereIn('id', $aufgaben->pluck('theme_id')->filter()->unique())
            ->pluck('id')->flip();

        $antwort->ids('aufgabe', $aufgaben->pluck('id'));

        return [
            'aufgaben' => $aufgaben->map(fn (Task $t) => [
                'id' => $t->id,
                'aufgabe' => McpText::kuerzen($t->task, 1000),
                'faellig' => McpText::datum($t->date),
                'ueberfaellig' => $t->date !== null && $t->date->isPast() && ! $t->date->isToday(),
                'art' => $t->taskable_type === User::class ? 'persönlich' : $t->ownerLabel(),
                'thema' => $t->theme && isset($sichtbareThemen[$t->theme_id])
                    ? ['id' => $t->theme->id, 'titel' => $t->theme->theme, 'link' => McpText::link($t->theme->url())]
                    : null,
            ])->all(),
        ];
    }
}
