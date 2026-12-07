<?php

namespace App\Notifications;

use App\Models\Umfragen\Umfrage;
use App\Notifications\Concerns\NurOhneUmfrageTeilnahme;

/**
 * Eine Umfrage an einem Thema hat begonnen (an alle Teilnahmeberechtigten außer der erstellenden Person).
 */
class UmfrageGestartet extends Benachrichtigung
{
    use NurOhneUmfrageTeilnahme;

    public function __construct(public Umfrage $umfrage)
    {
    }

    public function kategorie(): string
    {
        return 'umfragen';
    }

    public function titel(object $notifiable): string
    {
        return ($this->umfrage->anonym ? 'Neue anonyme Umfrage' : 'Neue Umfrage').': '.$this->umfrage->titel;
    }

    public function text(object $notifiable): string
    {
        $text = 'Thema „'.$this->umfrage->theme?->theme.'“';
        if ($this->umfrage->ende_at) {
            $text .= ' · bis '.$this->umfrage->ende_at->format('d.m.Y H:i').' Uhr';
        }

        return $text;
    }

    public function aktionText(): string
    {
        return 'Zur Umfrage';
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
