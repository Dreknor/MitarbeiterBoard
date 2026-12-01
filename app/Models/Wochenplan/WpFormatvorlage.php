<?php
namespace App\Models\Wochenplan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class WpFormatvorlage extends Model
{
    use HasFactory, SoftDeletes;
    /** Erlaubte PDF-Vorlagen (Blade-Views unter wochenplan.pdf.*). */
    public const TEMPLATES = [
        'wochenplan.pdf.standard'    => 'Standard',
        'wochenplan.pdf.gross'       => 'Große Schrift (Legasthenie)',
        'wochenplan.pdf.individuell' => 'Individuell',
    ];

    protected $table = 'wp_formatvorlagen';
    protected $fillable = [
        'name', 'beschreibung', 'schriftgroesse', 'schriftart',
        'layout_config', 'blade_template', 'is_default', 'created_by',
    ];
    protected $casts = ['layout_config' => 'array', 'is_default' => 'boolean'];
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function plaene() { return $this->hasMany(WpPlan::class, 'formatvorlage_id'); }
    public function getSchriftgroesseCssAttribute(): string {
        return match ($this->schriftgroesse) {
            'gross'      => 'text-lg',
            'sehr_gross' => 'text-xl',
            default      => 'text-sm',
        };
    }
    /** Gibt immer eine erlaubte PDF-Vorlage zurück (Fallback: Standard). */
    public function sicheresTemplate(): string {
        return array_key_exists((string) $this->blade_template, self::TEMPLATES)
            ? $this->blade_template
            : 'wochenplan.pdf.standard';
    }
    public const SCHULANFANG = 'Schulanfang';

    /**
     * Formatvorlage „Schulanfang“ für Klasse 1/2: Schulausgangsschrift (falls die Schule die Datei
     * bereitgestellt hat, sonst serifenlos), 16 pt, weite Zeilen, viel Platz je Aufgabe, nur „fertig“
     * und Unterschrift. Legt sie nur an, wenn es noch keine Vorlage mit diesem Namen gibt.
     */
    public static function schulanfangAnlegen(int $erstelltVon): self
    {
        return self::firstOrCreate(['name' => self::SCHULANFANG], [
            'beschreibung' => 'Für Klasse 1 und 2: Schulausgangsschrift, große Schrift (16 pt), weite Zeilen und viel Platz je Aufgabe. Tipp: Aufgaben mit Symbol (✏️ 📖 ✂️) versehen.',
            'schriftgroesse' => 'gross',
            'schriftart' => 'Schulausgangsschrift',
            'blade_template' => 'wochenplan.pdf.standard',
            'is_default' => false,
            'created_by' => $erstelltVon,
            'layout_config' => [
                'papier' => ['groesse' => 'A4', 'ausrichtung' => 'portrait'],
                'seitenraender' => ['oben' => 10, 'unten' => 12, 'links' => 12, 'rechts' => 12],
                'typografie' => ['schriftgroesse_pt' => 16, 'zeilenabstand' => 1.6],
                'abstände' => ['zwischen_fächern' => 6, 'zwischen_aufgaben' => 6, 'min_fach_zeilenhoehe' => 14],
                'spalten' => [
                    'fach' => '24%',
                    'check' => '9%',
                    'unterschrift' => '13%',
                    'kontrolliert' => '10%',
                    'zeige_dauer' => false,
                    'zeige_check_spalte' => true,
                    'zeige_kontrolliert_spalte' => false,
                    'zeige_unterschrift_spalte' => true,
                ],
                'header' => [
                    'zeige_name_feld' => true,
                    'zeige_klasse' => true,
                    'zeige_zeitraum' => true,
                    'zeige_logo' => false,
                    'freitext' => '',
                    'namenszeile_zeilenhoehe' => 12,
                ],
                'footer' => ['zeige_selbsteinschaetzung' => true, 'freitext' => ''],
                'taegliche_uebungen' => ['layout' => 'wochenweise'],
            ],
        ]);
    }

    public function config(string $key, mixed $default = null): mixed {
        return data_get($this->layout_config, $key, $default);
    }
}
