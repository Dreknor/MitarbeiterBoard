<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProtocolRequest;
use App\Http\Requests\StoreThemeTaskRequest;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Theme;
use App\Notifications\ProtokollErstellt;
use App\Services\Meetings\MeetingService;
use App\Services\Themes\ThemeAbschlussService;
use App\Services\Tasks\ThemeTaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Agenda-Themen im Meeting-Kontext. Zugriff über die Meeting-Teilnahme –
 * unabhängig davon, ob das Thema zu einer Gruppe gehört oder frei ist.
 */
class MeetingThemeController extends Controller
{
    public function __construct(
        private readonly MeetingService $meetings,
        private readonly ThemeTaskService $tasks,
    ) {
    }

    /**
     * Neues Thema anlegen oder vorhandenes offenes Thema zuweisen.
     */
    public function store(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->authorize('contribute', $meeting);
        $user = auth()->user();

        if ($request->filled('existing_theme_id')) {
            $request->validate(['existing_theme_id' => ['required', 'integer', 'exists:themes,id']]);
            $theme = Theme::findOrFail($request->integer('existing_theme_id'));

            if (! $this->meetings->canAssignTheme($meeting, $theme, $user)) {
                return redirect()->back()->with([
                    'type'    => 'warning',
                    'Meldung' => 'Dieses Thema kann dem Meeting nicht zugewiesen werden.',
                ]);
            }

            $this->meetings->attachTheme($meeting, $theme);
        } else {
            $data = $request->validate([
                'theme'       => ['required', 'string', 'max:255'],
                'goal'        => ['required', 'string', 'max:1000'],
                'information' => ['nullable', 'string', 'max:20000'],
                'duration'    => ['required', 'integer', 'min:5', 'max:240'],
                'type'        => ['required', 'exists:types,id'],
                'group_id'    => ['nullable', 'integer'],
            ]);

            $data['group_id'] = $request->filled('group_id') ? $request->integer('group_id') : $meeting->group_id;

            if (! $this->meetings->isValidThemeGroup($meeting, $data['group_id'])) {
                return redirect()->back()->withInput()->with([
                    'type'    => 'warning',
                    'Meldung' => 'Das Thema kann dieser Gruppe nicht zugeordnet werden.',
                ]);
            }

            $theme = $this->meetings->createTheme($meeting, $data, $user);
        }

        return redirect()->route('meetings.show', $meeting)->with([
            'type'    => 'success',
            'Meldung' => 'Thema „' . $theme->theme . '“ steht auf der Agenda.',
        ]);
    }

    /**
     * Thema im Meeting-Kontext bearbeiten (auch freie Themen).
     */
    public function update(Request $request, Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('contribute', $meeting);
        $this->authorize('viewTheme', [$meeting, $theme]);

        $user = auth()->user();
        abort_unless(
            $user->can('manage', $meeting) || (int) $theme->creator_id === (int) $user->id,
            403
        );

        if ($theme->completed) {
            return redirect()->back()->with([
                'type'    => 'warning',
                'Meldung' => 'Abgeschlossene Themen können nicht bearbeitet werden.',
            ]);
        }

        $data = $request->validate([
            'theme'       => ['required', 'string', 'max:255'],
            'goal'        => ['required', 'string', 'max:1000'],
            'information' => ['nullable', 'string', 'max:20000'],
            'duration'    => ['required', 'integer', 'min:5', 'max:240'],
            'type'        => ['required', 'exists:types,id'],
        ]);

        $theme->update([
            'theme'       => $data['theme'],
            'goal'        => $data['goal'],
            'information' => $data['information'] ?? null,
            'duration'    => $data['duration'],
            'type_id'     => $data['type'],
        ]);

        $notes = [];
        if ($theme->wasChanged('theme')) {
            $notes[] = 'Thema geändert';
        }
        if ($theme->wasChanged('information')) {
            $notes[] = 'Informationen geändert';
        }
        if ($theme->wasChanged('type_id')) {
            $notes[] = 'Typ geändert';
        }
        foreach ($notes as $note) {
            Protocol::create([
                'creator_id' => $user->id,
                'theme_id'   => $theme->id,
                'protocol'   => $note,
            ]);
        }

        return redirect()->back()->with([
            'type'    => 'success',
            'Meldung' => 'Thema wurde gespeichert.',
        ]);
    }

