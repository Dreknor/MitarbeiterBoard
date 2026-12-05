<?php

namespace App\Mcp\Support;

use Laravel\Mcp\Response;

/**
 * Sammelt, was ein Tool-Aufruf ins Protokoll schreibt (gelieferte IDs je Art, Anzahl,
 * Dateimetadaten) und optionale Zusatzinhalte (Bild/Datei als Binärinhalt).
 */
class McpAntwort
{
    /** @var array<string, list<int>> */
    private array $ids = [];

    private ?int $anzahl = null;

    private ?array $datei = null;

    /** @var list<Response> */
    private array $zusatz = [];

    /** Gelieferte Datensätze einer Art fürs Protokoll vermerken. */
    public function ids(string $art, iterable $ids): static
    {
        foreach ($ids as $id) {
            $this->ids[$art][] = (int) $id;
        }

        return $this;
    }

    public function anzahl(int $anzahl): static
    {
        $this->anzahl = $anzahl;

        return $this;
    }

    public function datei(array $metadaten): static
    {
        $this->datei = $metadaten;

        return $this;
    }

    public function zusatz(Response $inhalt): static
    {
        $this->zusatz[] = $inhalt;

        return $this;
    }

    public function protokollIds(): ?array
    {
        return $this->ids === [] ? null : array_map(fn ($l) => array_values(array_unique($l)), $this->ids);
    }

    public function protokollAnzahl(): ?int
    {
        return $this->anzahl ?? ($this->ids === [] ? null : array_sum(array_map('count', $this->protokollIds())));
    }

    public function protokollDatei(): ?array
    {
        return $this->datei;
    }

    /** @return list<Response> */
    public function zusatzInhalte(): array
    {
        return $this->zusatz;
    }
}
