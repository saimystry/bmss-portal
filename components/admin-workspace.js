(() => {
    // Panels keep their existing forms and clients; only one section is visible.
    document.querySelectorAll('[data-workspace-tabs]').forEach(group => {
        const buttons = [...group.querySelectorAll('[role="tab"]')];
        const panels = buttons.map(button => document.getElementById(button.getAttribute('aria-controls')));
        const activate = (index, focus = false) => {
            buttons.forEach((button, i) => {
                button.setAttribute('aria-selected', String(i === index));
                button.tabIndex = i === index ? 0 : -1;
                panels[i].hidden = i !== index;
            });
            if (focus) buttons[index].focus();
        };
        const initialIndex = Math.max(0, buttons.findIndex(button => button.getAttribute('aria-selected') === 'true'));
        const fromHash = () => {
            const id = window.location.hash.slice(1);
            const index = panels.findIndex(panel => panel.id === id || (id && panel.querySelector(`#${CSS.escape(id)}`)));
            activate(index < 0 ? initialIndex : index);
        };
        buttons.forEach((button, index) => {
            button.addEventListener('click', () => {
                history.pushState(null, '', `#${panels[index].id}`);
                activate(index);
                window.dispatchEvent(new Event('hashchange'));
            });
            button.addEventListener('keydown', event => {
                let next = index;
                if (event.key === 'ArrowRight') next = (index + 1) % buttons.length;
                else if (event.key === 'ArrowLeft') next = (index + buttons.length - 1) % buttons.length;
                else if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = buttons.length - 1;
                else return;
                event.preventDefault();
                history.pushState(null, '', `#${panels[next].id}`);
                activate(next, true);
                window.dispatchEvent(new Event('hashchange'));
            });
        });
        window.addEventListener('hashchange', fromHash);
        fromHash();
    });

    window.BmjsFilters = (id, fields, onChange, options = {}) => {
        const container = document.getElementById(id);
        if (!container) return null;
        container.classList.add('workspace-filters');
        const grid = document.createElement('div');
        grid.className = 'workspace-filter-grid';
        const controls = new Map();
        const field = (title, input) => {
            const label = document.createElement('label');
            label.textContent = title;
            label.append(input);
            grid.append(label);
        };
        fields.forEach(([key, title]) => {
            const select = document.createElement('select');
            select.append(new Option(`All ${title.toLowerCase()}`, ''));
            select.addEventListener('change', onChange);
            controls.set(key, select);
            field(title, select);
        });
        const search = document.createElement('input');
        search.type = 'search';
        search.placeholder = options.placeholder || 'Search records';
        search.addEventListener('input', onChange);
        if (options.search !== false) field('Search', search);
        const footer = document.createElement('div');
        footer.className = 'workspace-filter-footer';
        const count = document.createElement('p');
        count.setAttribute('role', 'status');
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.textContent = 'Clear filters';
        reset.addEventListener('click', () => {
            controls.forEach(control => { control.value = ''; });
            search.value = '';
            options.onReset?.();
            onChange();
        });
        footer.append(count, reset);
        container.append(grid, footer);
        return {
            populate(rows) {
                controls.forEach((select, key) => {
                    const previous = select.value;
                    const values = [...new Set(rows.map(row => String(row[key] ?? '')).filter(Boolean))]
                        .sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
                    select.replaceChildren(select.options[0], ...values.map(value => new Option(value, value)));
                    select.value = values.includes(previous) ? previous : '';
                });
            },
            matches(row) {
                if ([...controls].some(([key, control]) => control.value && String(row[key] ?? '') !== control.value)) return false;
                const query = search.value.trim().toLocaleLowerCase();
                return !query || Object.values(row).filter(value => typeof value === 'string' || typeof value === 'number')
                    .join(' ').toLocaleLowerCase().includes(query);
            },
            count(shown, total) { count.textContent = `Showing ${shown} of ${total} records`; }
        };
    };
})();
