<?php

namespace App\Policies;

use App\Models\Theme;
use App\Models\Umfragen\Umfrage;
use App\Models\User;
use App\Services\Umfragen\UmfrageService;

/**
 * Zugriff auf Umfragen. Alle Regeln liegen im UmfrageService.
 *
 * - Anlegen/Teilnehmen: Teilnahmeberechtigte des Themas (Gruppe + Meetings des Themas)
 * - Bearbeiten, Zurücksetzen, Erinnern: nur die erstellende Person
 * - Beenden, Löschen: erstellende Person oder `manage surveys`
 * - Ergebnisse/Export: nach den Sichtbarkeitsregeln der Umfrage (`manage surveys` gibt keinen Einblick)
 */
class UmfragePolicy
{
    public function __construct(private UmfrageService $service)
    {
    }

    public function create(User $user, Theme $theme): bool
    {
        return $this->service->darfAnlegen($user, $theme);
    }

    public function view(User $user, Umfrage $umfrage): bool
    {
        return $this->service->darfSehen($user, $umfrage);
    }

    public function answer(User $user, Umfrage $umfrage): bool
    {
        return $this->service->darfAntworten($user, $umfrage);
    }

    public function update(User $user, Umfrage $umfrage): bool
    {
        return $this->service->istErsteller($user, $umfrage) && $umfrage->beendet_at === null;
    }

    public function reset(User $user, Umfrage $umfrage): bool
    {
        return $this->service->istErsteller($user, $umfrage) && $umfrage->beendet_at === null;
    }

    public function remind(User $user, Umfrage $umfrage): bool
    {
        return $this->service->istErsteller($user, $umfrage) && $umfrage->laeuft();
    }

    public function close(User $user, Umfrage $umfrage): bool
    {
        return $this->service->darfVerwalten($user, $umfrage) && ! $umfrage->istBeendet();
    }

    public function delete(User $user, Umfrage $umfrage): bool
    {
        return $this->service->darfVerwalten($user, $umfrage);
    }

    public function viewResults(User $user, Umfrage $umfrage): bool
    {
        return $this->service->darfErgebnisseSehen($user, $umfrage);
    }
}
