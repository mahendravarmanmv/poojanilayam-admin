import * as bootstrap from 'bootstrap';
import poojaRows from './pooja-rows';

// Some pages open and close Bootstrap parts from their own script.
window.bootstrap = bootstrap;

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const make = (tag, className, textContent = '') => Object.assign(document.createElement(tag), { className, textContent });

/* Tables become cards on phones: every cell gets the name of its column. */
$$('.table-responsive > .table:not(.table-keep)').forEach((table) => {
    const heads = $$('thead th', table).map((th) => th.textContent.trim());
    if (!heads.length) return;
    table.classList.add('pg-stack');
    $$('tbody > tr', table).forEach((row) => [...row.children].forEach((cell, i) => {
        if (!cell.hasAttribute('colspan') && heads[i]) cell.dataset.label = heads[i];
    }));
});

/* Day and night view */
$$('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => {
    const theme = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.bsTheme = theme;
    localStorage.setItem('pgAdminTheme', theme);
}));

/* Tooltips */
window.pgTooltips = (root = document) => $$('[data-bs-toggle="tooltip"]', root).forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
window.pgTooltips();

/* Copy buttons: <button data-copy="text"> */
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        const icon = $('.bi', button);
        if (!icon || icon.dataset.was) return;
        icon.dataset.was = icon.className;
        icon.className = 'bi bi-check2 text-success';
        setTimeout(() => {
            icon.className = icon.dataset.was;
            delete icon.dataset.was;
        }, 1500);
    } catch {
        // The browser did not allow copying.
    }
});

/* Password fields: show or hide what was typed */
$$('[data-show-password]').forEach((button) => button.addEventListener('click', () => {
    const field = $(button.dataset.showPassword);
    const show = field.type === 'password';
    field.type = show ? 'text' : 'password';
    button.setAttribute('aria-pressed', show);
    $('.bi', button).className = `bi bi-eye${show ? '-slash' : ''}`;
}));

/* Ask before anything that removes or changes data: <form data-confirm="Question?"> */
const confirmModal = $('#pgConfirm');
document.addEventListener('submit', (event) => {
    const form = event.target;
    const button = event.submitter;

    if (form.dataset.confirm && form.dataset.confirmed !== '1' && confirmModal) {
        event.preventDefault();
        $('[data-confirm-text]', confirmModal).textContent = form.dataset.confirm;
        const yes = $('[data-confirm-yes]', confirmModal);
        yes.textContent = form.dataset.confirmYes || 'Yes, continue';
        yes.className = `btn btn-${form.dataset.confirmTone || 'danger'}`;
        yes.onclick = () => {
            form.dataset.confirmed = '1';
            bootstrap.Modal.getInstance(confirmModal)?.hide();
            form.requestSubmit(button?.form === form ? button : undefined);
        };
        bootstrap.Modal.getOrCreateInstance(confirmModal).show();
        return;
    }

    // One click saves once. Disabled a moment later so the button's own value is still sent.
    if (form.method.toLowerCase() === 'post' && button) {
        setTimeout(() => {
            if (event.defaultPrevented) return;
            button.disabled = true;
            setTimeout(() => {
                button.disabled = false;
                delete form.dataset.confirmed;
            }, 8000);
        });
    }
});

/* Filters that apply as soon as they are changed */
$$('[data-auto-submit]').forEach((field) => field.addEventListener('change', () => field.form.requestSubmit()));

