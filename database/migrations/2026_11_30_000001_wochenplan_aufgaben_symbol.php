<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wochenplan: optionales Symbol je Aufgabe (z. B. ✏️ schreiben, 📖 lesen, ✂️ schneiden) –
 * hilft Kindern, die noch nicht (sicher) lesen. Auch in der Aufgaben-Bibliothek.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wp_aufgaben', function (Blueprint $table) {
            $table->string('symbol', 40)->nullable()->after('aufgabe');
        });

        Schema::table('wp_bausteine', function (Blueprint $table) {
            $table->string('symbol', 40)->nullable()->after('aufgabe');
        });
    }

    public function down(): void
    {
        Schema::table('wp_bausteine', function (Blueprint $table) {
            $table->dropColumn('symbol');
        });

        Schema::table('wp_aufgaben', function (Blueprint $table) {
            $table->dropColumn('symbol');
        });
    }
};
