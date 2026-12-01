<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Umfragen in Themen – Neubau (anonym oder namentlich).
 *
 * Anonymität: Antworten anonymer Umfragen tragen keine Person, keinen Zeitstempel
 * und eine zufällige UUID (v4) als Schlüssel. Die Teilnahme steht getrennt in
 * `umfrage_teilnahmen` (zusammengesetzter Schlüssel, ohne Uhrzeit bei anonymen
 * Umfragen) – so lässt sich eine Antwort weder über die Reihenfolge noch über
 * die Zeit einer Person zuordnen.
 *
 * Die alten Tabellen (surveys, survey_questions, survey_answers,
 * survey_user_answers) bleiben als Sicherung bestehen; ihre Daten werden als
 * namentliche Umfragen übernommen (Namen sieht nur die erstellende Person).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['manage surveys'];

    public function up(): void
    {
        Schema::create('umfragen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('theme_id')->constrained('themes')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->string('titel');
            $table->text('beschreibung')->nullable();
            $table->boolean('anonym')->default(false);
            $table->string('namen_sichtbar', 20)->default('alle');
            $table->string('ergebnisse_sichtbar', 20)->default('nach_antwort');
            $table->dateTime('start_at');
            $table->dateTime('ende_at')->nullable();
            $table->dateTime('beendet_at')->nullable();
            $table->foreignId('beendet_von')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('start_gemeldet_at')->nullable();
            $table->dateTime('vorab_erinnert_at')->nullable();
            $table->dateTime('erinnert_at')->nullable();
            $table->unsignedBigInteger('alt_survey_id')->nullable()->index();
            $table->timestamps();

            $table->index(['start_at', 'ende_at']);
        });

        Schema::create('umfrage_fragen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('umfrage_id')->constrained('umfragen')->cascadeOnDelete();
            $table->string('typ', 20);
            $table->text('text');
            $table->string('hinweis', 500)->nullable();
            $table->boolean('pflicht')->default(false);
            $table->boolean('sonstiges')->default(false);
            $table->string('skala_min', 60)->nullable();
            $table->string('skala_max', 60)->nullable();
            $table->unsignedInteger('sortierung')->default(0);
            $table->timestamps();
        });

        Schema::create('umfrage_optionen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('frage_id')->constrained('umfrage_fragen')->cascadeOnDelete();
            $table->string('text', 500);
            $table->unsignedInteger('sortierung')->default(0);
        });

        // Wer teilgenommen hat – ohne eigene laufende ID; Uhrzeit nur bei namentlichen Umfragen.
        Schema::create('umfrage_teilnahmen', function (Blueprint $table) {
            $table->foreignId('umfrage_id')->constrained('umfragen')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('beantwortet_at')->nullable();
            $table->primary(['umfrage_id', 'user_id']);
        });

        // Antworten – zufällige UUID, kein Zeitstempel; user_id nur bei namentlichen Umfragen.
        Schema::create('umfrage_antworten', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('umfrage_id')->constrained('umfragen')->cascadeOnDelete();
            $table->foreignId('frage_id')->constrained('umfrage_fragen')->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained('umfrage_optionen')->cascadeOnDelete();
            $table->text('wert')->nullable();
            $table->boolean('sonstiges')->default(false);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['umfrage_id', 'frage_id']);
        });

        $this->altdatenUebernehmen();

        foreach (self::PERMISSIONS as $name) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert([
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (Schema::hasTable('dashboard_cards') && DB::table('dashboard_cards')->where('view', 'dashboard.cards.umfragen')->doesntExist()) {
            DB::table('dashboard_cards')->insert([
                'title' => 'Offene Umfragen',
                'view' => 'dashboard.cards.umfragen',
                'permission' => null,
                'default_row' => 3,
                'default_col' => 2,
                'default_width' => 'sm',
                'icon' => 'fas fa-poll',
                'skeleton' => 'list',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Cache::forget('dashboard_cards');
        }
    }

    /**
     * Alte Umfragen übernehmen: namentlich, Namen sieht nur die erstellende Person,
     * Ergebnisse für alle nach dem Ende (wie bisher).
     */
    private function altdatenUebernehmen(): void
    {
        if (! Schema::hasTable('surveys')) {
            return;
        }

        $typen = ['radio' => 'einfach', 'checkbox' => 'mehrfach', 'text' => 'text'];

        foreach (DB::table('surveys')->orderBy('id')->get() as $alt) {
            if (! DB::table('themes')->where('id', $alt->theme_id)->exists()) {
                continue;
            }

            $start = $alt->start_date ? \Carbon\Carbon::parse($alt->start_date)->startOfDay() : \Carbon\Carbon::parse($alt->created_at ?? now());
            $ende = $alt->end_date ? \Carbon\Carbon::parse($alt->end_date)->endOfDay() : null;

            $umfrageId = DB::table('umfragen')->insertGetId([
                'theme_id' => $alt->theme_id,
                'titel' => Str::limit((string) $alt->name, 250, ''),
                'beschreibung' => $alt->description,
                'anonym' => false,
                'namen_sichtbar' => 'ersteller',
                'ergebnisse_sichtbar' => 'nach_ende',
                'start_at' => $start,
                'ende_at' => $ende,
                'created_by' => $alt->created_by && DB::table('users')->where('id', $alt->created_by)->exists() ? $alt->created_by : null,
                // Alte Umfragen nicht erneut ankündigen oder erinnern
                'start_gemeldet_at' => now(),
                'vorab_erinnert_at' => now(),
                'alt_survey_id' => $alt->id,
                'created_at' => $alt->created_at ?? now(),
                'updated_at' => $alt->updated_at ?? now(),
            ]);

            $optionMap = [];
            $fragenMap = [];
            $sort = 0;
            foreach (DB::table('survey_questions')->where('survey_id', $alt->id)->orderBy('id')->get() as $frage) {
                $neueFrage = DB::table('umfrage_fragen')->insertGetId([
                    'umfrage_id' => $umfrageId,
                    'typ' => $typen[$frage->type] ?? 'text',
                    'text' => (string) $frage->question,
                    'sortierung' => $sort++,
                    'created_at' => $frage->created_at ?? now(),
                    'updated_at' => $frage->updated_at ?? now(),
                ]);
                $fragenMap[$frage->id] = [$neueFrage, $typen[$frage->type] ?? 'text'];

                $oSort = 0;
                foreach (DB::table('survey_answers')->where('question_id', $frage->id)->orderBy('id')->get() as $option) {
                    $optionMap[$option->id] = DB::table('umfrage_optionen')->insertGetId([
                        'frage_id' => $neueFrage,
                        'text' => Str::limit((string) $option->answer, 490, ''),
                        'sortierung' => $oSort++,
                    ]);
                }
            }

            if (! Schema::hasTable('survey_user_answers')) {
                continue;
            }

            $teilnahmen = [];
            foreach (DB::table('survey_user_answers')->where('survey_id', $alt->id)->get() as $antwort) {
                if (! isset($fragenMap[$antwort->question_id])) {
                    continue;
                }
                [$frageId, $typ] = $fragenMap[$antwort->question_id];
                $userId = $antwort->user_id && DB::table('users')->where('id', $antwort->user_id)->exists() ? $antwort->user_id : null;

                if ($typ === 'text') {
                    $optionId = null;
                    $wert = $antwort->answer;
                } else {
                    $optionId = $optionMap[(int) $antwort->answer] ?? null;
                    $wert = null;
                    if ($optionId === null) {
                        continue;
                    }
                }

                DB::table('umfrage_antworten')->insert([
                    'id' => (string) Str::uuid(),
                    'umfrage_id' => $umfrageId,
                    'frage_id' => $frageId,
                    'option_id' => $optionId,
                    'wert' => $wert,
                    'user_id' => $userId,
                ]);

                if ($userId !== null) {
                    $teilnahmen[$userId] = $antwort->created_at ?? $teilnahmen[$userId] ?? null;
                }
            }

            foreach ($teilnahmen as $userId => $zeit) {
                DB::table('umfrage_teilnahmen')->insert([
                    // ab 2026_12_01_200002 mit UUID-Schlüssel
                    ...(Schema::hasColumn('umfrage_teilnahmen', 'id') ? ['id' => (string) Str::uuid()] : []),
                    'umfrage_id' => $umfrageId,
                    'user_id' => $userId,
                    'beantwortet_at' => $zeit,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('umfrage_antworten');
        Schema::dropIfExists('umfrage_teilnahmen');
        Schema::dropIfExists('umfrage_optionen');
        Schema::dropIfExists('umfrage_fragen');
        Schema::dropIfExists('umfragen');

        if (Schema::hasTable('dashboard_cards')) {
            DB::table('dashboard_cards')->where('view', 'dashboard.cards.umfragen')->delete();
            Cache::forget('dashboard_cards');
        }

        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
