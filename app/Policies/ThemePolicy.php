<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\Theme;
use App\Models\User;

/**
 * Lesezugriff auf Themen (inkl. Protokolle und Dateien).
 *
 * Sichtbar ist ein Thema für
 * - Mitglieder der Gruppe des Themas (User::groups(), also inkl. „see unprotected groups“ wie die Gruppen-Routen),
 * - Teilnehmende eines Meetings, auf dessen Tagesordnung das Thema steht (wie MeetingPolicy::viewTheme).
 *
 * Freie Themen (ohne Gruppe) sind nur über die Meeting-Bedingung sichtbar.
 * Einzige Quelle für die Regel ist Theme::scopeSichtbarFuer().
 */
class ThemePolicy
{
    public function view(User $user, Theme $theme): bool
    {
        return Theme::query()->whereKey($theme->id)->sichtbarFuer($user)->exists();
    }
}
