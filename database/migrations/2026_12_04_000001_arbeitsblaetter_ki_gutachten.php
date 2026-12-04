<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/** Angepasste Arbeitsblätter: Schalter für den KI-Gutachter nach der Erkennung (Standard an). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Setting::where('setting', 'ab_ki_gutachten')->exists()) {
            Setting::insert([
                'module' => 'Angepasste Arbeitsblätter',
                'setting' => 'ab_ki_gutachten',
                'setting_name' => 'KI-Gutachter prüft jede Erkennung',
                'type' => 'boolean',
                'value' => '1',
                'description' => 'Ein zweites, stärkeres Modell prüft jede Erkennung gegen das Original, berichtigt Fehler und meldet Befunde (zusätzliche KI-Kosten).',
            ]);
        }
    }

    public function down(): void
    {
        Setting::where('setting', 'ab_ki_gutachten')->delete();
    }
};
