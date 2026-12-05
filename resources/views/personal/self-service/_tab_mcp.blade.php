{{-- Tab: KI-Assistent (MCP) – read-only MCP-Tokens und eigenes Zugriffsprotokoll (Daten: McpProfilComposer) --}}
<div class="grid grid-cols-1 gap-4" id="mcp-tokens">

    <div class="personal-card">
        <h3 class="font-semibold text-gray-900 mb-1">KI-Assistent (MCP)</h3>
        <p class="text-sm text-gray-500 mb-3">
            Mit einem MCP-Token kann ein KI-Assistent (z. B. Claude Code oder Claude Desktop) das MitarbeiterBoard
            <strong>nur lesen</strong> – in Ihrem Namen und nur das, was Sie auch hier sehen: Wiki, Nachrichten,
            Themen mit Protokollen und Dateien, Meetings, Aufgaben, Termine, freie Räume, Boards sowie Ihren eigenen
            Urlaub und Ihre Abwesenheiten. Schülerdaten sind nicht enthalten. Jeder Zugriff wird protokolliert.
        </p>
        @unless($mcpAktiv)
            <div class="rounded-lg p-3 mb-3 bg-yellow-50 border border-yellow-200 text-sm text-yellow-800">
                Der MCP-Server ist derzeit von der Administration abgeschaltet. Tokens funktionieren erst, wenn er eingeschaltet ist.
            </div>
        @endunless

        <div class="text-sm text-gray-700 mb-4">
            Adresse: <span class="font-mono text-gray-900">{{ $mcpEndpunkt }}</span>
            · Header <span class="font-mono">Authorization: Bearer &lt;Token&gt;</span>
            <div class="mt-2 text-xs text-gray-500">Claude Code:</div>
            <pre class="text-xs bg-gray-50 border border-gray-200 rounded p-2 overflow-x-auto mt-1">claude mcp add --transport http mitarbeiterboard {{ $mcpEndpunkt }} --header "Authorization: Bearer &lt;Token&gt;"</pre>
        </div>

        @if(session('mcpTokenPlain'))
            <div class="rounded-lg p-3 mb-4 bg-green-50 border border-green-200">
                <div class="text-sm font-medium text-green-800 mb-2">
                    Neues Token „{{ session('mcpTokenName') }}“ – jetzt kopieren, es wird nur einmal angezeigt:
                </div>
                <div class="flex items-center gap-2">
                    <input type="text" readonly class="personal-input font-mono text-xs" id="mcp_token_plain"
                           value="{{ session('mcpTokenPlain') }}" onfocus="this.select()" aria-label="Neues MCP-Token">
                    <button type="button" class="btn-personal-secondary text-sm shrink-0"
                            onclick="const b = this; navigator.clipboard?.writeText(document.getElementById('mcp_token_plain').value).then(() => b.textContent = 'Kopiert')">
                        Kopieren
                    </button>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('self-service.mcp-tokens.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end mb-4">
            @csrf
            <div class="sm:col-span-2">
                <label class="personal-label" for="mcp_token_name">Bezeichnung</label>
                <input id="mcp_token_name" type="text" name="name" maxlength="100" required class="personal-input"
                       placeholder="z.B. Claude Code am Dienstlaptop" value="{{ old('name') }}">
                @error('name', 'mcpToken')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="personal-label" for="mcp_token_laufzeit">Gültig für</label>
                <select id="mcp_token_laufzeit" name="laufzeit" class="personal-input">
                    @foreach($mcpLaufzeiten as $minuten => $bezeichnung)
                        <option value="{{ $minuten }}" @selected((int) old('laufzeit', 1440) === $minuten)>{{ $bezeichnung }}</option>
                    @endforeach
                </select>
                @error('laufzeit', 'mcpToken')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-3">
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="hinweis" value="1" class="mt-1" required @checked(old('hinweis'))>
                    <span>{{ $mcpHinweis }}</span>
                </label>
                @error('hinweis', 'mcpToken')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-3">
                <button type="submit" class="btn-personal-primary text-sm">Token erstellen</button>
                <span class="text-xs text-gray-500 ml-2">höchstens {{ $mcpMaxTokens }} gültige Tokens</span>
            </div>
        </form>

        @forelse($mcpTokens as $mcpToken)
            <div class="flex items-center justify-between gap-3 py-2 {{ !$loop->last ? 'border-b border-gray-100' : '' }}">
                <div class="min-w-0">
                    <div class="font-medium text-gray-900 truncate">{{ $mcpToken->name }}</div>
                    <div class="text-xs text-gray-500">
                        Zuletzt genutzt: {{ $mcpToken->last_used_at ? $mcpToken->last_used_at->format('d.m.Y H:i') : 'nie' }}
                        · erstellt am {{ $mcpToken->created_at?->format('d.m.Y H:i') }}
                        · {{ $mcpToken->expires_at?->isPast() ? 'abgelaufen am' : 'gültig bis' }} {{ $mcpToken->expires_at?->format('d.m.Y H:i') }}
                    </div>
                </div>
                <form method="POST" action="{{ route('self-service.mcp-tokens.destroy', $mcpToken->id) }}" class="shrink-0"
                      onsubmit="return confirm({{ \Illuminate\Support\Js::from('Token „' . $mcpToken->name . '“ wirklich widerrufen? Der KI-Assistent verliert sofort den Zugriff.') }})">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-personal-secondary text-sm">Widerrufen</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-gray-400">Keine MCP-Tokens vorhanden.</p>
        @endforelse
    </div>

    <div class="personal-card">
        <h3 class="font-semibold text-gray-900 mb-1">Meine Zugriffe</h3>
        <p class="text-sm text-gray-500 mb-3">Die letzten 50 Aufrufe über Ihre MCP-Tokens (90 Tage aufbewahrt). Inhalte werden nicht gespeichert.</p>
        @if($mcpProtokoll->isEmpty())
            <p class="text-sm text-gray-400">Noch keine Zugriffe.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                    <tr class="text-left text-gray-500 border-b border-gray-200">
                        <th class="py-1 pr-2">Zeit</th>
                        <th class="py-1 pr-2">Tool</th>
                        <th class="py-1 pr-2">Status</th>
                        <th class="py-1 pr-2">Parameter</th>
                        <th class="py-1 pr-2">Datensätze</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($mcpProtokoll as $eintrag)
                        <tr class="border-b border-gray-100 align-top">
                            <td class="py-1 pr-2 whitespace-nowrap">{{ $eintrag->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i:s') }}</td>
                            <td class="py-1 pr-2 font-mono">{{ $eintrag->tool ?? '–' }}</td>
                            <td class="py-1 pr-2">{{ $eintrag->status }}@if($eintrag->meldung)<div class="text-gray-500">{{ $eintrag->meldung }}</div>@endif</td>
                            <td class="py-1 pr-2 font-mono break-all">{{ $eintrag->parameter ? json_encode($eintrag->parameter, JSON_UNESCAPED_UNICODE) : '' }}</td>
                            <td class="py-1 pr-2">{{ $eintrag->anzahl ?? '' }}@if($eintrag->datei)<div class="text-gray-500">{{ $eintrag->datei['name'] ?? '' }}</div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
