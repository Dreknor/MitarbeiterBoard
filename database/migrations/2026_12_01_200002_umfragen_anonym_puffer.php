<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Anonyme Umfragen: Abgaben bis zum Ende nur verschlüsselt und gemischt in einem
 * Puffer je Umfrage (eine Zeile, wird bei jeder Abgabe komplett neu geschrieben).
 * Erst nach dem Ende werden alle Abgaben gemeinsam in zufälliger Reihenfolge nach
 * `umfrage_antworten` geschrieben – so verrät weder die Einfügereihenfolge (z. B. SQLite-rowid)
 * noch ein Vergleich von Zwischenständen, welche Antwort zu welcher Teilnahme gehört.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('umfrage_puffer', function (Blueprint $table) {
            $table->foreignId('umfrage_id')->primary()->constrained('umfragen')->cascadeOnDelete();
            $table->longText('daten');
        });

        Schema::table('umfragen', function (Blueprint $table) {
            // Zahl der ausgewerteten (aus dem Puffer übernommenen) anonymen Abgaben
            $table->unsignedInteger('ausgewertet')->default(0)->after('version');
            // Änderungsvermerk: Texte nach den ersten Antworten geändert
            $table->dateTime('texte_geaendert_at')->nullable()->after('ausgewertet');
            $table->foreignId('texte_geaendert_von')->nullable()->after('texte_geaendert_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('umfrage_fragen', function (Blueprint $table) {
            // Anonym: Zahl der Abgaben, die diese Frage beantwortet haben (beim Auswerten gezählt)
            $table->unsignedInteger('beantwortet')->nullable()->after('sortierung');
        });

        // Teilnahmen: zufällige UUID statt zusammengesetztem Schlüssel, damit `user_id` beim
        // Löschen eines Kontos geleert werden kann (die Teilnahme zählt weiter).
        Schema::create('umfrage_teilnahmen_neu', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('umfrage_id')->constrained('umfragen')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('beantwortet_at')->nullable();
            $table->unique(['umfrage_id', 'user_id']);
        });
        foreach (DB::table('umfrage_teilnahmen')->get() as $t) {
            DB::table('umfrage_teilnahmen_neu')->insert([
                'id' => (string) Str::uuid(),
                'umfrage_id' => $t->umfrage_id,
                'user_id' => $t->user_id,
                'beantwortet_at' => $t->beantwortet_at,
            ]);
        }
        Schema::drop('umfrage_teilnahmen');
        Schema::rename('umfrage_teilnahmen_neu', 'umfrage_teilnahmen');

        // Bereits vorhandene anonyme Antworten (vor dem Puffer) gelten als ausgewertet
        foreach (DB::table('umfragen')->where('anonym', true)->pluck('id') as $id) {
            DB::table('umfragen')->where('id', $id)->update([
                'ausgewertet' => DB::table('umfrage_teilnahmen')->where('umfrage_id', $id)->count(),
                'ergebnisse_sichtbar' => 'nach_ende',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('umfrage_fragen', fn (Blueprint $table) => $table->dropColumn('beantwortet'));
        Schema::table('umfragen', function (Blueprint $table) {
            $table->dropConstrainedForeignId('texte_geaendert_von');
            $table->dropColumn(['ausgewertet', 'texte_geaendert_at']);
        });
        Schema::dropIfExists('umfrage_puffer');
    }
};
