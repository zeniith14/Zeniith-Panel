import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';

import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import interactionPlugin from '@fullcalendar/interaction';

Alpine.plugin(focus);

// Esposti globalmente per essere usati dalla vista work-orders/index.blade.php
// senza bisogno di un secondo entry-point Vite dedicato.
window.FullCalendar = { Calendar, dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin };

// Stato globale leggero per sidebar mobile e stack di modali.
// Persistito su localStorage solo per la preferenza "collapsed" desktop.
Alpine.store('ui', {
    sidebarOpen: false, // off-canvas mobile
    sidebarCollapsed: localStorage.getItem('zn_sidebar_collapsed') === '1',

    toggleSidebar() {
        this.sidebarOpen = !this.sidebarOpen;
    },

    toggleCollapsed() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        localStorage.setItem('zn_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
    },
});

// ---------------------------------------------------------------------
// Tour interattivo: ogni pagina dichiara i propri passi impostando
// window.__znTourSteps = [...] PRIMA che Alpine si avvii (vedi
// resources/views/components/tour-steps.blade.php - uno script inline
// nel <head>, non dentro app.js/il modulo Vite, apposta per essere certi
// che sia già pronto quando il bottone "Tutorial" in topbar chiama
// $store.tour.start()).
//
// Tecnica dello "spotlight": niente overlay sopra il contenuto reale,
// solo un box-shadow enorme sull'elemento evidenziato (vedi app.css,
// classe .zn-tour-spotlight) - l'utente può continuare a interagire con
// la pagina anche mentre il tour è aperto.
// ---------------------------------------------------------------------
Alpine.store('tour', {
    active: false,
    steps: [],
    index: 0,
    rect: null,
    notAvailable: false,
    _targetEl: null,
    _reflow: null,

    start() {
        this.steps = Array.isArray(window.__znTourSteps) ? window.__znTourSteps : [];

        if (!this.steps.length) {
            // Nessun tour scritto ancora per questa pagina: lo diciamo
            // onestamente invece di far finta che il bottone non serva
            // a niente o di non rispondere al click.
            this.notAvailable = true;
            this.active = true;
            return;
        }

        this.notAvailable = false;
        this.index = 0;
        this.active = true;
        this._highlightCurrent();
    },

    stop() {
        this._clearHighlight();
        this.active = false;
        this.notAvailable = false;
    },

    next() {
        if (this.index >= this.steps.length - 1) {
            this.stop();
            return;
        }
        this.index += 1;
        this._highlightCurrent(1);
    },

    prev() {
        if (this.index <= 0) {
            return;
        }
        this.index -= 1;
        this._highlightCurrent(-1);
    },

    get current() {
        return this.steps[this.index] ?? null;
    },

    get isFirst() {
        return this.index === 0;
    },

    get isLast() {
        return this.index === this.steps.length - 1;
    },

    /** Stile inline della card-tooltip, calcolato dalla posizione reale
     * dell'elemento in evidenza (position: fixed, quindi relativo al
     * viewport - niente calcoli di scroll). */
    get tooltipStyle() {
        if (!this.rect) {
            // Nessun target (es. "tour non disponibile"): card centrata.
            return 'top: 50%; left: 50%; transform: translate(-50%, -50%);';
        }

        const margin = 14;
        const cardWidth = 320;
        const estimatedHeight = 180;
        const viewportW = window.innerWidth;
        const viewportH = window.innerHeight;

        let left = this.rect.left;
        left = Math.max(margin, Math.min(left, viewportW - cardWidth - margin));

        const spaceBelow = viewportH - this.rect.bottom;
        const placeBelow = spaceBelow >= estimatedHeight || spaceBelow >= (this.rect.top);

        const top = placeBelow
            ? Math.min(this.rect.bottom + margin, viewportH - estimatedHeight - margin)
            : Math.max(margin, this.rect.top - estimatedHeight - margin);

        return `top: ${top}px; left: ${left}px; width: ${cardWidth}px;`;
    },

    /** direction: 1 = stiamo andando avanti (o è il primo passo), -1 =
     * l'utente ha cliccato "Indietro". Serve solo per sapere in che verso
     * saltare quando il passo corrente punta a un elemento non
     * disponibile in questo momento - così "Indietro" non salta in avanti
     * per errore. */
    _highlightCurrent(direction = 1) {
        this._clearHighlight();

        const step = this.current;
        if (!step) {
            return;
        }

        const el = document.querySelector(step.selector);

        // Un elemento può esistere nel DOM ma essere dentro una tab non
        // attiva (x-show, non x-if - es. le tab della scheda cliente):
        // va trattato come "non disponibile", altrimenti finiamo per
        // "evidenziare" qualcosa che l'utente non vede affatto, con lo
        // spotlight nel vuoto e il tooltip piazzato a caso.
        if (!el || !this._isElementVisible(el)) {
            // Salta al passo successivo nella STESSA direzione di
            // navigazione: senza distinguerla, "Indietro" su un passo
            // saltato finiva per andare avanti invece che indietro.
            if (direction < 0) {
                if (this.index <= 0) {
                    return;
                }
                this.index -= 1;
            } else {
                if (this.index >= this.steps.length - 1) {
                    this.stop();
                    return;
                }
                this.index += 1;
            }
            this._highlightCurrent(direction);
            return;
        }

        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        this._targetEl = el;

        requestAnimationFrame(() => {
            // Click ravvicinati su Avanti/Indietro possono accodare più
            // callback prima che la prima scatti: se nel frattempo il
            // target è già cambiato, questa callback è superata e non
            // deve più applicare lo spotlight (altrimenti restano più
            // elementi evidenziati insieme, senza modo di ripulirli).
            if (this._targetEl !== el) {
                return;
            }
            el.classList.add('zn-tour-spotlight');
            this._updateRect();
        });

        this._reflow = () => this._updateRect();
        window.addEventListener('resize', this._reflow);
        window.addEventListener('scroll', this._reflow, true);
    },

    /** offsetParent === null da solo non basta: è null anche per gli
     * elementi position:fixed (es. una eventuale barra flottante) pur
     * essendo perfettamente visibili - qui lo usiamo solo come indizio,
     * insieme al display/visibility calcolati. */
    _isElementVisible(el) {
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') {
            return false;
        }
        return el.offsetParent !== null || style.position === 'fixed';
    },

    _updateRect() {
        if (!this._targetEl) {
            return;
        }
        const r = this._targetEl.getBoundingClientRect();
        this.rect = { top: r.top, left: r.left, bottom: r.bottom, right: r.right, width: r.width, height: r.height };
    },

    _clearHighlight() {
        if (this._targetEl) {
            this._targetEl.classList.remove('zn-tour-spotlight');
            this._targetEl = null;
        }
        if (this._reflow) {
            window.removeEventListener('resize', this._reflow);
            window.removeEventListener('scroll', this._reflow, true);
            this._reflow = null;
        }
        this.rect = null;
    },
});

window.Alpine = Alpine;
Alpine.start();
