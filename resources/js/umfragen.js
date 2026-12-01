/*
 * Umfragen – Vite-Entrypoint
 *
 * - Alpine-Komponente "umfrageEditor": Umfrage anlegen/bearbeiten (Eckdaten, Modus, Sichtbarkeit,
 *   Fragen mit SortableJS sortieren). Speichert als JSON (POST/PUT), 422 → Fehlerliste,
 *   409 → Hinweis auf zwischenzeitliche Änderung.
 * - Nach der ersten Antwort (`gesperrt`) lassen sich nur Texte und das Ende ändern –
 *   die Struktur ist dann in der Oberfläche gesperrt (der Server prüft das ebenso).
 * Alpine wird von sidebar.js global bereitgestellt.
 */
import Sortable from 'sortablejs';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const kopie = (wert) => JSON.parse(JSON.stringify(wert ?? null));
let zaehler = 0;
const schluessel = () => 'k' + Date.now().toString(36) + (++zaehler);

function neueFrage(typ) {
    return {
        _k: schluessel(),
        id: null,
        typ,
        text: '',
        hinweis: '',
        pflicht: false,
        sonstiges: false,
        skala_min: typ === 'skala' ? 'trifft nicht zu' : '',
        skala_max: typ === 'skala' ? 'trifft voll zu' : '',
        optionen: (typ === 'einfach' || typ === 'mehrfach')
            ? [{ _k: schluessel(), id: null, text: '' }, { _k: schluessel(), id: null, text: '' }]
            : [],
        offen: true,
    };
}

