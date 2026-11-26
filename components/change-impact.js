(() => {
    let active = false;
    const request = async (path, body) => {
        const auth = await fetch('api.php?path=auth/csrf', { credentials: 'same-origin' }).then(r => r.json());
        const response = await fetch(`api.php?path=${path}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': auth.csrf_token }, body: JSON.stringify(body) });
        const data = await response.json(); if (!response.ok) throw new Error(data.error || 'Change preview failed.'); return data;
    };
    window.BMJSImpact = { async review(type, proposal) {
        if (active) throw new Error('Finish the open change review first.'); active = true;
        try {
            const data = await request('operations/impact', { change_type: type, proposal });
            const dialog = document.createElement('dialog'); dialog.className = 'w-full max-w-4xl rounded-2xl p-6 shadow-2xl';
            const heading = document.createElement('h2'); heading.className = 'font-heading text-xl font-bold'; heading.textContent = 'Review the impact before saving';
            const summary = document.createElement('p'); summary.className = 'my-3 text-sm'; summary.textContent = `${data.results.length} saved result sets are in scope. ${data.explanation}`;
            const details = document.createElement('div'); details.className = 'overflow-auto'; details.style.maxHeight = '45vh';
            const table = document.createElement('table'); table.className = 'w-full text-left text-sm';
            for (const result of data.results) { const row = document.createElement('tr'); for (const value of [result.subject_name, result.name, result.status, `Revision ${result.current_revision}`, `${result.students} students`]) { const td = document.createElement('td'); td.className = 'border-b px-3 py-2'; td.textContent = value; row.append(td); } table.append(row); } details.append(table);
            const proposed = document.createElement('details'); const label = document.createElement('summary'); label.textContent = 'Proposed values'; const pre = document.createElement('pre'); pre.className = 'overflow-auto text-xs'; pre.textContent = JSON.stringify(proposal, null, 2); proposed.append(label, pre);
            const buttons = document.createElement('div'); buttons.className = 'mt-5 flex justify-end gap-3';
            const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'rounded-xl border px-4 py-2'; cancel.textContent = 'Cancel';
            const confirm = document.createElement('button'); confirm.type = 'button'; confirm.className = 'rounded-xl bg-bmjs-maroon px-4 py-2 text-white'; confirm.textContent = 'Save reviewed changes';
            buttons.append(cancel, confirm); dialog.append(heading, summary, details, proposed, buttons); document.body.append(dialog);
            const approved = await new Promise(resolve => { cancel.addEventListener('click', () => resolve(false), { once: true }); confirm.addEventListener('click', () => resolve(true), { once: true }); dialog.addEventListener('cancel', () => resolve(false), { once: true }); dialog.showModal(); });
            dialog.close(); dialog.remove(); return approved ? { ...proposal, impact_token: data.token } : null;
        } finally { active = false; }
    } };
})();