    public function remove(Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('contribute', $meeting);

        $meeting->themes()->detach($theme->id);

        return redirect()->route('meetings.show', $meeting)->with([
            'type'    => 'success',
            'Meldung' => 'Thema wurde von der Agenda entfernt. Das Thema selbst bleibt erhalten.',
        ]);
    }

    /**
     * Thema einer anderen Gruppe des Meetings zuordnen, damit es dort
     * im Themenspeicher erhalten bleibt.
     */
    public function move(Request $request, Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('contribute', $meeting);
        $this->authorize('viewTheme', [$meeting, $theme]);

        $request->validate(['group_id' => ['nullable', 'integer']]);
        $groupId = $request->filled('group_id') ? $request->integer('group_id') : null;

        if (! $this->meetings->moveTheme($meeting, $theme, $groupId)) {
            return redirect()->back()->with([
                'type'    => 'warning',
                'Meldung' => 'Das Thema kann dieser Gruppe nicht zugeordnet werden.',
            ]);
        }

        $theme->load('group');

        return redirect()->route('meetings.themes.show', [$meeting, $theme])->with([
            'type'    => 'success',
            'Meldung' => $theme->group
                ? 'Thema gehört jetzt zur Gruppe „' . $theme->group->name . '“.'
                : 'Thema ist jetzt ein freies Thema.',
        ]);
    }

    public function show(Meeting $meeting, Theme $theme)
    {
        $this->authorize('viewTheme', [$meeting, $theme]);

        $meeting->load(['group', 'themes' => fn ($q) => $q->with('priorities')]);
        $theme->load(['type', 'group', 'ersteller', 'zugewiesen_an', 'protocols.ersteller', 'protocols.media', 'media']);

        $agenda   = $meeting->themes->sortByDesc('priority')->values();
        $position = $agenda->search(fn (Theme $t) => $t->id === $theme->id);

        $user = auth()->user();

        // Mögliche Zielgruppen (null = freies Thema) zum Umhängen des Themas
        $moveTargets = $user->can('contribute', $meeting)
            ? $this->meetings->themeMoveTargets($meeting, $theme)
            : collect();

        return view('meetings.theme', [
            'meeting'      => $meeting,
            'theme'        => $theme,
            'protocols'    => $theme->protocols->sortByDesc('created_at')->values(),
            'previous'     => $position > 0 ? $agenda[$position - 1] : null,
            'next'         => $agenda[$position + 1] ?? null,
            'position'     => $position + 1,
            'agendaCount'  => $agenda->count(),
            'groupLink'    => $theme->group && $user->groups()->contains('id', $theme->group_id)
                ? url($theme->group->name . '/themes/' . $theme->id)
                : null,
            'editableTime' => (int) config('config.protocols.editableTime', 15),
            'tasks'        => $this->tasks->tasksForTheme($theme),
            'participants' => $meeting->resolvedParticipants(),
            'moveTargets'  => $this->meetings->themeGroupOptions($meeting)->whereIn('id', $moveTargets->filter()->all())->values(),
            'canMakeFree'  => $moveTargets->contains(fn ($id) => $id === null),
            'types'        => \App\Models\Type::all(),
            'canEditTheme' => ! $theme->completed
                && ($user->can('manage', $meeting) || (int) $theme->creator_id === (int) $user->id),
            'umfragen'     => app(\App\Services\Umfragen\UmfrageService::class)->fuerThema($theme, $user),
            'darfUmfrageAnlegen' => $user->can('create', [\App\Models\Umfragen\Umfrage::class, $theme]),
            'canReopen'    => app(ThemeAbschlussService::class)->darfImMeetingWiederOeffnen($user, $meeting, $theme),
        ]);
    }

    /**
     * Abgeschlossenes Thema wieder öffnen (z. B. nach versehentlichem Abschließen beim Protokollieren).
     */
    public function reopen(Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('viewTheme', [$meeting, $theme]);

        $abschluss = app(ThemeAbschlussService::class);
        abort_unless($abschluss->darfImMeetingWiederOeffnen(auth()->user(), $meeting, $theme), 403);

        $abschluss->wiederOeffnen($theme, auth()->user());

        return redirect()->route('meetings.themes.show', [$meeting, $theme])->with([
            'type'    => 'success',
            'Meldung' => 'Thema wurde wieder geöffnet.',
        ]);
    }

