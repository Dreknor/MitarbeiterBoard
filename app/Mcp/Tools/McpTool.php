<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Mcp\Support\McpNichtGefunden;
use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use App\Services\Mcp\McpProtokollService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

/**
 * Basis aller MCP-Tools. Ein Tool
 * - ist nur sichtbar (tools/list) und aufrufbar (tools/call), wenn die Person das Modulrecht hat
 *   ($recht bzw. darfNutzen()) und das Tool im Reiter settings/MCP nicht abgeschaltet ist,
 * - nimmt nur die Parameter aus regeln() an (unbekannte → Fehler), IDs nur als echte Ganzzahlen,
 * - liest ausschließlich über dieselben Services, Policies und Scopes wie die Weboberfläche,
 * - antwortet bei fehlendem Datensatz und fehlendem Zugriff gleich (McpNichtGefunden),
 * - schreibt jeden Aufruf ins Zugriffsprotokoll (Parameter, gelieferte IDs – keine Inhalte).
 */
abstract class McpTool extends Tool
{
    /** Alle Tools sind lesend, idempotent und greifen nicht nach außen (Attribute werden nicht vererbt). */
    public function annotations(): array
    {
        return [
            (new IsReadOnly)->key() => true,
            (new IsIdempotent)->key() => true,
            (new IsOpenWorld)->key() => false,
        ];
    }

    /** Modulrecht, das zusätzlich zu „use mcp“ nötig ist (null = keins). */
    protected ?string $recht = null;

    /**
     * Validierungsregeln. Die Schlüssel der obersten Ebene sind zugleich die erlaubten Parameter.
     *
     * @return array<string, mixed>
     */
    protected function regeln(): array
    {
        return [];
    }

    /**
     * Liefert die Antwort als Array (wird als structuredContent + JSON-Text ausgegeben).
     *
     * @param  array<string, mixed>  $daten  validierte Parameter
     */
    abstract protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array;

    /** Weitere Bedingungen über das Modulrecht hinaus. */
    protected function darfNutzen(User $user): bool
    {
        return true;
    }

    public function shouldRegister(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->can('use mcp')
            && app(McpEinstellungen::class)->toolAktiv($this->name())
            && ($this->recht === null || $user->can($this->recht))
            && $this->darfNutzen($user);
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $start = microtime(true);
        $roh = $request->all();
        $antwort = new McpAntwort;
        $daten = null;

        try {
            $user = Auth::user();

            // Doppelte Absicherung: tools/call findet nur registrierte Tools, trotzdem hier erneut prüfen
            if (! $user instanceof User || ! $this->shouldRegister()) {
                throw new McpNichtGefunden;
            }

            $unbekannt = array_diff(array_keys($roh), array_keys($this->regeln()));
            if ($unbekannt !== []) {
                throw ValidationException::withMessages([
                    'parameter' => 'Unbekannte Parameter: '.implode(', ', array_map('strval', $unbekannt)),
                ]);
            }

            $daten = Validator::validate($roh, $this->regeln());
            $ergebnis = $this->ausfuehren($user, $daten, $antwort);

            $this->protokollieren('ok', null, $daten, $antwort, $start);

            $inhalte = $antwort->zusatzInhalte();
            $struktur = Response::structured($ergebnis);

            return $inhalte === []
                ? $struktur
                : Response::make([...$struktur->responses()->all(), ...$inhalte])->withStructuredContent($ergebnis);
        } catch (McpNichtGefunden $e) {
            $this->protokollieren('fehler', $e->getMessage(), $daten ?? $this->kurz($roh), $antwort, $start);

            return Response::error(McpNichtGefunden::MELDUNG);
        } catch (ValidationException $e) {
            $meldung = implode(' ', collect($e->errors())->flatten()->all());
            $this->protokollieren('fehler', 'Ungültige Parameter: '.$meldung, $this->kurz($roh), $antwort, $start);

            return Response::error('Ungültige Parameter: '.$meldung);
        } catch (Throwable $e) {
            report($e);
            $this->protokollieren('fehler', 'Interner Fehler: '.class_basename($e), $daten ?? $this->kurz($roh), $antwort, $start);

            return Response::error('Interner Fehler.');
        }
    }

    private function protokollieren(string $status, ?string $meldung, ?array $parameter, McpAntwort $antwort, float $start): void
    {
        app(McpProtokollService::class)->vormerken([
            'tool' => $this->name(),
            'status' => $status,
            'meldung' => $meldung,
            'parameter' => $parameter === [] ? null : $parameter,
            'ergebnis' => $antwort->protokollIds(),
            'anzahl' => $antwort->protokollAnzahl(),
            'datei' => $antwort->protokollDatei(),
            'dauer_ms' => (int) round((microtime(true) - $start) * 1000),
        ]);
    }

    /** Ungeprüfte Parameter nur gekürzt ins Protokoll. */
    private function kurz(array $roh): ?array
    {
        $json = json_encode($roh, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $roh === [] ? null : ['roh' => mb_substr((string) $json, 0, 500)];
    }
}
