// Portals with the phone app look: pull a bottom panel down by its top edge to close it.
// The panels keep their close buttons; this is a second way. A pull past the limit
// taps the dark area behind the panel, which every panel already closes on.
const GRAB_AREA = 56; // px from the top of the panel
const CLOSE_AFTER = 90;

const panelOf = target => {
    const layer = target.closest('.m-sheet-backdrop, main .fixed.inset-0.flex');
    const panel = layer && [...layer.children].find(child => child.contains(target));
    return panel ? { layer, panel } : null;
};

export function registerSheetDrag() {
    if (!document.body.classList.contains('m-app')) return;
    let drag = null;

    document.addEventListener('touchstart', event => {
        const found = window.innerWidth < 768 && event.touches.length === 1 && panelOf(event.target);
        if (!found || event.target.closest('button, a, input, select, textarea')) return;
        const y = event.touches[0].clientY;
        if (y - found.panel.getBoundingClientRect().top <= GRAB_AREA && found.panel.scrollTop <= 0) {
            drag = { ...found, from: y, moved: 0 };
        }
    }, { passive: true });

    document.addEventListener('touchmove', event => {
        if (!drag) return;
        drag.moved = Math.max(0, event.touches[0].clientY - drag.from);
        event.preventDefault(); // the page behind must not scroll along
        drag.panel.style.transition = 'none';
        drag.panel.style.transform = `translateY(${drag.moved}px)`;
    }, { passive: false });

    const release = event => {
        if (!drag) return;
        const { layer, panel, moved } = drag;
        drag = null;
        panel.style.transition = 'transform 0.2s ease-out';
        panel.style.transform = '';
        if (event.type === 'touchend' && moved > CLOSE_AFTER) {
            layer.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            // Some admin pop-ups only close with their ✕
            setTimeout(() => {
                if (layer.offsetHeight) panel.querySelector('.justify-between > button:last-child:not([class*="py-"])')?.click();
            }, 50);
        }
    };
    document.addEventListener('touchend', release);
    document.addEventListener('touchcancel', release);
}
