<?php

namespace App\Notifications;

use App\Models\Umfragen\Umfrage;

/**
 * Alle Antworten einer Umfrage wurden zurückgesetzt – an alle, die schon geantwortet hatten.
 */
class UmfrageZurueckgesetzt extends Benachrichtigung
{
    public function __construct(public Umfrage $umfrage)
    {
    }

    public function kategorie(): string
    {
        return 'umfragen';
    }

    public function titel(object $notifiable): string
    {
        return 'Bitte erneut teilnehmen: „'.$this->umfrage->titel.'“';
    }

    public function text(object $notifiable): string
    {
        return 'Die Umfrage wurde geändert und alle Antworten wurden zurückgesetzt. Ihre bisherige Antwort zählt nicht mehr.';
    }

    public function aktionText(): string
    {
        return 'Erneut teilnehmen';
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
