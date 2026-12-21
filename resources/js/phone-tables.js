// Admin portal on phones: every table row becomes a list row with a title, one
// detail and a status or amount. Tapping it opens the other columns and the actions.
// This only labels the cells; mobile-app.css does the layout, below 768px only.
// <table data-phone-table="off"> keeps a table as it is.
const TITLE = [/^material$/, /\b(name|title)\b/, /^(full|student|instructor|teacher|parent|member|user|recipient|event trigger)\b/];
const DETAIL = [/^(class|course)( |$)/, /^action event/, /^assessment$/, /^invoice #/, /^subject/, /speciali/, /level|form/, /email/, /category|scope|total records|reason/];
const SIDE = [/^status/, /status$/, /amount|balance|total|score|percent|fee|marks/];
const ACTIONS = /actions?$/;

const pick = (labels, patterns, taken) => {
    for (const pattern of patterns) {
        const at = labels.findIndex((label, i) => !taken.includes(i) && !ACTIONS.test(label) && pattern.test(label));
        if (at >= 0) return at;
    }
    return -1;
};

const planOf = table => {
    const heads = [...(table.tHead?.rows[0]?.cells ?? [])];
    const names = heads.map(head => head.textContent.replace(/\s+/g, ' ').trim());
    const labels = names.map(name => name.toLowerCase());
    let title = pick(labels, TITLE, []);
    if (title < 0) title = 0;
    const detail = pick(labels, DETAIL, [title]);
    const side = pick(labels, SIDE, [title, detail]);
    return { names, labels, title, detail, side };
};

let lastId = 0;

const labelRow = (row, plan) => {
    if (row.dataset.phoneRow || row.cells.length !== plan.names.length) return;
    row.dataset.phoneRow = 'closed';
    [...row.cells].forEach((cell, i) => {
        cell.dataset.cell = i === plan.title ? 'title' : i === plan.detail ? 'detail' : i === plan.side ? 'side'
            : ACTIONS.test(plan.labels[i]) ? 'actions' : 'more';
        cell.dataset.label = plan.names[i];
    });
    const title = row.cells[plan.title];
    row.id ||= `phone-row-${++lastId}`;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'm-only m-row-toggle';
    button.setAttribute('aria-label', `Details of ${title.textContent.replace(/\s+/g, ' ').trim().slice(0, 60)}`);
    button.setAttribute('aria-controls', row.id);
    button.setAttribute('aria-expanded', 'false');
    title.append(button);
};

const labelTables = () => {
    document.querySelectorAll('body.m-admin table:not([data-phone-table="off"])').forEach(table => {
        if (!table.tHead || table.closest('.corporate-report-inner, .print-only')) return;
        const rows = [...table.tBodies].flatMap(body => [...body.rows]).filter(row => !row.dataset.phoneRow);
        if (rows.length) {
            const plan = planOf(table);
            if (plan.names.length < 2) return;
            table.classList.add('m-stack');
            rows.forEach(row => labelRow(row, plan));
        }
    });
};

export function registerPhoneTables() {
    if (!document.body.classList.contains('m-admin')) return;
    // Pop-ups printed after the end of the page join the others, so they get the same phone design
    if (window.innerWidth < 768) document.querySelector('main')?.append(...document.querySelectorAll('body > .fixed.inset-0[id$="Modal"]'));
    labelTables();

    // Pop-ups and Alpine lists add their rows later
    let waiting = false;
    new MutationObserver(changes => {
        if (waiting || !changes.some(change => [...change.addedNodes].some(node => node.nodeType === 1 && (node.matches('tr, table') || node.querySelector('tr'))))) return;
        waiting = true;
        requestAnimationFrame(() => { waiting = false; labelTables(); });
    }).observe(document.body, { childList: true, subtree: true });

    document.addEventListener('click', event => {
        const row = window.innerWidth < 768 && event.target.closest('tr[data-phone-row]');
        if (!row) return;
        const toggle = event.target.closest('.m-row-toggle');
        const cell = event.target.closest('td');
        const isHead = ['title', 'detail', 'side'].includes(cell?.dataset.cell);
        if (!toggle && (!isHead || event.target.closest('a, button, input, select, textarea, label'))) return;
        const open = row.dataset.phoneRow === 'closed';
        row.dataset.phoneRow = open ? 'open' : 'closed';
        row.querySelector('.m-row-toggle').setAttribute('aria-expanded', String(open));
    });
}
