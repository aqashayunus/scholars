/**
 * Table row actions: floating tooltips and the "⋯" menu.
 *
 * Both float above the page (position: fixed on <body>) so they are never
 * cut off by a table that scrolls sideways (overflow-x-auto clips anything
 * that pokes out of it).
 *
 * Tooltips: any element with data-tooltip="Label" shows the label on hover
 * or keyboard focus. Used by <x-row-action>, works on any element.
 *
 * Menu: Alpine.data('rowMenu') behind <x-row-menu>.
 */

// ── Tooltips ──────────────────────────────────────────────────────────────
const tip = document.createElement('div');
tip.className = 'ui-tooltip';
tip.setAttribute('role', 'tooltip');
let tipTarget = null;

function showTip(el) {
    const text = el.getAttribute('data-tooltip');
    if (!text) return;
    // data-tooltip-when=".selector": only while <html> matches it (e.g. the
    // admin sidebar shows labels as tooltips only when it is collapsed).
    const when = el.getAttribute('data-tooltip-when');
    if (when && !document.documentElement.matches(when)) return hideTip();
    tipTarget = el;
    tip.textContent = text;
    if (!tip.isConnected) document.body.appendChild(tip);

    const r = el.getBoundingClientRect();
    const t = tip.getBoundingClientRect();
    if (el.getAttribute('data-tooltip-side') === 'right') {
        tip.style.top = `${r.top + r.height / 2 - t.height / 2}px`;
        tip.style.left = `${r.right + 10}px`;
        tip.classList.add('is-visible');
        return;
    }
    let top = r.top - t.height - 8;
    if (top < 4) top = r.bottom + 8; // no room above: show below
    const left = Math.max(4, Math.min(r.left + r.width / 2 - t.width / 2, window.innerWidth - t.width - 4));
    tip.style.top = `${top}px`;
    tip.style.left = `${left}px`;
    tip.classList.add('is-visible');
}

function hideTip() {
    tipTarget = null;
    tip.classList.remove('is-visible');
}

document.addEventListener('mouseover', (e) => {
    const el = e.target.closest?.('[data-tooltip]');
    if (el && el !== tipTarget) showTip(el);
    else if (!el && tipTarget) hideTip();
});
document.addEventListener('focusin', (e) => {
    const el = e.target.closest?.('[data-tooltip]');
    if (el) showTip(el);
});
document.addEventListener('focusout', hideTip);
document.addEventListener('click', hideTip);
window.addEventListener('scroll', hideTip, true);

// ── "⋯" menu ──────────────────────────────────────────────────────────────
export function registerRowMenu(Alpine) {
    Alpine.data('rowMenu', () => ({
        open: false,
        top: 0,
        left: 0,

        init() {
            // Any scroll (page or table) or resize would leave the menu floating
            // away from its button, so just close it.
            const close = () => this.open && this.close();
            window.addEventListener('scroll', close, true);
            window.addEventListener('resize', close);
        },

        toggle() {
            this.open ? this.close() : this.show();
        },

        show() {
            const r = this.$refs.trigger.getBoundingClientRect();
            const width = 200;
            this.left = Math.max(8, Math.min(r.right - width, window.innerWidth - width - 8));
            this.top = r.bottom + 6;
            this.open = true;
            this.$nextTick(() => {
                const menu = this.$refs.menu;
                if (!menu) return;
                // Not enough room below: open upwards.
                if (this.top + menu.offsetHeight > window.innerHeight - 8) {
                    this.top = Math.max(8, r.top - menu.offsetHeight - 6);
                }
                menu.querySelector('[role="menuitem"]')?.focus();
            });
        },

        close(focusTrigger = false) {
            this.open = false;
            if (focusTrigger) this.$refs.trigger?.focus();
        },

        // Arrow keys move between the items.
        move(step) {
            const items = [...this.$refs.menu.querySelectorAll('[role="menuitem"]:not([disabled])')];
            const i = items.indexOf(document.activeElement);
            items[(i + step + items.length) % items.length]?.focus();
        },
    }));
}
