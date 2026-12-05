<?php

namespace App\Services\Mcp;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Prüfpunkte für den MCP-Server (Reiter settings/MCP und `php artisan mcp:pruefen`).
 * Stufe: ok | hinweis | warnung (warnung = etwas zu tun, Exit-Code 1).
 */
class McpPruefung
{
    public function __construct(private McpEinstellungen $einstellungen)
    {
    }

    /** @return list<array{stufe: string, text: string}> */
    public function punkte(): array
    {
        $punkte = [];

        $punkte[] = $this->einstellungen->aktiv()
            ? ['stufe' => 'ok', 'text' => 'Der MCP-Server ist eingeschaltet.']
            : ['stufe' => 'hinweis', 'text' => 'Der MCP-Server ist abgeschaltet (Hauptschalter).'];

        $https = str_starts_with((string) config('app.url'), 'https://');
        if (! config('mcp_server.nur_https', true)) {
            $punkte[] = ['stufe' => 'warnung', 'text' => 'MCP_NUR_HTTPS=false – der Endpoint nimmt auch unverschlüsselte Anfragen an.'];
        } elseif (! $https) {
            $punkte[] = ['stufe' => 'warnung', 'text' => 'APP_URL beginnt nicht mit https:// – der Endpoint verlangt HTTPS.'];
        } else {
            $punkte[] = ['stufe' => 'ok', 'text' => 'Nur HTTPS.'];
        }

        $lese = config('mcp_server.lese_verbindung');
        if (! $lese) {
            $punkte[] = ['stufe' => 'warnung', 'text' => 'Keine Leseverbindung (MCP_DB_USERNAME) – Schreibversuche verhindert nur die zurückgerollte Transaktion. Empfohlen: eigener MySQL-Nutzer nur mit SELECT-Recht.'];
        } else {
            $punkte[] = $this->leseverbindungPruefen($lese);

            if (in_array(config('cache.default'), ['database'], true)) {
                $punkte[] = ['stufe' => 'warnung', 'text' => 'Cache-Treiber „database“ zusammen mit der Leseverbindung: Cache-Schreibzugriffe schlagen während MCP-Aufrufen fehl.'];
            }
        }

        try {
            $rollen = Role::whereHas('permissions', fn ($q) => $q->where('name', 'use mcp'))->pluck('name')->all();
            $personen = Permission::where('name', 'use mcp')->exists()
                ? User::permission('use mcp')->count()
                : 0;
            $punkte[] = [
                'stufe' => 'hinweis',
                'text' => 'Recht „use mcp“: '.$personen.' Person(en)'.($rollen ? ', über Rollen: '.implode(', ', $rollen) : ', keiner Rolle zugewiesen').'.',
            ];
        } catch (Throwable) {
            $punkte[] = ['stufe' => 'warnung', 'text' => 'Recht „use mcp“ fehlt – Migration ausführen.'];
        }

        return $punkte;
    }

    public function allesOk(): bool
    {
        return collect($this->punkte())->doesntContain('stufe', 'warnung');
    }

    /** Die Leseverbindung muss lesen können und darf nicht schreiben können. */
    private function leseverbindungPruefen(string $name): array
    {
        try {
            $db = \Illuminate\Support\Facades\DB::connection($name);
            $db->select('select 1');

            $rechte = collect($db->select('SHOW GRANTS FOR CURRENT_USER()'))
                ->map(fn ($zeile) => strtoupper((string) array_values((array) $zeile)[0]))
                ->implode("\n");

            foreach (['ALL PRIVILEGES', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER'] as $recht) {
                if (preg_match('/GRANT .*\b'.$recht.'\b.* ON/', $rechte)) {
                    return ['stufe' => 'warnung', 'text' => 'Die Leseverbindung „'.$name.'“ hat das Recht '.$recht.' – sie darf nur SELECT haben.'];
                }
            }

            return ['stufe' => 'ok', 'text' => 'Leseverbindung „'.$name.'“ erreichbar, nur lesend.'];
        } catch (Throwable $e) {
            return ['stufe' => 'warnung', 'text' => 'Leseverbindung „'.$name.'“ nicht nutzbar: '.mb_substr($e->getMessage(), 0, 150)];
        }
    }
}
