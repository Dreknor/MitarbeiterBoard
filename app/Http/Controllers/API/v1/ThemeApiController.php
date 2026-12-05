<?php

namespace App\Http\Controllers\API\v1;

use App\Http\Controllers\Controller;
use App\Models\Protocol;
use App\Models\Task;
use App\Models\Theme;
use App\Models\User;
use App\Services\Api\ApiTokenService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * API v1 – Themen und Protokolle aus den eigenen Gruppen (nur lesend).
 *
 * Sichtbar sind ausschließlich Gruppen-Themen von Gruppen, in denen die Person Mitglied ist
 * (User::groups()). Freie Meeting-Themen ohne Gruppe bleiben im Web.
 */
class ThemeApiController extends Controller
{
    public function __construct(private readonly ApiTokenService $tokens)
    {
    }

    /**
     * GET /api/v1/themes
     * Filter: search (Thema, Information, Protokolltext), group_id, status (open|completed|memory|all),
     * from, to (Datum des Themas), per_page (max. 50).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->nutzer($request);
        $daten = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'group_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,completed,memory,all'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $gruppenIds = $this->gruppenIds($user);

        if (! empty($daten['group_id'])) {
            abort_unless($gruppenIds->contains((int) $daten['group_id']), 404);
            $gruppenIds = collect([(int) $daten['group_id']]);
        }

        $query = Theme::query()
            ->whereIn('group_id', $gruppenIds->all())
            ->with(['group', 'ersteller', 'type'])
            ->withCount('protocols');

        match ($daten['status'] ?? 'all') {
            'open' => $query->where('completed', false)->where('memory', false),
            'completed' => $query->where('completed', '<>', 0),
            'memory' => $query->where('memory', true),
            default => null,
        };

        if (! empty($daten['search'])) {
            $muster = '%'.addcslashes($daten['search'], '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where('theme', 'like', $muster)
                ->orWhere('information', 'like', $muster)
                ->orWhereHas('protocols', fn (Builder $p) => $p->where('protocol', 'like', $muster)));
        }

        if (! empty($daten['from'])) {
            $query->whereDate('date', '>=', $daten['from']);
        }

        if (! empty($daten['to'])) {
            $query->whereDate('date', '<=', $daten['to']);
        }

        $seite = $query->orderByDesc('date')->orderByDesc('id')
            ->paginate((int) ($daten['per_page'] ?? 20));

        return response()->json([
            'data' => $seite->getCollection()->map(fn (Theme $theme) => $this->thema($theme))->values(),
            'meta' => [
                'current_page' => $seite->currentPage(),
                'last_page' => $seite->lastPage(),
                'per_page' => $seite->perPage(),
                'total' => $seite->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/themes/{theme} – Thema mit allen Protokollen und Aufgaben.
     */
    public function show(Request $request, Theme $theme): JsonResponse
    {
        $user = $this->nutzer($request);
        abort_unless($theme->group_id && $this->gruppenIds($user)->contains($theme->group_id), 404);

        $theme->load(['group', 'ersteller', 'type', 'protocols.ersteller', 'tasks']);

        return response()->json(['data' => array_merge($this->thema($theme), [
            'protocols' => $theme->protocols->sortBy('created_at')->values()->map(fn (Protocol $p) => [
                'id' => $p->id,
                'created_at' => $p->created_at?->toIso8601String(),
                'author' => $p->ersteller?->name,
                'text' => $this->klartext($p->protocol_html),
                'html' => $p->protocol_html,
            ]),
            'tasks' => $theme->tasks->map(fn (Task $t) => [
                'id' => $t->id,
                'task' => $t->task,
                'date' => $t->date ? (string) $t->date : null,
                'completed' => (bool) $t->completed,
            ])->values(),
        ])]);
    }

    private function thema(Theme $theme): array
    {
        return [
            'id' => $theme->id,
            'theme' => $theme->theme,
            'group' => $theme->group ? ['id' => $theme->group->id, 'name' => $theme->group->name] : null,
            'type' => $theme->type?->type,
            'date' => $theme->date?->toDateString(),
            'author' => $theme->ersteller?->name,
            'information' => $this->klartext($theme->information_html),
            'goal' => $theme->goal,
            'completed' => (bool) $theme->completed,
            'memory' => (bool) $theme->memory,
            'protocols_count' => $theme->protocols_count ?? $theme->protocols()->count(),
            'updated_at' => $theme->updated_at?->toIso8601String(),
        ];
    }

    private function klartext(?string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** @return Collection<int, int> */
    private function gruppenIds(User $user): Collection
    {
        return $user->groups()->pluck('id')->map(fn ($id) => (int) $id)->values();
    }

    private function nutzer(Request $request): User
    {
        $user = $request->user();
        abort_unless($this->tokens->hasAnyAppAccess($user), 403, 'Kein Zugang zu den Apps.');

        return $user;
    }
}
