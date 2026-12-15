/**
 * Styled notices and confirmations instead of the browser's plain
 * "olympianscholars.com says" boxes.
 *
 *   notify.success('Live class scheduled', 'It is now on the timetable.')
 *   notify.error(title, message) · notify.warning(…) · notify.info(…)
 *   notify({ type, title, message, duration })
 *
 * window.alert() is routed here too, with the type guessed from the wording,
 * so every existing alert(...) shows a notice without being rewritten.
 * A notice shown just before the page reloads or moves on is shown again on
 * the next page, so it is not lost.
 *
 * Confirmations: a <form data-confirm="Delete this course?"> asks in a styled
 * dialog before it submits (used by <x-row-action> and <x-row-menu-item>).
 * Optional data-confirm-label="Delete" names the confirm button.
 */

const CARRY_KEY = 'os.pendingNotice';
const CARRY_WINDOW_MS = 2500;

const TONES = {
    success: {
        title: 'Success',
        duration: 4500,
        ring: 'bg-emerald-50 text-emerald-600 ring-emerald-100',
        bar: 'bg-emerald-500',
        icon: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    },
    error: {
        title: 'Unable to complete',
        duration: 8000,
        ring: 'bg-rose-50 text-rose-600 ring-rose-100',
        bar: 'bg-rose-500',
        icon: 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    },
    warning: {
        title: 'Please review',
        duration: 6500,
        ring: 'bg-amber-50 text-amber-600 ring-amber-100',
        bar: 'bg-amber-500',
        icon: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
    },
    info: {
        title: 'Notice',
        duration: 5500,
        ring: 'bg-blue-50 text-blue-600 ring-blue-100',
        bar: 'bg-blue-500',
        icon: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    },
};

/** Guess the kind of message from its wording (for plain alert() calls). */
export function toneOf(message) {
    const m = String(message);
    if (/\b(error|failed|fail|unable|could not|couldn't|cannot|can't|network|not loaded|went wrong)\b/i.test(m)) return 'error';
    if (/\b(success|successfully|saved|copied|submitted|scheduled|updated|deleted|removed|created|sent|congratulations)\b/i.test(m)) return 'success';
    if (/^\s*please\b|\bmust\b|do not match|\bno .*\b(selected|configured|to copy)\b|before continuing|at least/i.test(m)) return 'warning';
    return 'info';
}

/** "Saved successfully!" → "Saved successfully." (calmer, more formal). */
function formal(message) {
    return String(message).trim().replace(/!+$/, '.');
}

function svg(path, cls) {
    const ns = 'http://www.w3.org/2000/svg';
    const el = document.createElementNS(ns, 'svg');
    el.setAttribute('viewBox', '0 0 24 24');
    el.setAttribute('fill', 'none');
    el.setAttribute('stroke', 'currentColor');
    el.setAttribute('aria-hidden', 'true');
    el.setAttribute('class', cls);
    const p = document.createElementNS(ns, 'path');
    p.setAttribute('stroke-linecap', 'round');
    p.setAttribute('stroke-linejoin', 'round');
    p.setAttribute('stroke-width', '1.8');
    p.setAttribute('d', path);
    el.appendChild(p);
    return el;
}

function el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text !== undefined) node.textContent = text; // never innerHTML: messages can hold user input
    return node;
}

// ── Notices ──────────────────────────────────────────────────────────────
let stack = null;
const live = new Set(); // notices on screen: { opts, shownAt }

function getStack() {
    if (stack?.isConnected) return stack;
    stack = el('div', 'os-notice-stack');
    stack.setAttribute('aria-live', 'polite');
    document.body.appendChild(stack);
    return stack;
}

export function notify(opts) {
    if (typeof opts === 'string') opts = { message: opts };
    const type = TONES[opts.type] ? opts.type : toneOf(opts.message ?? opts.title ?? '');
    const tone = TONES[type];
    const title = opts.title || tone.title;
    const message = opts.message ? formal(opts.message) : '';
    const duration = opts.duration ?? tone.duration;

    const card = el('div', 'os-notice');
    card.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const badge = el('span', `os-notice-icon ring-4 ${tone.ring}`);
    badge.appendChild(svg(tone.icon, 'w-5 h-5'));

    const body = el('div', 'min-w-0 flex-1 pt-0.5');
    body.appendChild(el('p', 'text-[13.5px] font-semibold text-gray-900 leading-5', title));
    if (message) body.appendChild(el('p', 'mt-0.5 text-[13px] text-gray-600 leading-5 whitespace-pre-line break-words', message));

    const close = el('button', 'os-notice-close');
    close.type = 'button';
    close.setAttribute('aria-label', 'Dismiss');
    close.appendChild(svg('M6 18L18 6M6 6l12 12', 'w-4 h-4'));

    const bar = el('span', `os-notice-bar ${tone.bar}`);
    bar.style.animationDuration = `${duration}ms`;

    card.append(badge, body, close, bar);
    getStack().appendChild(card);
    requestAnimationFrame(() => card.classList.add('is-in'));

    const entry = { opts: { type, title, message, duration }, shownAt: Date.now() };
    live.add(entry);

    let timer = null;
    let remaining = duration;
    let started = Date.now();
    const dismiss = () => {
        clearTimeout(timer);
        live.delete(entry);
        card.classList.remove('is-in');
        card.classList.add('is-out');
        setTimeout(() => card.remove(), 220);
    };
    const run = () => {
        started = Date.now();
        timer = setTimeout(dismiss, remaining);
    };
    card.addEventListener('mouseenter', () => {
        clearTimeout(timer);
        remaining -= Date.now() - started;
        card.classList.add('is-paused');
    });
    card.addEventListener('mouseleave', () => {
        card.classList.remove('is-paused');
        run();
    });
    close.addEventListener('click', dismiss);
    run();

    return dismiss;
}

