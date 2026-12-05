<?php

namespace App\Http\Controllers;

use App\Mcp\MitarbeiterBoardServer;
use App\Models\Mcp\McpProtokoll;
use App\Models\User;
use App\Services\Mcp\McpEinstellungen;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * MCP-Server verwalten: Reiter „MCP“ der Einstellungen (`edit settings`) und
 * Zugriffsprotokoll aller Personen (`view mcp log`).
 */
class McpEinstellungenController extends Controller
{
    public function __construct(private McpEinstellungen $einstellungen)
    {
    }

    /** POST mcp/einstellungen */
    public function update(Request $request)
    {
        $toolNamen = collect(MitarbeiterBoardServer::TOOLS)->map(fn (string $k) => app($k)->name())->all();

        $daten = $request->validate([
            'aktiv' => ['nullable', 'boolean'],
            'tools' => ['nullable', 'array'],
            'tools.*' => ['string', Rule::in($toolNamen)],
            'limit_minute' => ['required', 'integer', 'min:1', 'max:600'],
            'limit_tag' => ['required', 'integer', 'min:1', 'max:100000'],
            'hinweis' => ['required', 'string', 'min:20', 'max:2000'],
        ], [], [
            'limit_minute' => 'Aufrufe je Minute',
            'limit_tag' => 'Aufrufe je Tag',
            'hinweis' => 'Datenschutz-Hinweis',
        ]);

        $aktiviert = $daten['tools'] ?? [];
        $deaktiviert = array_values(array_diff($toolNamen, $aktiviert));

        $this->einstellungen->speichern('mcp_aktiv', ! empty($daten['aktiv']) ? '1' : '0');
        $this->einstellungen->speichern('mcp_tools_deaktiviert', json_encode($deaktiviert));
        $this->einstellungen->speichern('mcp_limit_minute', (string) $daten['limit_minute']);
        $this->einstellungen->speichern('mcp_limit_tag', (string) $daten['limit_tag']);
        $this->einstellungen->speichern('mcp_hinweis_text', trim($daten['hinweis']));

        return redirect()->to(url('settings/MCP'))->with(['type' => 'success', 'Meldung' => 'MCP-Einstellungen gespeichert.']);
    }

    /** GET mcp/protokoll – alle Zugriffe (Filter Person/Tool/Status) */
    public function protokoll(Request $request)
    {
        $filter = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'tool' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::in(['ok', 'fehler', 'abgelehnt'])],
        ]);

        $eintraege = McpProtokoll::with('user:id,name')
            ->when($filter['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filter['tool'] ?? null, fn ($q, $tool) => $q->where('tool', $tool))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(100)
            ->withQueryString();

        return view('mcp.protokoll', [
            'eintraege' => $eintraege,
            'filter' => $filter,
            'personen' => User::whereIn('id', McpProtokoll::query()->select('user_id')->distinct())->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