/* Chart readout: every bar carries its values as JSON in data-tip */
let tip;
const showTip = (target, x, y) => {
    const data = JSON.parse(target.dataset.tip);
    tip ??= document.body.appendChild(make('div', 'pg-tip bg-body rounded-3 shadow p-3 small'));
    tip.replaceChildren(make('div', 'fw-semibold mb-1', data.title));
    data.rows.forEach(([part, label, value]) => {
        const row = make('div', 'd-flex justify-content-between gap-4');
        const name = make('span', 'd-flex align-items-center gap-2 text-body-secondary');
        if (part) name.append(make('span', `pg-key pg-fill-${part}`));
        name.append(label);
        row.append(name, make('span', 'fw-semibold', value));
        tip.append(row);
    });
    tip.hidden = false;
    const box = tip.getBoundingClientRect();
    tip.style.left = `${Math.max(8, Math.min(x + 14, innerWidth - box.width - 8))}px`;
    tip.style.top = `${Math.max(8, y - box.height - 14)}px`;
};
const hideTip = () => { if (tip) tip.hidden = true; };
document.addEventListener('pointermove', (event) => {
    const target = event.target.closest?.('[data-tip]');
    if (target) showTip(target, event.clientX, event.clientY); else hideTip();
});
document.addEventListener('focusin', (event) => {
    const target = event.target.closest?.('[data-tip]');
    if (!target) return hideTip();
    const box = target.getBoundingClientRect();
    showTip(target, box.left + box.width / 2, box.top + 40);
});
document.addEventListener('scroll', hideTip, { passive: true });

/* Search everything: Ctrl K, or the search button */
const search = $('#pgSearch');
if (search) {
    const input = $('input', search);
    const list = $('[data-search-list]', search);
    const pages = $$('#adminSidebar a.nav-link').map((a) => ({
        group: 'Pages', title: a.dataset.title, text: a.dataset.section || '', url: a.href, icon: a.dataset.icon,
    }));
    let timer;
    let latest = 0;

    const render = (items, note) => {
        list.replaceChildren();
        let group = '';
        items.forEach((item) => {
            if (item.group !== group) {
                group = item.group;
                list.append(make('div', 'small fw-semibold text-body-secondary px-3 pt-3 pb-1', group));
            }
            const link = make('a', 'dropdown-item d-flex align-items-center gap-3 rounded-3 px-3 py-2');
            link.href = item.url;
            const body = make('span', 'overflow-hidden');
            body.append(make('span', 'd-block fw-semibold text-truncate', item.title));
            if (item.text) body.append(make('span', 'd-block small opacity-75 text-truncate', item.text));
            link.append(make('i', `bi bi-${item.icon} fs-5`), body);
            list.append(link);
        });
        if (note) list.append(make('p', 'text-body-secondary small px-3 py-3 mb-0', note));
    };

    const run = async () => {
        const term = input.value.trim();
        const found = pages.filter((page) => `${page.title} ${page.text}`.toLowerCase().includes(term.toLowerCase())).slice(0, term ? 6 : 40);
        const mine = ++latest;
        if (term.length < 2) return render(found);
        render(found, 'Searching...');
        try {
            const response = await fetch(`${search.dataset.url}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok || response.redirected) throw new Error('unavailable');
            const { results } = await response.json();
            if (mine === latest) render([...results, ...found], results.length || found.length ? '' : 'Nothing found. Try a booking number, name, phone or email.');
        } catch {
            if (mine === latest) render(found, 'Search is not available right now. Please reload the page.');
        }
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(run, 220);
    });
    search.addEventListener('shown.bs.modal', () => {
        input.select();
        input.focus();
        run();
    });
    search.addEventListener('keydown', (event) => {
        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
        const links = $$('a', list);
        const at = links.indexOf(document.activeElement);
        if (event.key === 'Enter') {
            if (at === -1 && links[0]) {
                event.preventDefault();
                links[0].click();
            }
            return;
        }
        event.preventDefault();
        const next = event.key === 'ArrowDown' ? at + 1 : at - 1;
        (next < 0 ? input : links[Math.min(next, links.length - 1)])?.focus();
    });
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            bootstrap.Modal.getOrCreateInstance(search).toggle();
        }
    });
}

/* Keep the open page's menu link in view */
$('#adminSidebar .nav-link.active')?.scrollIntoView({ block: 'nearest' });

/* Poojas and price packages on the priest pages */
$$('[data-pr-list]').forEach((root) => poojaRows(root));
