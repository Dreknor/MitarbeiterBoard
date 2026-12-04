<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angepasste Arbeitsblätter: Log des KI-Gutachters für die Weiterentwicklung (Befunde mit Kategorie, Struktur
 * vor/nach der Korrektur, Modelle, Prompt-Versionen). Keine Personendaten – nur Inhalte der Arbeitsblätter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ab_gutachten_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('blatt_id')->nullable()->index();
            $table->string('anbieter', 32);
            $table->string('erkennung_modell', 100)->nullable();
            $table->string('gutachter_modell', 100)->nullable();
            $table->string('erkennung_prompt', 16)->nullable()->index();
            $table->string('gutachter_prompt', 16)->nullable();
            $table->unsignedSmallInteger('seiten')->default(1);
            $table->string('ergebnis', 16)->index(); // korrigiert | ok | verworfen | fehler
            $table->unsignedSmallInteger('befunde_kritisch')->default(0);
            $table->unsignedSmallInteger('befunde_wichtig')->default(0);
            $table->unsignedSmallInteger('befunde_klein')->default(0);
            $table->json('befunde')->nullable();
            $table->unsignedSmallInteger('bausteine_vorher')->default(0);
            $table->unsignedSmallInteger('bausteine_nachher')->nullable();
            $table->longText('struktur_vorher')->nullable();
            $table->longText('struktur_nachher')->nullable();
            $table->decimal('kosten_cent', 10, 4)->default(0);
            $table->unsignedInteger('dauer_ms')->default(0);
            $table->text('fehler')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ab_gutachten_log');
    }
};
