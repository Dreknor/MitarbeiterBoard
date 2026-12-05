<?php

namespace App\Services\Mcp;

use App\Models\Mcp\McpProtokoll;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Zugriffsprotokoll des MCP-Servers. Tools merken ihre Einträge während der Anfrage vor
 * (vormerken()); McpLesemodus schreibt sie erst nach dem Zurückrollen der Lese-Transaktion
 * über die reguläre Verbindung (speichern()). Abgelehnte Anfragen schreibt McpZugang direkt.
 *
 * Gespeichert werden Parameter, gelieferte IDs und Dateimetadaten – nie Inhalte.
 */
class McpProtokollService
{
    /** @var list<array<string, mixed>> */
    private array $vorgemerkt = [];

    private ?int $userId = null;

    private ?int $tokenId = null;

    private ?string $ip = null;

    /** Reguläre Verbindung, festgehalten bevor McpLesemodus ggf. auf die Leseverbindung umschaltet */
    private string $verbindung;

    public function __construct()
    {
        $this->verbindung = (string) config('database.default');
    }

    /** Wird von McpZugang gesetzt, sobald die Person feststeht. */
    public function kontext(?int $userId, ?int $tokenId, ?string $ip): void
    {
        $this->userId = $userId;
        $this->tokenId = $tokenId;
        $this->ip = $ip;
    }

    /**
     * @param  array{tool: string, status: string, meldung?: ?string, parameter?: ?array, ergebnis?: ?array, anzahl?: ?int, datei?: ?array, dauer_ms?: ?int}  $eintrag
     */
    public function vormerken(array $eintrag): void
    {
        $this->vorgemerkt[] = $eintrag;
    }

    /** Vorgemerkte Einträge schreiben (nach dem Rollback). */
    public function speichern(): void
    {
        $eintraege = $this->vorgemerkt;
        $this->vorgemerkt = [];

        foreach ($eintraege as $eintrag) {
            $this->schreiben($eintrag);
        }
    }

    public function abgelehnt(string $meldung, ?int $userId = null, ?int $tokenId = null, ?string $ip = null): void
    {
        $this->schreiben([
            'tool' => null,
            'status' => 'abgelehnt',
            'meldung' => $meldung,
        ], $userId, $tokenId, $ip);
    }

    /** Täglich: Einträge älter als config('mcp_server.protokoll_tage') löschen. */
    public function bereinigen(): int
    {
        return McpProtokoll::where('created_at', '<', now()->subDays((int) config('mcp_server.protokoll_tage', 90)))->delete();
    }

    private function schreiben(array $eintrag, ?int $userId = null, ?int $tokenId = null, ?string $ip = null): void
    {
        try {
            $protokoll = new McpProtokoll;
            // Immer die reguläre (schreibbare) Verbindung, auch wenn Tools über die Leseverbindung laufen
            $protokoll->setConnection($this->verbindung);
            $protokoll->fill([
                'user_id' => $userId ?? $this->userId,
                'token_id' => $tokenId ?? $this->tokenId,
                'ip' => $ip ?? $this->ip,
                'tool' => $eintrag['tool'] ?? null,
                'status' => $eintrag['status'],
                'meldung' => isset($eintrag['meldung']) ? mb_substr((string) $eintrag['meldung'], 0, 255) : null,
                'parameter' => $eintrag['parameter'] ?? null,
                'ergebnis' => $eintrag['ergebnis'] ?? null,
                'anzahl' => $eintrag['anzahl'] ?? null,
                'datei' => $eintrag['datei'] ?? null,
                'dauer_ms' => $eintrag['dauer_ms'] ?? null,
            ]);
            $protokoll->save();
        } catch (Throwable $e) {
            // Das Protokoll darf nie stumm fehlen: wenigstens ins Log
            Log::error('MCP: Protokolleintrag konnte nicht gespeichert werden', ['fehler' => $e->getMessage(), 'eintrag' => $eintrag]);
        }
    }
}
