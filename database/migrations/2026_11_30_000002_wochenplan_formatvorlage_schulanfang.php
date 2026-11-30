<?php

use App\Models\Wochenplan\WpFormatvorlage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Formatvorlage „Schulanfang“ (Klasse 1/2) mit Schulausgangsschrift.
 * Die Schriftdatei selbst ist lizenzpflichtig und wird nicht mitgeliefert (config/wochenplan.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        $ersteller = DB::table('users')->orderBy('id')->value('id');
        if ($ersteller === null) {
            return; // frische Installation ohne Benutzer: Vorlage kann später angelegt werden
        }

        WpFormatvorlage::schulanfangAnlegen((int) $ersteller);
    }

    public function down(): void
    {
        WpFormatvorlage::where('name', WpFormatvorlage::SCHULANFANG)->doesntHave('plaene')->forceDelete();
    }
};
