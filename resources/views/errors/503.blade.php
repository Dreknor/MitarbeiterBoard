{{--
    503 – Wartung / vorübergehend nicht erreichbar.
    Eigenständige Seite ohne Layout, Vite oder Datenbank: sie wird auch im
    Wartungsmodus (`php artisan down`, Online-Updater) und während
    `npm run build` ausgeliefert. Darum alles inline, Farben wie die Sidebar.
--}}
@php
    $retryAfter = null;
    if (isset($exception) && method_exists($exception, 'getHeaders')) {
        $retryAfter = $exception->getHeaders()['Retry-After'] ?? null;
    }
    $retryAfter = is_numeric($retryAfter) ? max(10, min(300, (int) $retryAfter)) : 30;

    $meldung = isset($exception) ? trim((string) $exception->getMessage()) : '';
    if (in_array($meldung, ['', 'Service Unavailable'], true)) {
        $meldung = null;
    }
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Wartung – {{ config('app.name', 'MitarbeiterBoard') }}</title>
    <link rel="shortcut icon" href="{{ asset('img/'.(config('app.favicon') ?: 'favicon.ico')) }}" type="image/x-icon">
    <link href="https://fonts.googleapis.com/css?family=Montserrat:400,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #1a2035;
            --navy-2: #252d47;
            --bg: #f4f5f8;
            --card: #ffffff;
            --text: #111827;
            --text-dim: #6b7280;
            --border: #e5e7eb;
            --blue: #2563eb;
            --blue-hover: #1d4ed8;
            --amber: #f59e0b;
            --amber-bg: #fffbeb;
            --amber-text: #92400e;
        }
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; }
        body {
            margin: 0;
            font-family: "Montserrat", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 15px;
            line-height: 1.55;
            color: var(--text);
            background: var(--bg);
            -webkit-font-smoothing: antialiased;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .karte {
            width: 100%;
            max-width: 560px;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: 0 10px 30px -12px rgba(26, 32, 53, .25);
            overflow: hidden;
        }
        .kopf {
            background: linear-gradient(135deg, var(--navy) 0%, var(--navy-2) 100%);
            padding: 24px 24px 36px;
            text-align: center;
            position: relative;
        }
        .kopf img {
            max-width: 180px;
            max-height: 96px;
            object-fit: contain;
            width: 100%;
            height: auto;
            display: inline-block;
        }
        .kopf-name {
            margin-top: 10px;
            color: rgba(255, 255, 255, .7);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .symbol {
            position: absolute;
            left: 50%;
            bottom: -28px;
            transform: translateX(-50%);
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: var(--amber-bg);
            border: 4px solid var(--card);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--amber);
        }
        .symbol svg { width: 26px; height: 26px; animation: drehen 6s linear infinite; }
        @keyframes drehen { to { transform: rotate(360deg); } }
        .inhalt { padding: 48px 28px 28px; text-align: center; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--amber-bg);
            color: var(--amber-text);
            font-size: 12px;
            font-weight: 600;
        }
        .badge .punkt {
            width: 8px; height: 8px; border-radius: 50%;
            background: var(--amber);
            animation: pulsieren 2s ease-in-out infinite;
        }
        @keyframes pulsieren { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
        h1 {
            margin: 14px 0 8px;
            font-size: 22px;
            line-height: 1.3;
            font-weight: 700;
        }
        p { margin: 0; color: var(--text-dim); }
        .meldung {
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #f9fafb;
            border: 1px solid var(--border);
            color: var(--text);
            font-size: 14px;
            text-align: left;
        }
        .aktionen {
            margin-top: 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 42px;
            padding: 10px 18px;
            border-radius: 12px;
            font: inherit;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s, border-color .15s;
        }
        .btn:focus-visible { outline: 2px solid var(--blue); outline-offset: 2px; }
        .btn-primaer { background: var(--blue); color: #fff; border: 0; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
        .btn-primaer:hover { background: var(--blue-hover); }
        .btn-sekundaer { background: #fff; color: #374151; border: 1px solid var(--border); }
        .btn-sekundaer:hover { background: #f9fafb; }
        .btn svg { width: 16px; height: 16px; }
        .status {
            margin-top: 18px;
            font-size: 13px;
            color: var(--text-dim);
            min-height: 1.4em;
        }
        .fortschritt {
            margin: 10px auto 0;
            max-width: 220px;
            height: 4px;
            border-radius: 999px;
            background: #eef0f4;
            overflow: hidden;
        }
        .fortschritt span {
            display: block;
            height: 100%;
            width: 100%;
            background: var(--blue);
            transform-origin: left;
            transform: scaleX(0);
        }
        .fuss {
            border-top: 1px solid #f3f4f6;
            padding: 14px 24px;
            font-size: 12px;
            color: var(--text-dim);
            text-align: center;
        }
        @media (prefers-reduced-motion: reduce) {
            .symbol svg, .badge .punkt { animation: none; }
        }
        @media (max-width: 480px) {
            .inhalt { padding: 44px 18px 22px; }
            h1 { font-size: 19px; }
            .btn { flex: 1 1 100%; }
        }
    </style>
</head>
<body>
<main class="karte" role="alert" aria-labelledby="titel" aria-describedby="text">
    <div class="kopf">
        <img src="{{ asset('img/'.(config('app.logo') ?: 'logo.png')) }}" alt="{{ config('app.name', 'MitarbeiterBoard') }}">
        <div class="kopf-name">{{ config('app.name', 'MitarbeiterBoard') }}</div>
        <div class="symbol" aria-hidden="true">
            {{-- Zahnrad --}}
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.14.32.22.66.22 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
            </svg>
        </div>
    </div>

    <div class="inhalt">
        <span class="badge"><span class="punkt" aria-hidden="true"></span>Wartungsarbeiten</span>
        <h1 id="titel">Wir sind gleich wieder da</h1>
        <p id="text">
            Das Board wird gerade aktualisiert oder ist kurzzeitig nicht erreichbar.
            Deine Daten sind sicher – bitte versuche es in wenigen Minuten erneut.
        </p>

        @if($meldung)
            <div class="meldung">{{ $meldung }}</div>
        @endif

        <div class="aktionen">
            <button type="button" class="btn btn-primaer" onclick="window.location.reload()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                Jetzt neu laden
            </button>
            <a class="btn btn-sekundaer" href="{{ url('/') }}">Zur Startseite</a>
        </div>

        <div class="status" id="status" aria-live="polite"></div>
        <div class="fortschritt" aria-hidden="true"><span id="balken"></span></div>
    </div>

    <div class="fuss">
        Dauert es länger als erwartet? Bitte wende dich an die IT bzw. die Administration.
    </div>
</main>

<script>
(function () {
    var intervall = {{ $retryAfter }};
    var rest = intervall;
    var status = document.getElementById('status');
    var balken = document.getElementById('balken');

    // Prüft im Hintergrund, ob die Seite wieder erreichbar ist, und lädt erst dann neu.
    function pruefen() {
        status.textContent = 'Prüfe, ob das Board wieder erreichbar ist …';
        fetch(@json(url('/')), { method: 'HEAD', cache: 'no-store', credentials: 'same-origin' })
            .then(function (antwort) {
                if (antwort.status !== 503) {
                    window.location.reload();
                } else {
                    rest = intervall;
                    ticken();
                }
            })
            .catch(function () { rest = intervall; ticken(); });
    }

    function ticken() {
        status.innerHTML = 'Automatische Prüfung in <strong>' + rest + '&nbsp;s</strong>';
        balken.style.transform = 'scaleX(' + (1 - rest / intervall) + ')';
        if (rest <= 0) { pruefen(); return; }
        rest--;
        setTimeout(ticken, 1000);
    }

    ticken();
})();
</script>
</body>
</html>
