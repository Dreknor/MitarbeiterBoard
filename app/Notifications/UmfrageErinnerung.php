<?php

namespace App\Notifications;

use App\Models\Umfragen\Umfrage;
use App\Notifications\Concerns\NurOhneUmfrageTeilnahme;

/**
 * Erinnerung an eine laufende Umfrage – nur an Personen, die noch nicht teilgenommen haben
 * (automatisch einen Tag vor dem Ende oder manuell, höchstens einmal am Tag).
 */
class UmfrageErinnerung extends Benachrichtigung
{
    use NurOhneUmfrageTeilnahme;

    protected bool $keineMailBeiAbwesenheit = true;

    public function __construct(public Umfrage $umfrage, public bool $automatisch = false)
    {
    }

    public function kategorie(): string
    {
        return 'umfragen';
    }

    public function titel(object $notifiable): string
    {
        return 'Erinnerung: Umfrage „'.$this->umfrage->titel.'“';
    }

    public function text(object $notifiable): string
    {
        if ($this->umfrage->ende_at) {
            return 'Sie haben noch nicht teilgenommen – die Umfrage endet am '.$this->umfrage->ende_at->format('d.m.Y').' um '.$this->umfrage->ende_at->format('H:i').' Uhr.';
        }

        return 'Sie haben noch nicht teilgenommen.';
    }

    public function aktionText(): string
    {
        return 'Jetzt teilnehmen';
    }

    public function url(object $notifiable): ?string
    {
        return route('umfragen.show', $this->umfrage->id);
    }

    public function zusatzdaten(object $notifiable): array
    {
        return ['umfrage_id' => $this->umfrage->id];
    }
}