    public function storeProtocol(ProtocolRequest $request, Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('viewTheme', [$meeting, $theme]);

        if ($theme->completed) {
            return redirect()->back()->with([
                'type'    => 'warning',
                'Meldung' => 'Thema ist bereits geschlossen.',
            ]);
        }

        $user     = auth()->user();
        $protocol = Protocol::create([
            'creator_id' => $user->id,
            'theme_id'   => $theme->id,
            'protocol'   => $request->input('protocol'),
        ]);

        $protocol->dateienAnhaengen($request->file('files'));

        if ($theme->type?->type === 'Aufgabe' && (int) $theme->creator_id !== (int) $user->id && $theme->ersteller) {
            // Abonnenten werden bereits über Protocol::booted() benachrichtigt
            if (!$theme->subscriptionable()->where('users_id', $theme->ersteller->id)->exists()) {
                $theme->ersteller->notify(new ProtokollErstellt($protocol, $user->name));
            }
        }

        if ((int) $request->input('completed') === 1) {
            app(ThemeAbschlussService::class)->abschliessen($theme, $user);
        }

        return redirect()->route('meetings.themes.show', [$meeting, $theme])->with([
            'type'    => 'success',
            'Meldung' => (int) $request->input('completed') === 1
                ? 'Protokoll gespeichert und Thema geschlossen.'.app(\App\Services\Umfragen\UmfrageService::class)->abschlussHinweis($theme)
                : 'Protokoll gespeichert.',
        ]);
    }

    /**
     * Aufgabe zum Thema anlegen – für alle Teilnehmenden oder ausgewählte Personen.
     */
    public function storeTask(StoreThemeTaskRequest $request, Meeting $meeting, Theme $theme): RedirectResponse
    {
        $this->authorize('viewTheme', [$meeting, $theme]);

        $participants = $meeting->resolvedParticipants();

        if ($request->wholeContext()) {
            $assignees = $participants;
        } else {
            $assignees = $participants->whereIn('id', $request->userIds())->values();
            if ($assignees->count() !== count($request->userIds())) {
                return redirect()->back()->withInput()->with([
                    'type'    => 'warning',
                    'Meldung' => 'Aufgaben können nur an Teilnehmende des Meetings vergeben werden.',
                ]);
            }
        }

        $result = $this->tasks->create($theme, $meeting, $assignees, $request->wholeContext(), $request->input('task'), $request->input('date'), auth()->user());

        if ($result['added']->isNotEmpty()) {
            $this->tasks->notify($result['task'], $result['added'], auth()->user());
        }

        return redirect()->route('meetings.themes.show', [$meeting, $theme])->with($this->tasks->resultFlash($result));
    }

    public function updateProtocol(ProtocolRequest $request, Meeting $meeting, Theme $theme, Protocol $protocol): RedirectResponse
    {
        $this->authorize('viewTheme', [$meeting, $theme]);
        abort_unless((int) $protocol->theme_id === (int) $theme->id, 404);

        $editable = (int) $protocol->creator_id === (int) auth()->id()
            && $protocol->created_at->greaterThan(now()->subMinutes((int) config('config.protocols.editableTime', 15)));

        if (! $editable && ! $theme->change_protokoll) {
            return redirect()->back()->with([
                'type'    => 'warning',
                'Meldung' => 'Das Protokoll kann nicht mehr bearbeitet werden.',
            ]);
        }

        $protocol->update(['protocol' => $request->input('protocol')]);
        $entfernt = $protocol->dateienEntfernen($request->input('dateien_entfernen'));
        $neu      = $protocol->dateienAnhaengen($request->file('files'));

        return redirect()->route('meetings.themes.show', [$meeting, $theme])->with([
            'type'    => 'success',
            'Meldung' => 'Protokoll aktualisiert.'
                .($neu ? ' '.$neu.' '.($neu === 1 ? 'Datei' : 'Dateien').' angehängt.' : '')
                .($entfernt ? ' '.$entfernt.' '.($entfernt === 1 ? 'Datei' : 'Dateien').' entfernt.' : ''),
        ]);
    }
}
