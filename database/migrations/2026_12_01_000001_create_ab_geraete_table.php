<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angepasste Arbeitsblätter auf dem iPad des Kindes: Die Schulbegleitung (ohne Board-Zugang)
 * fotografiert ein Blatt und druckt die Fassung nach dem Sehprofil des Kindes.
 *
 * - `ab_geraete`: ein gekoppeltes Gerät gehört genau einem Kind. Kopplung per QR-Code
 *   (`kopplung_hash`, kurzlebig), danach dauerhaftes Geräte-Token (`token_hash`, Cookie).
 *   Es wird nur der SHA-256 gespeichert. `gekoppelt_von` = verantwortliche Lehrkraft
 *   (Erstellerin der Blätter). Lösen = `geloest_at`.
 * - `ab_blaetter.erstellt_von_geraet_id`: Blatt wurde über ein iPad erzeugt (ungeprüft).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ab_geraete', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('schueler_id')->index();
            $table->unsignedBigInteger('gekoppelt_von')->nullable()->index();
            $table->string('name', 100)->default('iPad');
            $table->string('kopplung_hash', 64)->nullable()->unique();
            $table->timestamp('kopplung_bis')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('gekoppelt_at')->nullable();
            $table->timestamp('zuletzt_genutzt_at')->nullable();
            $table->timestamp('geloest_at')->nullable();
            $table->timestamps();
        });

        Schema::table('ab_blaetter', function (Blueprint $table) {
            $table->unsignedBigInteger('erstellt_von_geraet_id')->nullable()->index()->after('erstellt_von');
        });
    }

    public function down(): void
    {
        Schema::table('ab_blaetter', function (Blueprint $table) {
            $table->dropIndex(['erstellt_von_geraet_id']);
            $table->dropColumn('erstellt_von_geraet_id');
        });
        Schema::dropIfExists('ab_geraete');
    }
};
