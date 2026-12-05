<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\McpAntwort;
use App\Models\User;
use App\Services\Rooms\RaumSucheService;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Freie buchbare Räume für Datum + Zeitraum (RaumSucheService, wie /rooms/rooms). Bucht nichts.
 */
class FreieRaeume extends McpTool
{
    protected string $name = 'freie_raeume';

    protected string $title = 'Freie Räume';

    protected string $description = 'Sucht freie buchbare Räume an einem Datum in einem Zeitraum (berücksichtigt Einzel- und wiederkehrende Buchungen, A/B-Woche, Vertretungsplan). Belegte Räume nur mit Belegungszeiten. Bucht nichts.';

    protected ?string $recht = 'view roomBooking';

    public function schema(JsonSchema $schema): array
    {
        return [
            'datum' => $schema->string()->format('date')->required()->description('Datum JJJJ-MM-TT'),
            'von' => $schema->string()->pattern('^\d{2}:\d{2}$')->required()->description('Beginn HH:MM'),
            'bis' => $schema->string()->pattern('^\d{2}:\d{2}$')->required()->description('Ende HH:MM (nach Beginn)'),
        ];
    }

    protected function regeln(): array
    {
        return [
            'datum' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'von' => ['required', 'string', 'date_format:H:i'],
            'bis' => ['required', 'string', 'date_format:H:i', 'after:von'],
        ];
    }

    protected function ausfuehren(User $user, array $daten, McpAntwort $antwort): array
    {
        $ergebnis = app(RaumSucheService::class)->suche(Carbon::createFromFormat('Y-m-d', $daten['datum']), $daten['von'], $daten['bis']);

        $antwort->ids('raum', $ergebnis['frei']->pluck('room.id'))->anzahl($ergebnis['frei']->count());

        return [
            'datum' => $daten['datum'],
            'von' => $daten['von'],
            'bis' => $daten['bis'],
            'wochen_typ' => $ergebnis['wochen_typ'],
            'frei' => $ergebnis['frei']->map(fn (array $f) => [
                'raum_id' => $f['room']->id,
                'raum' => $f['room']->name,
                'raumnummer' => $f['room']->room_number,
                'frei_ab' => $f['frei_ab'],
                'frei_bis' => $f['frei_bis'],
            ])->values()->all(),
            'belegt' => $ergebnis['belegt']->map(fn (array $b) => [
                'raum_id' => $b['room']->id,
                'raum' => $b['room']->name,
                'raumnummer' => $b['room']->room_number,
                'belegt' => $b['buchungen']->map(fn ($buchung) => [
                    'von' => substr((string) $buchung->start, 0, 5),
                    'bis' => substr((string) $buchung->end, 0, 5),
                ])->values()->all(),
            ])->values()->all(),
            'link' => \App\Mcp\Support\McpText::link(route('rooms.index', ['datum' => $daten['datum'], 'von' => $daten['von'], 'bis' => $daten['bis']])),
        ];
    }
}
