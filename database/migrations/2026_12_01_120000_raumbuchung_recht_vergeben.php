<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * „create roomBooking“ wurde im August 2026 angelegt (vorher prüfte die Raumbuchung
 * „manage recurring themes“), aber keiner Rolle zugeordnet – seitdem konnten nur noch
 * Admin/Leitung/IT (manage rooms) Räume buchen, alle anderen sahen das Formular und
 * bekamen beim Speichern einen 403-Fehler.
 *
 * Stellt den Stand vor August wieder her: Wer „manage recurring themes“ hat und den
 * Raumplan sehen darf (view roomBooking), bekommt „create roomBooking“ – über die Rolle
 * bzw. direkt bei direkt vergebenen Rechten. Ist „create roomBooking“ bereits einer Rolle
 * oder Person zugeordnet, bleibt die bewusste Einstellung unverändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        $buchen = Permission::findOrCreate('create roomBooking', 'web');

        if ($buchen->roles()->exists() || $buchen->users()->exists()) {
            return;
        }

        $bisher  = Permission::where('name', 'manage recurring themes')->where('guard_name', 'web')->first();
        $ansehen = Permission::where('name', 'view roomBooking')->where('guard_name', 'web')->first();

        if (!$bisher || !$ansehen) {
            return;
        }

        $ansehenRollen = $ansehen->roles()->pluck('id');

        $bisher->roles()->whereIn('id', $ansehenRollen)->get()
            ->each(fn (Role $rolle) => $rolle->givePermissionTo($buchen));

        // Direkt vergebene Rechte (ohne Rolle) ebenso übernehmen
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $bisher->users()->get()
            ->filter(fn ($user) => $user->can('view roomBooking'))
            ->each(fn ($user) => $user->givePermissionTo($buchen));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Bewusst leer: Rechte-Zuordnungen werden beim Zurückrollen nicht entzogen.
    }
};
