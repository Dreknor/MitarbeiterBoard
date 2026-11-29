<?php

namespace Tests\Feature\AngepassteArbeitsblaetter;

use App\Services\Arbeitsblaetter\AbQuellenService;
use App\Support\AbLeserichtung;
use Tests\TestCase;

/** Automatische Drehung quer/kopfüber fotografierter Blätter (App\Support\AbLeserichtung). */
class LeserichtungTest extends TestCase
{
    private function textseite(): \GdImage
    {
        $schrift = resource_path('fonts/arbeitsblaetter/LiberationSans-Regular.ttf');
        $bild = imagecreatetruecolor(1240, 1754);
        imagefill($bild, 0, 0, imagecolorallocate($bild, 255, 255, 255));
        $schwarz = imagecolorallocate($bild, 0, 0, 0);
        $saetze = ['Lies den Text und beantworte die Fragen.', 'Der Hund spielt gern im Garten hinter dem Haus.',
            'Welche Tiere kennst du aus dem Wald?', 'Schreibe die fehlenden Buchstaben auf die Linie.', 'Am Montag gehen wir in die Bibliothek.'];
        for ($i = 0; $i < 28; $i++) {
            imagettftext($bild, 22, 0, 90, 120 + $i * 56, $schwarz, $schrift, $saetze[$i % 5]);
        }

        return $bild;
    }

    public function test_quer_und_kopfueber_werden_erkannt(): void
    {
        $seite = $this->textseite();
        $this->assertSame(0, AbLeserichtung::drehung($seite), 'aufrecht bleibt');
        // imagerotate dreht gegen den Uhrzeigersinn – zurück geht es mit dem Rest auf 360
        $this->assertSame(270, AbLeserichtung::drehung(imagerotate($seite, 90, 0xFFFFFF)));
        $this->assertSame(180, AbLeserichtung::drehung(imagerotate($seite, 180, 0xFFFFFF)));
        $this->assertSame(90, AbLeserichtung::drehung(imagerotate($seite, 270, 0xFFFFFF)));
    }

    public function test_bild_ohne_text_wird_nie_gedreht(): void
    {
        $bild = imagecreatetruecolor(800, 1100);
        imagefill($bild, 0, 0, imagecolorallocate($bild, 255, 255, 255));
        $schwarz = imagecolorallocate($bild, 0, 0, 0);
        for ($i = 0; $i < 6; $i++) {
            imagefilledrectangle($bild, 100 + $i * 100, 200, 140 + $i * 100, 900, $schwarz); // senkrechte Geräte
        }
        $this->assertSame(0, AbLeserichtung::drehung($bild));
    }

    public function test_upload_eines_quer_fotografierten_blatts_wird_aufgerichtet(): void
    {
        ob_start();
        imagejpeg(imagerotate($this->textseite(), 90, 0xFFFFFF), null, 90);
        $quer = (string) ob_get_clean();

        $ergebnis = imagecreatefromstring(app(AbQuellenService::class)->bildNormalisieren($quer));
        $this->assertGreaterThan(imagesx($ergebnis), imagesy($ergebnis), 'wieder Hochformat');
        $this->assertSame(0, AbLeserichtung::drehung($ergebnis));

        config(['arbeitsblaetter.automatisch_drehen' => false]);
        $unveraendert = imagecreatefromstring(app(AbQuellenService::class)->bildNormalisieren($quer));
        $this->assertGreaterThan(imagesy($unveraendert), imagesx($unveraendert), 'abschaltbar');
    }
}
