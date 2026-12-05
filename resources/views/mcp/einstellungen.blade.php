{{--
    Reiter „MCP“ in den Einstellungen (settings/MCP). Daten: McpEinstellungenComposer.
    Eigenes Formular statt des generischen Settings-Formulars (Hauptschalter, Tools, Limits, Hinweis).
--}}
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $fehler)
                <li>{{ $fehler }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-3">
    <div class="card-header"><h6 class="mb-0"><i class="fas fa-clipboard-check"></i> Prüfung</h6></div>
    <ul class="list-group list-group-flush">
        @foreach($mcpPunkte as $punkt)
            <li class="list-group-item py-2 small">
                @if($punkt['stufe'] === 'ok')
                    <i class="fas fa-check-circle text-success"></i>
                @elseif($punkt['stufe'] === 'warnung')
                    <i class="fas fa-exclamation-triangle text-danger"></i>
                @else
                    <i class="fas fa-info-circle text-secondary"></i>
                @endif
                {{ $punkt['text'] }}
            </li>
        @endforeach
    </ul>
    <div class="card-footer small text-muted">
        Endpoint <code>{{ $mcpEndpunkt }}</code> · Tokens erstellen Personen mit dem Recht „use mcp“ unter Mein Profil → KI-Assistent (MCP).
        @can('view mcp log')
            · <a href="{{ route('mcp.protokoll') }}">Zugriffsprotokoll aller Personen</a>
        @endcan
    </div>
</div>

<form method="post" action="{{ route('mcp.einstellungen.update') }}">
    @csrf

    <div class="card mb-3">
        <div class="card-body">
            <div class="custom-control custom-switch">
                <input type="hidden" name="aktiv" value="0">
                <input class="custom-control-input" type="checkbox" role="switch" id="mcp_aktiv" name="aktiv" value="1" @checked(old('aktiv', $mcpAktiv))>
                <label class="custom-control-label font-weight-bold" for="mcp_aktiv">MCP-Server eingeschaltet</label>
            </div>
            <small class="form-text text-muted">Ausgeschaltet lehnt <code>/mcp</code> jede Anfrage ab – sofort, für alle Tokens.</small>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h6 class="mb-0"><i class="fas fa-tools"></i> Tools</h6></div>
        <ul class="list-group list-group-flush">
            @foreach($mcpTools as $tool)
                <li class="list-group-item py-2">
                    <div class="custom-control custom-checkbox">
                        <input class="custom-control-input" type="checkbox" id="mcp_tool_{{ $tool['name'] }}" name="tools[]" value="{{ $tool['name'] }}"
                               @checked(in_array($tool['name'], old('tools', array_diff($mcpTools->pluck('name')->all(), $mcpDeaktiviert)), true))>
                        <label class="custom-control-label" for="mcp_tool_{{ $tool['name'] }}">
                            <code>{{ $tool['name'] }}</code> – {{ $tool['titel'] }}
                            <div class="small text-muted">{{ $tool['beschreibung'] }}</div>
                        </label>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="card-footer small text-muted">Jedes Tool liefert zusätzlich nur, wofür die Person das Modulrecht hat.</div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h6 class="mb-0"><i class="fas fa-tachometer-alt"></i> Limits und Hinweis</h6></div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label for="mcp_limit_minute">Aufrufe je Minute und Token</label>
                    <input type="number" min="1" max="600" class="form-control" id="mcp_limit_minute" name="limit_minute" value="{{ old('limit_minute', $mcpLimitMinute) }}" required>
                </div>
                <div class="form-group col-md-3">
                    <label for="mcp_limit_tag">Aufrufe je Tag und Person</label>
                    <input type="number" min="1" max="100000" class="form-control" id="mcp_limit_tag" name="limit_tag" value="{{ old('limit_tag', $mcpLimitTag) }}" required>
                </div>
            </div>
            <div class="form-group mb-0">
                <label for="mcp_hinweis">Datenschutz-Hinweis (muss beim Erstellen eines Tokens bestätigt werden)</label>
                <textarea class="form-control" id="mcp_hinweis" name="hinweis" rows="4" maxlength="2000" required>{{ old('hinweis', $mcpHinweis) }}</textarea>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Speichern</button>
</form>
