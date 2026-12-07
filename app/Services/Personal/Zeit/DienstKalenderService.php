<?php

namespace App\Services\Personal\Zeit;

use App\Models\personal\Roster;
use App\Models\personal\WorkingTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Spatie\GoogleCalendar\Event;

/**
 * Optionaler Abgleich der Dienste (Arbeitszeiten) mit dem Google-Kalender, den eine Person
 * in ihren Stammdaten hinterlegt hat (`employe_data.google_calendar_link`).
 *
 * Einzige Stelle für alle Google-Aufrufe des Dienstplans: einzelne Änderungen
 * (`abgleichen()`), ganze Pläne nach Anlegen/Kopieren/Zurücksetzen (`planAbgleichen()`)
 * und entfernte Dienste (`entfernen()`, aus dem WorkingTimeObserver).
 */
class DienstKalenderService
{
    public const TITEL = 'Dienst';

    public function kalender(WorkingTime $workingTime): ?string
    {
        $kalender = $workingTime->employe?->employe_data?->google_calendar_link;

        return is_string($kalender) && trim($kalender) !== '' ? trim($kalender) : null;
    }

    /**
     * Eintrag einer Arbeitszeit anlegen, ändern oder (ohne Zeiten) löschen.
     *
     * @return string|null Hinweis, wenn der Kalendereintrag fehlgeschlagen ist
     */
    public function abgleichen(WorkingTime $workingTime, ?Roster $roster = null): ?string
    {
        $roster ??= $workingTime->roster;
        $kalender = $this->kalender($workingTime);
        if ($kalender === null || $roster === null || $roster->type === 'template') {
            return null;
        }

        try {
            $hatZeit = $workingTime->start !== null && $workingTime->end !== null;

            if ($workingTime->googleCalendarId !== null) {
                if ($hatZeit) {
                    $this->ereignisAktualisieren($kalender, $workingTime->googleCalendarId, $workingTime->start, $workingTime->end);
                } else {
                    $this->ereignisLoeschen($kalender, $workingTime->googleCalendarId);
                    $workingTime->forceFill(['googleCalendarId' => null])->saveQuietly();
                }
            } elseif ($hatZeit) {
                $id = $this->ereignisAnlegen($kalender, $workingTime->start, $workingTime->end);
                $workingTime->forceFill(['googleCalendarId' => $id])->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::error('Arbeitszeit: Kalendereintrag fehlgeschlagen', ['working_time' => $workingTime->id, 'message' => $e->getMessage()]);

            return 'Arbeitszeit gespeichert, aber der Kalendereintrag ist fehlgeschlagen.';
        }

        return null;
    }

    /**
     * Alle Dienste eines Plans eintragen, die noch keinen Kalendereintrag haben
     * (neu angelegte, kopierte oder zurückgesetzte Pläne).
     *
     * @return array{eingetragen: int, fehler: int}
     */
    public function planAbgleichen(Roster $roster): array
    {
        $ergebnis = ['eingetragen' => 0, 'fehler' => 0];
        if ($roster->type === 'template' || $roster->trashed()) {
            return $ergebnis;
        }

        $zeiten = $roster->working_times()
            ->whereNull('googleCalendarId')
            ->whereNotNull('start')
            ->whereNotNull('end')
            ->with('employe.employe_data')
            ->get();

        foreach ($zeiten as $workingTime) {
            if ($this->kalender($workingTime) === null) {
                continue;
            }
            if ($this->abgleichen($workingTime, $roster) === null) {
                $ergebnis['eingetragen']++;
            } else {
                $ergebnis['fehler']++;
            }
        }

        return $ergebnis;
    }

    /**
     * Kalendereintrag eines entfernten Dienstes löschen. Fehler werden nur protokolliert.
     */
    public function entfernen(WorkingTime $workingTime): void
    {
        $kalender = $this->kalender($workingTime);
        if ($workingTime->googleCalendarId === null || $kalender === null) {
            return;
        }

        try {
            $this->ereignisLoeschen($kalender, $workingTime->googleCalendarId);
        } catch (\Throwable $e) {
            Log::error('Arbeitszeit: Kalendereintrag konnte nicht gelöscht werden', ['working_time' => $workingTime->id, 'message' => $e->getMessage()]);
        }
    }

    // ---------------------------------------------------------------------
    // Google-Aufrufe (in Tests überschrieben)
    // ---------------------------------------------------------------------

    protected function ereignisAnlegen(string $kalender, CarbonInterface $start, CarbonInterface $ende): string
    {
        return Event::create(['name' => self::TITEL, 'startDateTime' => $start, 'endDateTime' => $ende], $kalender)->id;
    }

    protected function ereignisAktualisieren(string $kalender, string $id, CarbonInterface $start, CarbonInterface $ende): void
    {
        $event = Event::find($id, $kalender);
        $event->startDateTime = $start;
        $event->endDateTime = $ende;
        $event->save();
    }

    protected function ereignisLoeschen(string $kalender, string $id): void
    {
        Event::find($id, $kalender)->delete();
    }
}
