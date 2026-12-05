<?php

namespace App\Http\Middleware;

use App\Services\Mcp\McpProtokollService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP-Server: technischer Read-only-Schutz für jeden Aufruf (läuft nach McpZugang).
 *
 * - Ist eine Leseverbindung konfiguriert (MCP_DB_USERNAME, nur SELECT-Recht), wird sie zur
 *   Standardverbindung – Schreibversuche scheitern dann schon an der Datenbank.
 * - Alles läuft in einer Transaktion, die immer zurückgerollt wird: versehentliche Schreibzugriffe
 *   (z. B. „gelesen“-Markierungen) werden nie gespeichert.
 * - Mails, Notifications, Queue-Jobs und ausgehende HTTP-Anfragen sind während des Aufrufs
 *   blockiert (Fakes, die nichts versenden).
 *
 * Erst nach dem Rollback schreibt McpProtokollService die vorgemerkten Protokolleinträge
 * über die reguläre Verbindung.
 */
class McpLesemodus
{
    public function __construct(private McpProtokollService $protokoll)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $original = DB::getDefaultConnection();
        $lese = config('mcp_server.lese_verbindung');

        if ($lese) {
            DB::setDefaultConnection($lese);
        }

        Mail::fake();
        Notification::fake();
        Queue::fake();
        Bus::fake();
        Http::preventStrayRequests();

        $verbindung = DB::connection();
        $ebene = $verbindung->transactionLevel();
        $verbindung->beginTransaction();

        try {
            return $next($request);
        } finally {
            while ($verbindung->transactionLevel() > $ebene) {
                $verbindung->rollBack();
            }

            DB::setDefaultConnection($original);
            $this->protokoll->speichern();
        }
    }
}
