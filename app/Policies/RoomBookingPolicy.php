<?php

namespace App\Policies;

use App\Models\RoomBooking;
use App\Models\User;

/**
 * Rechte an Raumbuchungen.
 *
 * - Ansehen: alle mit `view roomBooking`.
 * - Anlegen: `create roomBooking` oder `manage rooms`.
 * - Ändern/Löschen: die buchende Person (mit Buchungsrecht) oder `manage rooms`.
 *   Stundenplan-/Vertretungsplan-Einträge sowie Buchungen, die zu einem Meeting oder
 *   Kalendertermin gehören, ändert nur `manage rooms` – sonst laufen sie auseinander.
 */
class RoomBookingPolicy
{
    public function view(User $user, RoomBooking $booking): bool
    {
        return $user->can('view roomBooking');
    }

    public function create(User $user): bool
    {
        return $user->canAny(['create roomBooking', 'manage rooms']);
    }

    public function update(User $user, RoomBooking $booking): bool
    {
        if ($user->can('manage rooms')) {
            return true;
        }

        if ($this->istVerknuepft($booking)) {
            return false;
        }

        return $booking->users_id !== null
            && (int) $booking->users_id === (int) $user->id
            && $user->can('create roomBooking');
    }

    public function delete(User $user, RoomBooking $booking): bool
    {
        return $this->update($user, $booking);
    }

    /** Woher die Buchung kommt, wenn sie nicht hier bearbeitet werden kann (null = normale Buchung). */
    public static function verknuepfungHinweis(RoomBooking $booking): ?string
    {
        return match (true) {
            in_array($booking->source, ['indiware_xml', 'indiware_vp'], true) => 'Dieser Eintrag stammt aus dem Stunden- bzw. Vertretungsplan.',
            $booking->meeting_id !== null => 'Diese Buchung gehört zu einem Meeting – bitte dort ändern.',
            $booking->ox_verbund_uid !== null => 'Diese Buchung gehört zu einem Kalendertermin – bitte im Kalender ändern.',
            default => null,
        };
    }

    protected function istVerknuepft(RoomBooking $booking): bool
    {
        return self::verknuepfungHinweis($booking) !== null;
    }
}
