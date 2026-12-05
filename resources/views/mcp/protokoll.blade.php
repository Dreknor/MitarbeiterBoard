@extends('layouts.app')

@section('content')
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-robot"></i> MCP-Server – Zugriffsprotokoll</h5>
                <small class="text-muted">Alle Tool-Aufrufe und abgelehnten Anfragen der letzten {{ config('mcp_server.protokoll_tage') }} Tage. Inhalte werden nicht gespeichert.</small>
            </div>
            <div class="card-body">
                <form method="get" class="form-inline mb-3">
                    <select name="user_id" class="form-control form-control-sm mr-2" aria-label="Person">
                        <option value="">Alle Personen</option>
                        @foreach($personen as $person)
                            <option value="{{ $person->id }}" @selected(($filter['user_id'] ?? null) == $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="tool" class="form-control form-control-sm mr-2" placeholder="Tool" value="{{ $filter['tool'] ?? '' }}" maxlength="60" aria-label="Tool">
                    <select name="status" class="form-control form-control-sm mr-2" aria-label="Status">
                        <option value="">Alle Status</option>
                        @foreach(['ok', 'fehler', 'abgelehnt'] as $status)
                            <option value="{{ $status }}" @selected(($filter['status'] ?? null) === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-primary">Filtern</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-striped small">
                        <thead>
                        <tr>
                            <th>Zeit</th>
                            <th>Person</th>
                            <th>Token</th>
                            <th>Tool</th>
                            <th>Status</th>
                            <th>Parameter</th>
                            <th>Gelieferte IDs</th>
                            <th>Datei</th>
                            <th>IP</th>
                            <th>ms</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($eintraege as $eintrag)
                            <tr>
                                <td class="text-nowrap">{{ $eintrag->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i:s') }}</td>
                                <td>{{ $eintrag->user?->name ?? '–' }}</td>
                                <td>{{ $eintrag->token_id }}</td>
                                <td><code>{{ $eintrag->tool ?? '–' }}</code></td>
                                <td>{{ $eintrag->status }}@if($eintrag->meldung)<div class="text-muted">{{ $eintrag->meldung }}</div>@endif</td>
                                <td class="text-break"><code>{{ $eintrag->parameter ? json_encode($eintrag->parameter, JSON_UNESCAPED_UNICODE) : '' }}</code></td>
                                <td class="text-break"><code>{{ $eintrag->ergebnis ? json_encode($eintrag->ergebnis) : '' }}</code></td>
                                <td class="text-break">{{ $eintrag->datei ? json_encode($eintrag->datei, JSON_UNESCAPED_UNICODE) : '' }}</td>
                                <td>{{ $eintrag->ip }}</td>
                                <td>{{ $eintrag->dauer_ms }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-muted">Keine Einträge.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $eintraege->links() }}
            </div>
        </div>
    </div>
@endsection
