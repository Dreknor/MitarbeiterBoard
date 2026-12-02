<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreThemeTaskRequest;
use App\Models\Group;
use App\Models\Task;
use App\Models\Theme;
use App\Services\Tasks\ThemeTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(private readonly ThemeTaskService $tasks)
    {
    }

    /**
     * Aufgabe zu einem Gruppen-Thema anlegen (ganze Gruppe oder ausgewählte Mitglieder).
     */
    public function store($groupname, Theme $theme, StoreThemeTaskRequest $request): RedirectResponse|JsonResponse
    {
        $group = Group::where('name', $groupname)->first();

        if (! $group || ! auth()->user()->groups()->contains('id', $group->id) || (int) $theme->group_id !== (int) $group->id) {
            return $this->taskAntwort($request, ['type' => 'warning', 'Meldung' => 'Kein Zugriff auf diese Gruppe'], 403);
        }

        $members = $group->users;

        if ($request->wholeContext()) {
            $assignees = $members;
        } else {
            $assignees = $members->whereIn('id', $request->userIds())->values();
            if ($assignees->count() !== count($request->userIds())) {
                return $this->taskAntwort($request, ['type' => 'warning', 'Meldung' => 'Mindestens eine ausgewählte Person ist nicht in der Gruppe.'], 422);
            }
        }

        $result = $this->tasks->create($theme, $group, $assignees, $request->wholeContext(), $request->input('task'), $request->input('date'), auth()->user());

        if ($result['added']->isNotEmpty()) {
            $this->tasks->notify($result['task'], $result['added'], auth()->user());
        }

        return $this->taskAntwort($request, $this->tasks->resultFlash($result));
    }

    /**
     * Redirect mit Flash-Meldung – oder JSON, wenn die Aufgabe per fetch angelegt wurde
     * (Protokollseite: der ungespeicherte Protokolltext soll erhalten bleiben).
     */
    private function taskAntwort(Request $request, array $flash, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json($flash, $status);
        }

        $redirect = redirect()->back()->with($flash);

        return $status === 422 ? $redirect->withInput() : $redirect;
    }

    /**
     * Aufgabe als erledigt markieren (persönlich oder eigener Anteil einer gemeinsamen Aufgabe).
     */
    public function complete(Task $task): RedirectResponse
    {
        $done = $this->tasks->complete($task, auth()->user());

        return redirect()->back()->with($done
            ? ['type' => 'success', 'Meldung' => 'Aufgabe erledigt']
            : ['type' => 'warning', 'Meldung' => 'Diese Aufgabe kannst du nicht als erledigt markieren.']);
    }

    public function destroy(Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canDelete($task, auth()->user()), 403);

        $this->tasks->delete($task);

        return redirect()->back()->with([
            'type'    => 'success',
            'Meldung' => 'Aufgabe gelöscht',
        ]);
    }
}
