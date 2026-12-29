/* Pooja rows with price packages (registration, update link; the admin panel has the same file).
   Hidden inputs are disabled, so they are neither sent nor checked. */

export default function poojaRows(root) {
    const list = root.querySelector('[data-pr-rows]');
    const rowTemplate = root.querySelector('[data-pr-row-template]').innerHTML;
    const packageTemplate = root.querySelector('[data-pr-package-template]').innerHTML;
    const add = root.querySelector('[data-pr-add]');
    const { prMin: min, prMax: max, prMaxPackages: maxPackages } = root.dataset;
    let next = 1000; // far above the rows the server printed

    const toggle = (box, on) => {
        box.classList.toggle('d-none', !on);
        box.querySelectorAll('input').forEach((input) => { input.disabled = !on; });
    };

    const refresh = () => {
        const rows = [...list.children];
        add.classList.toggle('d-none', rows.length >= Number(max));
        rows.forEach((row) => {
            row.querySelector('[data-pr-remove]').classList.toggle('d-none', rows.length <= Number(min));
            const packages = [...row.querySelectorAll('[data-pr-package]')];
            packages.forEach((item) => item.querySelector('[data-pr-remove-package]').classList.toggle('d-none', packages.length < 2));
            row.querySelector('[data-pr-add-package]').classList.toggle('d-none', packages.length >= Number(maxPackages));
        });
    };

    const showNew = (row) => {
        const isNew = row.querySelector('[data-pr-pooja]').value === 'new';
        const link = row.querySelector('[data-pr-new-link]');
        toggle(row.querySelector('[data-pr-new]'), isNew);
        link.textContent = isNew ? link.dataset.prListText : link.dataset.prNewText;
    };

    const checkDiscount = (item) => {
        const price = item.querySelector('[data-pr-price]');
        const discount = item.querySelector('[data-pr-discount]');
        discount.setCustomValidity(discount.value && Number(discount.value) >= Number(price.value) ? 'The discount price must be lower than the price.' : '');
        if (discount.checkValidity()) discount.classList.remove('is-invalid');
    };

    add.addEventListener('click', () => {
        list.insertAdjacentHTML('beforeend', rowTemplate.replaceAll('__INDEX__', String(next++)));
        refresh();
        list.lastElementChild.querySelector('select').focus();
    });

    list.addEventListener('click', ({ target }) => {
        const row = target.closest('[data-pr-row]');
        if (target.closest('[data-pr-remove]')) {
            row.remove();
            add.focus();
        } else if (target.closest('[data-pr-remove-package]')) {
            target.closest('[data-pr-package]').remove();
            row.querySelector('[data-pr-add-package]').focus();
        } else if (target.closest('[data-pr-add-package]')) {
            const packages = row.querySelector('[data-pr-packages]');
            const index = row.querySelector('[data-pr-pooja]').name.match(/\[(\d+)\]/)[1];
            const used = [...packages.querySelectorAll('[data-pr-type]')].map((select) => select.value);
            packages.insertAdjacentHTML('beforeend', packageTemplate.replaceAll('__INDEX__', index).replaceAll('__PACKAGE__', String(next++)));
            // The next package starts as a type that is not used yet.
            const type = packages.lastElementChild.querySelector('[data-pr-type]');
            type.value = ['standard', 'premium', 'basic'].find((name) => !used.includes(name)) ?? 'custom';
            type.dispatchEvent(new Event('change', { bubbles: true }));
            type.focus();
        } else if (target.closest('[data-pr-new-link]')) {
            const select = row.querySelector('[data-pr-pooja]');
            select.value = select.value === 'new' ? '' : 'new';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            (select.value === 'new' ? row.querySelector('[data-pr-new] input') : select).focus();
        } else {
            return;
        }
        refresh();
    });

    list.addEventListener('change', ({ target }) => {
        if (target.matches('[data-pr-pooja]')) showNew(target.closest('[data-pr-row]'));
        if (target.matches('[data-pr-type]')) toggle(target.closest('[data-pr-package]').querySelector('[data-pr-custom]'), target.value === 'custom');
    });
    list.addEventListener('input', ({ target }) => {
        if (target.matches('[data-pr-price], [data-pr-discount]')) checkDiscount(target.closest('[data-pr-package]'));
    });

    // A browser may restore other choices than the server printed (Back button).
    list.querySelectorAll('[data-pr-row]').forEach(showNew);
    list.querySelectorAll('[data-pr-type]').forEach((select) => toggle(select.closest('[data-pr-package]').querySelector('[data-pr-custom]'), select.value === 'custom'));
    refresh();
}
