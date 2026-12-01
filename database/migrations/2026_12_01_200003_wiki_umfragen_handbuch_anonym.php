<?php

use App\Models\WikiSeite;
use App\Services\Wiki\WikiService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Handbuch „Umfragen“: anonyme Ergebnisse erst nach dem Ende, Zwischenspeicher. Alte Fassung bleibt im Verlauf. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wiki_seiten')) {
            return;
        }

        app(WikiService::class)->systemseite(
            'umfragen',
            'Umfragen in Themen',
            file_get_contents(database_path('wiki/handbuecher/umfragen.html')),
            WikiSeite::where('slug', 'mitarbeiterboard')->value('slug'),
            'Handbuch: anonyme Ergebnisse erst nach dem Ende'
        );
    }

    public function down(): void
    {
        // Inhalte bleiben erhalten – frühere Fassungen stehen im Verlauf.
    }
};
