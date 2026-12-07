<?php

namespace App\Jobs\Personal;

use App\Models\personal\Roster;
use App\Services\Personal\Zeit\DienstKalenderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Trägt alle Dienste eines (neu angelegten, kopierten oder zurückgesetzten) Dienstplans
 * in die hinterlegten Google-Kalender ein. Läuft nach dem Commit, damit der Plan vollständig ist.
 */
class DienstplanKalenderAbgleichen implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public readonly int $rosterId)
    {
        $this->afterCommit();
    }

    public function handle(DienstKalenderService $kalender): void
    {
        $roster = Roster::find($this->rosterId);
        if ($roster === null) {
            return;
        }

        $ergebnis = $kalender->planAbgleichen($roster);
        if ($ergebnis['fehler'] > 0 && $this->attempts() < $this->tries) {
            // bereits eingetragene Dienste haben eine googleCalendarId und werden nicht erneut angelegt
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
