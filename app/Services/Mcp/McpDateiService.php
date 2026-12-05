<?php

namespace App\Services\Mcp;

use App\Mcp\Support\McpNichtGefunden;
use App\Mcp\Support\McpText;
use App\Models\Protocol;
use App\Models\Theme;
use Illuminate\Support\Collection;
use Smalot\PdfParser\Parser as PdfParser;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
use ZipArchive;

/**
 * Dateien eines Themas für den MCP-Server: aktuelle Dateien des Themas und Anhänge seiner
 * (nicht gelöschten) Protokolle – keine archivierten Dateien. Den Zugriff auf das Thema prüft
 * der Aufrufer (Theme::sichtbarFuer()); hier wird nur sichergestellt, dass die Datei wirklich
 * zu diesem Thema gehört.
 *
 * Ausgeliefert werden nur Dateitypen aus config('mcp_server.dateitypen') bis
 * config('mcp_server.datei_max_bytes'); Text wird auf dem Server extrahiert.
 */
class McpDateiService
{
    /** @return Collection<int, Media> */
    public function dateien(Theme $theme): Collection
    {
        $themenDateien = $theme->getMedia()
            ->reject(fn (Media $m) => (bool) $m->getCustomProperty('archiviert'));

        $protokollIds = Protocol::where('theme_id', $theme->id)->pluck('id');
        $protokollDateien = Media::query()
            ->where('model_type', (new Protocol)->getMorphClass())
            ->whereIn('model_id', $protokollIds)
            ->orderBy('id')
            ->get();

        return $themenDateien->concat($protokollDateien)->values();
    }

    public function finden(Theme $theme, int $mediaId): Media
    {
        $datei = $this->dateien($theme)->first(fn (Media $m) => (int) $m->id === $mediaId);

        if (! $datei) {
            throw new McpNichtGefunden('Datei gehört nicht zum Thema oder ist archiviert');
        }

        return $datei;
    }

    /** Metadaten für Listen und das Protokoll – nie Pfade oder URLs. */
    public function metadaten(Media $datei): array
    {
        return [
            'datei_id' => (int) $datei->id,
            'name' => $datei->file_name,
            'typ' => $this->endung($datei),
            'groesse_bytes' => (int) $datei->size,
            'quelle' => $datei->model_type === (new Protocol)->getMorphClass() ? 'protokoll' : 'thema',
            'protokoll_id' => $datei->model_type === (new Protocol)->getMorphClass() ? (int) $datei->model_id : null,
            'hochgeladen' => McpText::zeit($datei->created_at),
            'lesbar' => $this->lesbar($datei),
        ];
    }

    public function lesbar(Media $datei): bool
    {
        return $this->mimeType($datei) !== null && (int) $datei->size <= (int) config('mcp_server.datei_max_bytes');
    }

    public function mimeType(Media $datei): ?string
    {
        return config('mcp_server.dateitypen')[$this->endung($datei)] ?? null;
    }

    public function istBild(Media $datei): bool
    {
        return str_starts_with((string) $this->mimeType($datei), 'image/');
    }

    /** Rohinhalt (nur für lesbare Dateien). */
    public function inhalt(Media $datei): string
    {
        $pfad = $datei->getPath();

        if (! $this->lesbar($datei) || ! is_file($pfad) || filesize($pfad) > (int) config('mcp_server.datei_max_bytes')) {
            throw new McpNichtGefunden('Datei nicht lesbar');
        }

        return (string) file_get_contents($pfad);
    }

    /** Text der Datei, gekürzt auf config('mcp_server.datei_text_max_zeichen'). */
    public function text(Media $datei): ?string
    {
        $inhalt = $this->inhalt($datei);
        $max = (int) config('mcp_server.datei_text_max_zeichen', 50000);

        $text = match ($this->endung($datei)) {
            'pdf' => $this->pdfText($inhalt),
            'docx' => $this->docxText($datei->getPath()),
            'txt', 'md', 'csv' => $this->utf8($inhalt),
            default => null,
        };

        return $text === null ? null : McpText::kuerzen(trim($text), $max);
    }

    private function endung(Media $datei): string
    {
        return strtolower(pathinfo((string) $datei->file_name, PATHINFO_EXTENSION));
    }

    private function pdfText(string $inhalt): ?string
    {
        try {
            return (new PdfParser)->parseContent($inhalt)->getText();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * DOCX: nur word/document.xml, gelesen als Zeichenkette (kein XML-Parser → keine externen Entitäten),
     * höchstens 20 MB entpackt (Schutz vor Zip-Bomben).
     */
    private function docxText(string $pfad): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($pfad, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $stream = $zip->getStream('word/document.xml');
            if ($stream === false) {
                return null;
            }

            $xml = stream_get_contents($stream, 20 * 1024 * 1024);
            fclose($stream);
        } finally {
            $zip->close();
        }

        $xml = preg_replace('/<\/w:p>/', "\n", (string) $xml);
        $xml = preg_replace('/<w:tab\/>/', "\t", (string) $xml);
        $xml = preg_replace('/<w:br\/>/', "\n", (string) $xml);

        return html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function utf8(string $inhalt): string
    {
        return mb_check_encoding($inhalt, 'UTF-8') ? $inhalt : mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    }
}
