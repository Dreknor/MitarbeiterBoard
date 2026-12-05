<?php

namespace App\Mcp\Support;

use Laravel\Mcp\Server\Concerns\HasMeta;
use Laravel\Mcp\Server\Contracts\Content;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;

/**
 * Datei als eingebettete Ressource in einer Tool-Antwort (MCP „resource“-Inhalt mit blob).
 * Die URI ist ein reiner Bezeichner (kein abrufbarer Link), damit kein Download am Protokoll vorbeiläuft.
 */
class EingebetteteDatei implements Content
{
    use HasMeta;

    public function __construct(private string $daten, private string $mimeType, private string $uri)
    {
    }

    public function toTool(Tool $tool): array
    {
        return $this->toArray();
    }

    public function toPrompt(Prompt $prompt): array
    {
        return $this->toArray();
    }

    public function toResource(Resource $resource): array
    {
        return $this->toArray()['resource'];
    }

    public function __toString(): string
    {
        return $this->daten;
    }

    public function toArray(): array
    {
        return $this->mergeMeta([
            'type' => 'resource',
            'resource' => [
                'uri' => $this->uri,
                'mimeType' => $this->mimeType,
                'blob' => base64_encode($this->daten),
            ],
        ]);
    }
}
