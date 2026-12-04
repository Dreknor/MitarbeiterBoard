<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Schulausgangsschrift – Probe</title>
    <style>
        @page { margin: 18mm 18mm; }
        @include('wochenplan.pdf._schriften')
        body { font-family: Helvetica, sans-serif; font-size: 10pt; color: #333; }
        .probe { font-family: 'WpSchulschrift', Helvetica, sans-serif; color: #000; line-height: 1.6; }
        .gross { font-size: 28pt; }
        .mittel { font-size: 18pt; }
        .klein { font-size: 13pt; }
        h1 { font-size: 13pt; margin: 0 0 6mm 0; }
        .label { margin-top: 6mm; color: #666; }
    </style>
</head>
<body>
    <h1>Schriftprobe: {{ $name ?: 'Schulausgangsschrift' }}</h1>
    <div class="label">28 pt</div>
    <div class="probe gross">Aa Bb Cc Dd Ee Ff Gg Hh Ii Jj Kk Ll Mm</div>
    <div class="probe gross">Nn Oo Pp Qq Rr Ss Tt Uu Vv Ww Xx Yy Zz</div>
    <div class="probe gross">Ää Öö Üü ß 0 1 2 3 4 5 6 7 8 9</div>
    <div class="label">18 pt</div>
    <div class="probe mittel">Schreibe die Buchstaben M und m. Lies die Wörter mit M.</div>
    <div class="probe mittel">Rechne Seite 12: 7 + 5 = 12, 15 – 8 = 7</div>
    <div class="label">13 pt</div>
    <div class="probe klein">Franz jagt im komplett verwahrlosten Taxi quer durch Bayern. Höre die Geschichte vom Igel und male ihn an.</div>
    <p class="label">Hinweis: Das PDF-Programm setzt die Buchstaben einzeln (ohne OpenType-Verbindungsregeln). Bitte prüfen, ob die Verbindungen für die Kinder gut lesbar sind.</p>
</body>
</html>
