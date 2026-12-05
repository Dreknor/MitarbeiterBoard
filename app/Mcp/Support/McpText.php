<?php

namespace App\Mcp\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Datensparsame Aufbereitung für MCP-Antworten: Klartext statt HTML, gekürzt;
 * Personen nur mit Namen; Links nur auf die eigene Anwendung.
 */
class McpText
{
    /** Bereinigtes HTML → Klartext, gekürzt auf $max Zeichen (Standard: mcp_server.text_max_zeichen). */
    public static function klartext(?string $html, ?int $max = null): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $text = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6]|\/tr)\b[^>]*>/i', "\n", $html);
        $text = preg_replace('/<li\b[^>]*>/i', '- ', (string) $text);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = trim((string) preg_replace("/\n\s*\n+/", "\n\n", (string) $text));

        return self::kuerzen($text, $max);
    }

    public static function kuerzen(?string $text, ?int $max = null): ?string
    {
        if ($text === null) {
            return null;
        }

        $max ??= (int) config('mcp_server.text_max_zeichen', 20000);

        return mb_strlen($text) > $max
            ? mb_substr($text, 0, $max)."\n[… gekürzt – vollständig in der Weboberfläche]"
            : $text;
    }

    /** Andere Personen nur mit Namen – keine E-Mail, Telefonnummer oder Adresse. */
    public static function person(?User $user): ?string
    {
        return $user?->name;
    }

    /** Nur Links auf die eigene Anwendung (gleicher Host wie APP_URL). */
    public static function link(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return parse_url($url, PHP_URL_HOST) === $host ? $url : null;
    }

    public static function datum(?CarbonInterface $datum): ?string
    {
        return $datum?->toDateString();
    }

    public static function zeit(?CarbonInterface $zeit): ?string
    {
        return $zeit?->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i');
    }
}