function registerComponents(Alpine) {
    Alpine.data('umfrageEditor', (config) => ({
        url: config.url,
        methode: config.methode,
        gesperrt: !!config.gesperrt,
        typen: config.typen,
        d: (() => {
            const d = kopie(config.daten);
            d.fragen = (d.fragen || []).map((f) => ({
                ...f,
                _k: schluessel(),
                offen: false,
                optionen: (f.optionen || []).map((o) => ({ ...o, _k: schluessel() })),
            }));
            return d;
        })(),
        speichert: false,
        fehler: [],
        konflikt: false,
        geaendert: false,

        init() {
            if (!this.gesperrt && this.d.fragen.length === 0) {
                this.frageHinzufuegen('einfach');
            }
            this.$nextTick(() => this.sortierbar());
            this.$watch('d', () => { this.geaendert = true; }, { deep: true });
            window.addEventListener('beforeunload', (e) => {
                if (this.geaendert && !this.speichert) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        },

        sortierbar() {
            if (this.gesperrt || !this.$refs.fragenListe) return;
            let herkunft = null;
            Sortable.create(this.$refs.fragenListe, {
                handle: '.umf-griff',
                draggable: '[data-frage-k]',
                animation: 150,
                ghostClass: 'sortable-ghost',
                onChoose: (evt) => { herkunft = evt.item.nextSibling; },
                onEnd: (evt) => {
                    const reihenfolge = [...evt.from.querySelectorAll(':scope > [data-frage-k]')].map((el) => el.dataset.frageK);
                    // DOM zurücksetzen – Alpine rendert die neue Reihenfolge selbst
                    evt.from.insertBefore(evt.item, herkunft);
                    if (evt.oldIndex === evt.newIndex) return;
                    const nachK = Object.fromEntries(this.d.fragen.map((f) => [f._k, f]));
                    this.d.fragen = reihenfolge.map((k) => nachK[k]).filter(Boolean);
                },
            });
        },

        typLabel(typ) {
            return this.typen[typ] || typ;
        },

        typIcon(typ) {
            return {
                einfach: 'far fa-dot-circle',
                mehrfach: 'far fa-check-square',
                text: 'fas fa-align-left',
                skala: 'fas fa-sliders-h',
                janein: 'fas fa-thumbs-up',
            }[typ] || 'fas fa-question';
        },

        frageHinzufuegen(typ) {
            this.d.fragen.forEach((f) => { f.offen = false; });
            this.d.fragen.push(neueFrage(typ));
            this.$nextTick(() => {
                const felder = this.$root.querySelectorAll('[data-fragetext]');
                felder[felder.length - 1]?.focus();
            });
        },

        frageEntfernen(index) {
            this.d.fragen.splice(index, 1);
        },

        frageKopieren(index) {
            const f = kopie(this.d.fragen[index]);
            f._k = schluessel();
            f.id = null;
            f.optionen = (f.optionen || []).map((o) => ({ ...o, id: null, _k: schluessel() }));
            this.d.fragen.forEach((x) => { x.offen = false; });
            f.offen = true;
            this.d.fragen.splice(index + 1, 0, f);
        },

        verschieben(index, richtung) {
            const ziel = index + richtung;
            if (ziel < 0 || ziel >= this.d.fragen.length) return;
            const liste = [...this.d.fragen];
            [liste[index], liste[ziel]] = [liste[ziel], liste[index]];
            this.d.fragen = liste;
        },

        optionHinzufuegen(frage, nachIndex = null) {
            const neu = { _k: schluessel(), id: null, text: '' };
            if (nachIndex === null) {
                frage.optionen.push(neu);
            } else {
                frage.optionen.splice(nachIndex + 1, 0, neu);
            }
            this.$nextTick(() => document.getElementById('opt-' + neu._k)?.focus());
        },

        optionEntfernen(frage, index) {
            frage.optionen.splice(index, 1);
        },

        typAendern(frage, typ) {
            frage.typ = typ;
            if ((typ === 'einfach' || typ === 'mehrfach') && frage.optionen.length < 2) {
                while (frage.optionen.length < 2) frage.optionen.push({ _k: schluessel(), id: null, text: '' });
            }
            if (typ === 'skala' && !frage.skala_min && !frage.skala_max) {
                frage.skala_min = 'trifft nicht zu';
                frage.skala_max = 'trifft voll zu';
            }
        },

        hatOptionen(frage) {
            return frage.typ === 'einfach' || frage.typ === 'mehrfach';
        },

        payload() {
            return {
                version: this.d.version,
                titel: this.d.titel,
                beschreibung: this.d.beschreibung,
                anonym: !!this.d.anonym,
                namen_sichtbar: this.d.anonym ? null : this.d.namen_sichtbar,
                ergebnisse_sichtbar: this.d.ergebnisse_sichtbar,
                start_at: this.d.start_sofort ? null : this.d.start_at,
                ende_at: this.d.mit_ende ? this.d.ende_at : null,
                fragen: this.d.fragen.map((f) => ({
                    id: f.id,
                    typ: f.typ,
                    text: f.text,
                    hinweis: f.hinweis,
                    pflicht: !!f.pflicht,
                    sonstiges: !!f.sonstiges,
                    skala_min: f.skala_min,
                    skala_max: f.skala_max,
                    optionen: this.hatOptionen(f) ? f.optionen.map((o) => ({ id: o.id, text: o.text })) : [],
                })),
            };
        },

        pruefen() {
            const fehler = [];
            if (!this.d.titel.trim()) fehler.push('Bitte einen Titel angeben.');
            if (this.d.fragen.length === 0) fehler.push('Bitte mindestens eine Frage anlegen.');
            this.d.fragen.forEach((f, i) => {
                if (!f.text.trim()) fehler.push(`Frage ${i + 1}: Bitte den Fragetext ausfüllen.`);
                if (this.hatOptionen(f)) {
                    const texte = f.optionen.map((o) => o.text.trim()).filter((t) => t);
                    if (texte.length < 2) fehler.push(`Frage ${i + 1}: Bitte mindestens zwei Antwortmöglichkeiten angeben.`);
                    if (this.gesperrt && texte.length !== f.optionen.length) fehler.push(`Frage ${i + 1}: Antwortmöglichkeiten dürfen nicht leer sein.`);
                }
            });
            if (this.d.mit_ende && !this.d.ende_at) fehler.push('Bitte ein Ende angeben oder „ohne festes Ende“ wählen.');
            return fehler;
        },

        async speichern() {
            this.fehler = this.pruefen();
            if (this.fehler.length) {
                this.$nextTick(() => this.$refs.fehler?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                return;
            }

            this.speichert = true;
            try {
                const antwort = await fetch(this.url, {
                    method: this.methode,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(this.payload()),
                });
                const daten = await antwort.json().catch(() => ({}));

                if (antwort.ok && daten.redirect) {
                    this.geaendert = false;
                    window.location.href = daten.redirect;
                    return;
                }
                if (antwort.status === 409) {
                    this.konflikt = true;
                    this.fehler = [daten.message || 'Die Umfrage wurde inzwischen geändert.'];
                } else if (antwort.status === 422 && daten.errors) {
                    this.fehler = [...new Set(Object.values(daten.errors).flat())];
                } else {
                    this.fehler = [daten.message || 'Speichern fehlgeschlagen. Bitte erneut versuchen.'];
                }
            } catch (e) {
                this.fehler = ['Keine Verbindung zum Server. Bitte erneut versuchen.'];
            }
            this.speichert = false;
            this.$nextTick(() => this.$refs.fehler?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
    }));
}

if (window.Alpine) {
    registerComponents(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => registerComponents(window.Alpine));
}
