<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * MCP-Server (read-only): Zugriffsprotokoll, bestätigter Datenschutz-Hinweis je Token,
 * Rechte „use mcp“ (Token erstellen und den Server nutzen – keiner Rolle zugewiesen)
 * und „view mcp log“ (alle Zugriffe sehen) sowie Einstellungen im Reiter settings/MCP.
 */
return new class extends Migration
{
    public const HINWEIS = 'Ich übertrage keine personenbezogenen Daten von Schüler:innen oder Kolleg:innen an KI-Dienste, '
        .'solange die Schule das nicht ausdrücklich freigegeben hat. Alles, was der KI-Assistent über diesen Zugang liest, '
        .'wird an den Anbieter des KI-Dienstes übertragen.';

    private const SETTINGS = [
        ['mcp_aktiv', 'MCP-Server aktiv', '0', 'Hauptschalter: ohne ihn lehnt /mcp jede Anfrage ab'],
        ['mcp_tools_deaktiviert', 'Abgeschaltete Tools', '[]', 'Namen der abgeschalteten Tools (JSON, über den Reiter MCP pflegen)'],
        ['mcp_limit_minute', 'Aufrufe je Minute und Token', '30', 'Rate-Limit je Token'],
        ['mcp_limit_tag', 'Aufrufe je Tag und Person', '1000', 'Rate-Limit je Person'],
        ['mcp_hinweis_text', 'Datenschutz-Hinweis', self::HINWEIS, 'Muss beim Erstellen eines Tokens bestätigt werden'],
    ];

    public function up(): void
    {
        Schema::create('mcp_protokoll', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('token_id')->nullable();
            $table->string('tool', 60)->nullable();
            $table->string('status', 20); // ok | fehler | abgelehnt
            $table->string('meldung', 255)->nullable();
            $table->json('parameter')->nullable();
            $table->json('ergebnis')->nullable(); // gelieferte IDs je Art, nie Inhalte
            $table->unsignedInteger('anzahl')->nullable();
            $table->json('datei')->nullable(); // media_id, name, groesse, format
            $table->string('ip', 45)->nullable();
            $table->unsignedInteger('dauer_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('mcp_token_hinweise', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personal_access_token_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->text('hinweis_text');
            $table->timestamp('bestaetigt_at');
            $table->timestamps();
        });

        Permission::findOrCreate('use mcp', 'web');
        Permission::findOrCreate('view mcp log', 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::SETTINGS as [$schluessel, $name, $wert, $beschreibung]) {
            if (! DB::table('settings')->where('setting', $schluessel)->exists()) {
                DB::table('settings')->insert([
                    'module' => 'MCP',
                    'setting' => $schluessel,
                    'setting_name' => $name,
                    'type' => 'hidden',
                    'value' => $wert,
                    'description' => $beschreibung,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('personal_access_tokens')->where('abilities', json_encode(['mcp']))->delete();
        Schema::dropIfExists('mcp_token_hinweise');
        Schema::dropIfExists('mcp_protokoll');
        Permission::whereIn('name', ['use mcp', 'view mcp log'])->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('settings')->whereIn('setting', array_column(self::SETTINGS, 0))->delete();
    }
};
