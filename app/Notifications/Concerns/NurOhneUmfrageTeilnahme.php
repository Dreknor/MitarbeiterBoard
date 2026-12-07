<?php

namespace App\Notifications\Concerns;

use App\Models\Umfragen\Umfrage;
use App\Models\User;
use App\Services\Umfragen\UmfrageService;

/**
 * Umfrage-Benachrichtigungen werden über die Queue zugestellt. Beim Zustellen
 * (nicht beim Auslösen) wird noch einmal geprüft, ob die Umfrage noch läuft und
 * die Person noch nicht teilgenommen hat – sonst käme z. B. eine Erinnerung an,
 * obwohl die Antwort inzwischen abgegeben wurde.
 */
trait NurOhneUmfrageTeilnahme
{
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $notifiable instanceof User) {
            return true;
        }

        $umfrage = Umfrage::find($this->umfrage->id);

        return $umfrage !== null
            && $umfrage->laeuft()
            && ! app(UmfrageService::class)->hatTeilgenommen($umfrage, $notifiable);
    }
}
