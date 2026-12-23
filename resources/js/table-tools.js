// Search and filters above a table, for every portal.
//
//   <table data-tools-search="Search name or email..." data-tools-filters="Status|Period">
//
// data-tools-search   adds a search box (leave it out when the page has its own)
// data-tools-filters  one dropdown per item. The choices are the values found in the rows:
//     Status                    the column with the heading "Status"
//     Method:Payment Method     shown as "Method", from the column "Payment Method"
//     Subject*:Subjects         a cell with several values, separated by commas
//     Month:Date                the month of the first date (12 Dec 2026) in the cell
//   When a cell holds more than the value, mark the value: <span data-f="Status">, or
//   <div data-f="Teacher" data-v="Aina"> when the text itself is different.
// data-tools-note     small text under the search, e.g. when only the latest rows are loaded
//
// A row that does not match gets data-tools-out. app.css hides it, so this works together with
// the paging of the admin tables and with x-show; "tools:change" tells the paging to count again.
const ACTIONS = /actions?$/i;
const clean = text => (text ?? '').replace(/\s+/g, ' ').trim();
/** How a value reads in the dropdown: bank_transfer → Bank transfer, EXCELLENT → Excellent; names stay as typed. */
const nameOf = (value, label) => {
    if (/^fpx$/i.test(value)) return 'FPX';
    const words = ['Status', 'Proficiency'].includes(label) ? value.toLowerCase() : value;
    return /^[a-z]/.test(words) ? words[0].toUpperCase() + words.slice(1).replaceAll('_', ' ') : words;
};
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** What a search looks through: every cell, also those closed on a phone, but not the action buttons. */
export const rowText = row => {
    const heads = row.closest('table')?.tHead?.rows[0]?.cells ?? [];
    return clean([...row.cells].map((cell, i) => {
        if (!ACTIONS.test(clean(heads[i]?.textContent))) return cell.textContent;
        const copy = cell.cloneNode(true);
        copy.querySelectorAll('a, button, form, select').forEach(el => el.remove());
        return copy.textContent;
    }).join(' ')).toLowerCase();
};

const parseFilters = (spec, table) => {
    const heads = [...(table.tHead?.rows[0]?.cells ?? [])].map(head => clean(head.textContent).toLowerCase());
    return (spec ?? '').split('|').filter(Boolean).map(item => {
        const [name, head = name] = item.split(':').map(clean);
        const label = name.replace('*', '');
        return { label, many: name.endsWith('*'), month: label === 'Month', column: heads.indexOf(head.replace('*', '').toLowerCase()) };
    });
};

const valuesOf = (row, { label, many, month, column }) => {
    const marked = [...row.querySelectorAll(`[data-f="${label}"]`)].map(el => clean(el.dataset.v ?? el.textContent));
    const values = marked.length ? marked : [clean(row.cells[column]?.textContent)];
    if (month) {
        const [, m, y] = values[0].match(/\d{1,2} ([A-Z][a-z]{2})[a-z]* (\d{4})/) ?? [];
        return m ? [`${y}-${String(MONTHS.indexOf(m) + 1).padStart(2, '0')}`] : [];
    }
    return (many ? values.flatMap(value => value.split(',').map(clean)) : values).filter(value => value && !/^[—–-]$/.test(value));
};

const optionName = (value, { month, label }) => month ? `${MONTHS[value.slice(5) - 1]} ${value.slice(0, 4)}` : nameOf(value, label);

const FIELD = 'bg-gray-50 border border-gray-200 rounded-xl py-1.5 text-xs text-gray-700 font-medium outline-none focus:ring-2 focus:ring-blue-500';

