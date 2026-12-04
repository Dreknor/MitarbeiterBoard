<?php

namespace App\Services\Themes;

use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\Theme;
use App\Models\User;

/**
 * Abschließen und Wiederöffnen von Themen (Gruppen- und Meeting-Themen).
 *
 * Beides wird im Protokollverlauf vermerkt, damit nachvollziehbar bleibt,
 * wer ein Thema wann geschlossen oder wieder geöffnet hat.
 */
class ThemeAbschlussService
{
    public const TEXT_GESCHLOSSEN = 'Thema geschlossen';

    public const TEXT_WIEDER_GEOEFFNET = 'Thema wieder geöffnet';

    /**
     * Gruppen-Themen: Abschließen braucht das Recht „complete theme“.
     */
    public function darfAbschliessen(User $user, Theme $theme): bool
    {
        return ! $theme->completed && $user->can('complete theme');
    }

    /**
     * Wer abschließen darf, darf auch wieder öffnen (versehentliches Abschließen
     * rückgängig machen); zusätzlich das bisherige Sonderrecht „unarchive theme“.
     */
    public function darfWiederOeffnen(User $user, Theme $theme): bool
    {
        return (bool) $theme->completed
            && ($user->can('complete theme') || $user->can('unarchive theme'));
    }

    /**
     * Meeting-Themen: Teilnehmende können ein Thema beim Protokollieren
     * abschließen – sie dürfen es deshalb auch wieder öffnen.
     */
    public function darfImMeetingWiederOeffnen(User $user, Meeting $meeting, Theme $theme): bool
    {
        return (bool) $theme->completed
            && ($user->can('contribute', $meeting) || $this->darfWiederOeffnen($user, $theme));
    }

    public function abschliessen(Theme $theme, User $user): void
    {
        if ($theme->completed) {
            return;
        }

        $theme->update(['completed' => 1]);

        Protocol::create([
            'creator_id' => $user->id,
            'theme_id'   => $theme->id,
            'protocol'   => self::TEXT_GESCHLOSSEN,
        ]);
    }

    public function wiederOeffnen(Theme $theme, User $user): void
    {
        if (! $theme->completed) {
            return;
        }

        $theme->update(['completed' => 0]);

        Protocol::create([
            'creator_id' => $user->id,
            'theme_id'   => $theme->id,
            'protocol'   => self::TEXT_WIEDER_GEOEFFNET,
        ]);
    }
}
