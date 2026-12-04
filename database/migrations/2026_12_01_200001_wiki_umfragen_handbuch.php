<?php

use App\Models\WikiSeite;
use App\Services\Wiki\WikiService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Handbuch „Umfragen“ (anonym/namentlich) als Systemseite; „Themen & Aufgaben“ verlinkt darauf. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wiki_seiten')) {
            return;
        }

        $wiki = app(WikiService::class);
        $eltern = WikiSeite::where('slug', 'mitarbeiterboard')->value('slug');

        $wiki->systemseite('umfragen', 'Umfragen in Themen', file_get_contents(database_path('wiki/handbuecher/umfragen.html')), $eltern, 'Handbuch: Umfragen anonym und namentlich');

        if (WikiSeite::where('slug', 'themen-und-aufgaben')->exists()) {
            $wiki->systemseite('themen-und-aufgaben', 'Themen & Aufgaben in Gruppen', file_get_contents(database_path('wiki/handbuecher/themen-und-aufgaben.html')), $eltern, 'Handbuch: Verweis auf Umfragen');
        }
    }

    public function down(): void
    {
        // Inhalte bleiben erhalten – frühere Fassungen stehen im Verlauf.
    }
};