for (const type of Object.keys(TONES)) {
    notify[type] = (title, message, extra = {}) =>
        message === undefined
            ? notify({ ...extra, type, message: title }) // notify.success('Saved.') → default title
            : notify({ ...extra, type, title, message });
}

// Keep a notice that was shown just before the page went away, show it next.
window.addEventListener('pagehide', () => {
    const recent = [...live].filter((e) => Date.now() - e.shownAt < CARRY_WINDOW_MS).pop();
    try {
        if (recent) sessionStorage.setItem(CARRY_KEY, JSON.stringify(recent.opts));
    } catch (e) {}
});
try {
    const carried = sessionStorage.getItem(CARRY_KEY);
    if (carried) {
        sessionStorage.removeItem(CARRY_KEY);
        const show = () => notify(JSON.parse(carried));
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', show) : show();
    }
} catch (e) {}

// ── Confirmations ────────────────────────────────────────────────────────
const DANGER = /^\s*(delete|remove|deactivate|reject|cancel|archive|clear|unlink)\b/i;

/** Styled yes/no dialog. Resolves true when confirmed. */
export function confirmDialog({ message, title, confirmLabel, danger } = {}) {
    const isDanger = danger ?? DANGER.test(String(message));
    const verb = String(message).match(/^\s*(delete|remove|deactivate|reject|approve|activate|reactivate|archive|clear|unlink)\b/i)?.[1];
    const label = confirmLabel || (verb ? verb[0].toUpperCase() + verb.slice(1).toLowerCase() : 'Confirm');

    return new Promise((resolve) => {
        const lastFocus = document.activeElement;
        const backdrop = el('div', 'os-dialog-backdrop');
        const box = el('div', 'os-dialog');
        box.setAttribute('role', 'alertdialog');
        box.setAttribute('aria-modal', 'true');

        const head = el('div', 'flex items-start gap-3.5');
        const badge = el('span', `os-notice-icon ring-4 ${isDanger ? TONES.error.ring : TONES.info.ring}`);
        badge.appendChild(svg(isDanger ? TONES.warning.icon : 'M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'w-5 h-5'));
        const text = el('div', 'min-w-0 pt-0.5');
        const h = el('h2', 'text-[15px] font-semibold text-gray-900', title || (isDanger ? 'Please confirm' : 'Confirm action'));
        h.id = `os-dialog-title-${Date.now()}`;
        box.setAttribute('aria-labelledby', h.id);
        text.append(h, el('p', 'mt-1 text-[13.5px] text-gray-600 leading-relaxed whitespace-pre-line break-words', String(message)));
        head.append(badge, text);

        const actions = el('div', 'mt-6 flex justify-end gap-2');
        const cancel = el('button', 'os-btn os-btn--ghost', 'Cancel');
        cancel.type = 'button';
        const ok = el('button', `os-btn ${isDanger ? 'os-btn--danger' : 'os-btn--primary'}`, label);
        ok.type = 'button';
        actions.append(cancel, ok);

        box.append(head, actions);
        backdrop.appendChild(box);
        document.body.appendChild(backdrop);
        requestAnimationFrame(() => backdrop.classList.add('is-in'));
        ok.focus();

        const done = (answer) => {
            document.removeEventListener('keydown', onKey, true);
            backdrop.classList.remove('is-in');
            setTimeout(() => backdrop.remove(), 180);
            lastFocus?.focus?.();
            resolve(answer);
        };
        const onKey = (e) => {
            if (e.key === 'Escape') { e.preventDefault(); done(false); }
            if (e.key === 'Tab') { // keep focus inside the dialog
                e.preventDefault();
                (document.activeElement === ok ? cancel : ok).focus();
            }
        };
        document.addEventListener('keydown', onKey, true);
        cancel.addEventListener('click', () => done(false));
        ok.addEventListener('click', () => done(true));
        backdrop.addEventListener('mousedown', (e) => { if (e.target === backdrop) done(false); });
    });
}

document.addEventListener('submit', (e) => {
    const form = e.target;
    const submitter = e.submitter;
    // On the form, or on the submit button that was pressed.
    const source = submitter?.hasAttribute?.('data-confirm') ? submitter : form;
    const message = source?.getAttribute?.('data-confirm');
    if (!message) return;
    if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
    e.preventDefault();
    e.stopImmediatePropagation();
    confirmDialog({
        message,
        confirmLabel: source.getAttribute('data-confirm-label') || undefined,
        danger: submitter?.matches?.('.row-action--danger, .row-menu-item--danger') || undefined,
    }).then((yes) => {
        if (!yes) return;
        form.dataset.confirmed = '1';
        form.requestSubmit ? form.requestSubmit(submitter && submitter.form === form ? submitter : undefined) : form.submit();
    });
}, true);

// ── Replace the plain browser alert ──────────────────────────────────────
window.notify = notify;
window.confirmDialog = confirmDialog;
window.alert = (message) => { notify({ message: String(message ?? '') }); };