function addTools(table) {
    table.dataset.toolsReady = 'true';
    const filters = parseFilters(table.dataset.toolsFilters, table);
    const rows = () => [...table.tBodies].flatMap(body => [...body.rows]).filter(row => !row.querySelector(':scope > td[colspan]'));

    const bar = document.createElement('div');
    bar.className = 'table-tools flex flex-wrap items-center gap-2 px-4 py-3 max-md:grid max-md:grid-cols-2';
    bar.setAttribute('role', 'search');

    let search = null;
    if (table.dataset.toolsSearch) {
        search = document.createElement('input');
        search.type = 'search';
        search.placeholder = table.dataset.toolsSearch;
        search.setAttribute('aria-label', table.dataset.toolsSearch.replace(/\.+$/, ''));
        search.className = `${FIELD} px-3 w-60 max-md:w-full max-md:col-span-2`;
        search.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); }); // never submits a form around it
        search.addEventListener('input', () => apply());
        bar.append(search);
    }
    const selects = filters.map(filter => {
        const select = document.createElement('select');
        select.className = `${FIELD} pl-3 pr-8 max-w-[220px] max-md:max-w-none max-md:w-full cursor-pointer`;
        select.setAttribute('aria-label', `Filter by ${filter.label.toLowerCase()}`);
        select.addEventListener('change', () => apply());
        bar.append(select);
        return select;
    });

    const clear = document.createElement('button');
    clear.type = 'button';
    clear.textContent = 'Clear';
    clear.className = 'px-3 py-1.5 text-xs font-semibold text-blue-600 hover:text-blue-800 cursor-pointer max-md:col-span-2 max-md:min-h-[44px]';
    clear.hidden = true;
    clear.addEventListener('click', () => {
        if (search) search.value = '';
        selects.forEach(select => { select.value = ''; });
        apply();
    });
    bar.append(clear);
    if (table.dataset.toolsNote) {
        const note = document.createElement('p');
        note.className = 'w-full text-[11px] text-gray-500 max-md:col-span-2';
        note.textContent = table.dataset.toolsNote;
        bar.append(note);
    }

    const none = document.createElement('p');
    none.className = 'px-4 py-6 text-center text-xs text-gray-500';
    none.setAttribute('role', 'status');
    none.hidden = true;
    const holder = table.closest('.overflow-x-auto') ?? table;
    // In a card with its own padding the bar lines up with the heading above it
    if (parseFloat(getComputedStyle(holder.parentElement).paddingLeft) >= 12) bar.classList.replace('px-4', 'px-0');
    holder.before(bar);
    holder.after(none);

    // The choices follow the rows; a dropdown with nothing to choose between stays away
    const fill = list => {
        filters.forEach((filter, i) => {
            const select = selects[i];
            const values = [...new Set(list.flatMap(row => valuesOf(row, filter)))]
                .sort((a, b) => filter.month ? b.localeCompare(a) : a.localeCompare(b, undefined, { numeric: true }));
            if (select.value && !values.includes(select.value)) values.push(select.value);
            const key = JSON.stringify(values);
            if (select.dataset.key !== key) {
                const chosen = select.value;
                const all = filter.month ? 'All months' : `${filter.label}: all`;
                select.replaceChildren(new Option(all, ''), ...values.map(value => new Option(optionName(value, filter), value)));
                select.value = chosen;
                select.dataset.key = key;
            }
            select.hidden = values.length < 2;
        });
        bar.hidden = list.length === 0 || (!search && selects.every(select => select.hidden));
    };

    function apply(announce = true) {
        const list = rows();
        const query = clean(search?.value).toLowerCase();
        const active = filters.map((filter, i) => [filter, selects[i].value]).filter(([, value]) => value);
        let shown = 0;
        list.forEach(row => {
            const fits = active.every(([filter, value]) => valuesOf(row, filter).includes(value)) && (!query || rowText(row).includes(query));
            row.toggleAttribute('data-tools-out', !fits);
            if (fits) shown++;
        });
        clear.hidden = !query && !active.length;
        none.hidden = shown > 0 || !list.length;
        none.textContent = none.hidden ? '' : 'Nothing matches your search or filters.';
        if (announce) table.dispatchEvent(new CustomEvent('tools:change', { bubbles: true }));
    }

    fill(rows());
    // Alpine lists add and change their rows later
    let waiting = false;
    new MutationObserver(() => {
        if (waiting) return;
        waiting = true;
        requestAnimationFrame(() => { waiting = false; fill(rows()); apply(false); });
    }).observe(table, { childList: true, subtree: true, characterData: true });
}

export function registerTableTools() {
    window.osRowText = rowText;
    document.querySelectorAll('table[data-tools-search], table[data-tools-filters]').forEach(table => {
        if (!table.dataset.toolsReady) addTools(table);
    });
}
