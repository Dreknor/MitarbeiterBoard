import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import intersect from '@alpinejs/intersect';

Alpine.plugin(collapse);
Alpine.plugin(intersect);

// Alpine global verfügbar machen, damit andere Skripte (z.B. wochenplan.js)
// über den alpine:init-Hook Komponenten registrieren können.
window.Alpine = Alpine;

// Sidebar-Toggle für Mobile + Desktop (inkl. paed-hide-sidebar für Päd. Tagebuch)
document.addEventListener('DOMContentLoaded', function () {
    const sidebar     = document.getElementById('tw-sidebar');
    const overlay     = document.getElementById('sidebar-overlay');
    const openBtn     = document.getElementById('sidebar-open-btn');
    const closeBtn    = document.getElementById('sidebar-close-btn');
    const reopenBtn   = document.getElementById('sidebar-reopen-btn');

    // Merken, ob die Seite initial mit paed-hide-sidebar geladen wurde
    // (Päd. Tagebuch v1/v2 → Sidebar standardmäßig eingeklappt)
    const isPaedPage = document.body.classList.contains('paed-hide-sidebar');

    const isMobile = () => window.innerWidth < 768;
    // Tablet hochkant (z. B. iPad 810–820 px): offene Leiste nimmt ein Drittel der Breite →
    // standardmäßig eingeklappt, bis jemand sie in dieser Sitzung ausdrücklich öffnet.
    const isTablet = () => window.innerWidth >= 768 && window.innerWidth < 1024;
    const merke = (offen) => {
        try { offen ? sessionStorage.setItem('sidebar-tablet-offen', '1') : sessionStorage.removeItem('sidebar-tablet-offen'); } catch (e) { /* Speicher gesperrt */ }
    };
    const gemerktOffen = () => {
        try { return sessionStorage.getItem('sidebar-tablet-offen') === '1'; } catch (e) { return false; }
    };

    if (!isPaedPage && isTablet() && !gemerktOffen()) {
        document.body.classList.add('sidebar-collapsed');
    }

    function openSidebar() {
        // paed-hide-sidebar entfernen (überschreibt mit !important alles andere)
        document.body.classList.remove('paed-hide-sidebar');

        if (isMobile()) {
            sidebar?.classList.add('sidebar-open');
            overlay?.classList.add('active');
            document.body.style.overflow = 'hidden';
        } else {
            document.body.classList.remove('sidebar-collapsed');
            if (isTablet()) merke(true);
        }

        // Resize feuern, damit Tabellen etc. die neue Breite übernehmen
        if (isPaedPage) {
            setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 320);
        }
    }

    function closeSidebar() {
        if (isMobile()) {
            sidebar?.classList.remove('sidebar-open');
            overlay?.classList.remove('active');
            document.body.style.overflow = '';
        } else if (!isPaedPage) {
            // Normaler Desktop-Modus: sidebar-collapsed nutzen
            document.body.classList.add('sidebar-collapsed');
            merke(false);
        }

        // Päd.-Tagebuch-Seiten: paed-hide-sidebar wieder setzen
        if (isPaedPage) {
            document.body.classList.add('paed-hide-sidebar');
            setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 320);
        }
    }

    if (openBtn)    openBtn.addEventListener('click', openSidebar);
    if (reopenBtn)  reopenBtn.addEventListener('click', openSidebar);
    if (closeBtn)   closeBtn.addEventListener('click', closeSidebar);
    if (overlay)    overlay.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeSidebar();
    });
});

// Alpine erst beim window-load starten, damit alle anderen deferred Vite-Module
// (wochenplan.js, diagnostics.js etc.) ihre Alpine.data()-Komponenten
// auf window.Alpine registriert haben, bevor Alpine den DOM initialisiert.
window.addEventListener('load', () => {
    Alpine.start();
});
