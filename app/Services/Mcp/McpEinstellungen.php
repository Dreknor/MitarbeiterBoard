<?php

namespace App\Services\Mcp;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Einstellungen des MCP-Servers (Tabelle `settings`, Modul „MCP“).
 * Bewusst ohne den 60-Sekunden-Cache von settings(): der Hauptschalter und abgeschaltete
 * Tools wirken sofort. Werte werden je Anfrage einmal geladen.
 */
class McpEinstellungen
{
    public const MODUL = 'MCP';

    /** @var array<string, string|null>|null */
    private ?array $werte = null;

    public function aktiv(): bool
    {
        return $this->wert('mcp_aktiv') === '1';
    }

    /** @return list<string> */
    public function deaktivierteTools(): array
    {
        $liste = json_decode((string) $this->wert('mcp_tools_deaktiviert'), true);

        return is_array($liste) ? array_values(array_filter($liste, 'is_string')) : [];
    }

    public function toolAktiv(string $name): bool
    {
        return ! in_array($name, $this->deaktivierteTools(), true);
    }

    public function limitMinute(): int
    {
        return max(1, (int) ($this->wert('mcp_limit_minute') ?: 30));
    }

    public function limitTag(): int
    {
        return max(1, (int) ($this->wert('mcp_limit_tag') ?: 1000));
    }

    public function hinweisText(): string
    {
        return trim((string) $this->wert('mcp_hinweis_text'));
    }

    public function speichern(string $schluessel, string $wert): void
    {
        Setting::updateOrCreate(
            ['setting' => $schluessel],
            ['module' => self::MODUL, 'setting_name' => $schluessel, 'type' => 'hidden', 'value' => $wert]
        );

        Cache::forget('setting_'.$schluessel);
        Cache::forget('settings');
        $this->werte = null;
    }

    private function wert(string $schluessel): ?string
    {
        $this->werte ??= Setting::where('module', self::MODUL)->pluck('value', 'setting')->all();

        return isset($this->werte[$schluessel]) ? (string) $this->werte[$schluessel] : null;
    }
}
