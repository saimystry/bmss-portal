(() => {
    const el = id => document.getElementById(id);
    let csrf = '', selected = null, busy = false;
    const date = value => value ? new Intl.DateTimeFormat('en-PK', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Karachi' }).format(new Date(value)) : '-';
    const message = (id, text) => { el(id).textContent = text; el(id).classList.toggle('hidden', !text); };
    const request = async (path, body) => {
        const response = await fetch(`api.php?path=${path}`, { credentials: 'same-origin', method: body ? 'POST' : 'GET',
            headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf } : {}) },
            ...(body ? { body: JSON.stringify(body) } : {}) });
        const data = await response.json();
        if (response.status === 401) { window.location.href = 'login_page.php'; throw new Error('Sign in again.'); }
        if (!response.ok) throw new Error(data.error || 'Backup request failed.');
        return data;
    };
    const setBusy = value => {
        busy = value;
        document.querySelectorAll('main button, #restore-dialog button, #restore-dialog input').forEach(button => { button.disabled = value; });
    };
    const load = async () => {
        message('backup-error', ''); setBusy(true);
        try {
            const auth = await request('auth/me'); csrf = auth.csrf_token;
            if (auth.user.role !== 'super_admin') throw new Error('Only Super Admin can manage backups.');
            const data = await request('backups');
            el('backup-schedule').textContent = data.schedule?.unattended
                ? 'Automatic backup configured: every day at 12 midnight (Asia/Karachi), including weekends. Catch-up after server startup is enabled.'
                : 'Automatic schedule is not installed on this server. Ask IT to complete backup scheduler setup.';
            el('backup-job').textContent = data.job?.error || (data.job?.last_success ? `Last successful daily copy: ${date(data.job.last_success)}. Last job check: ${date(data.job.last_checked_at)}.` : 'No successful daily backup has been recorded yet.');
            const daily = data.backups.filter(item => item.kind === 'Daily');
            el('backup-count').textContent = `${daily.length} of 3 daily copies retained. All dates and times are Pakistan time.`;
            el('backup-empty').classList.toggle('hidden', daily.length > 0);
            const body = el('backup-rows'); body.replaceChildren();
            for (const backup of data.backups) {
                const row = document.createElement('tr');
                const cell = text => { const td = document.createElement('td'); td.className = 'px-5 py-4'; td.textContent = text; row.append(td); return td; };
                cell(backup.kind === 'Daily' ? backup.id : 'Safety copy before last restore'); cell(date(backup.created_at));
                cell(backup.valid ? `${backup.rows} / ${backup.tables} tables` : '-');
                cell(backup.valid ? `${(backup.bytes / 1024).toFixed(1)} KB` : '-'); cell(backup.valid ? (backup.compatible === false ? 'Verified: older schema' : 'Verified') : 'Damaged / unavailable');
                const action = cell('');
                if (backup.valid) {
                    const rehearse = document.createElement('button'); rehearse.type = 'button'; rehearse.className = 'rounded-xl border border-gray-200 px-3 py-2 text-sm font-semibold'; rehearse.textContent = 'Test restore';
                    rehearse.addEventListener('click', async () => {
                        if (busy) return; setBusy(true); message('backup-error', ''); message('backup-notice', 'Testing this backup in a temporary database. School data is unchanged...');
                        try { const result = await request('backups/rehearse', { backup_id: backup.id }); message('backup-notice', `Restore rehearsal passed: ${result.rows} records, ${result.tables} tables and all relationships verified. School data was unchanged.`); }
                        catch (error) { message('backup-error', error.message); message('backup-notice', ''); }
                        finally { setBusy(false); }
                    }); action.append(rehearse);
                    if (backup.compatible === false) { const note = document.createElement('span'); note.textContent = 'Matching application version required'; action.append(note); body.append(row); continue; }
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-bmjs-maroon'; button.textContent = 'Restore';
                    button.addEventListener('click', () => {
                        selected = backup; el('restore-form').reset(); message('restore-error', '');
                        el('restore-description').textContent = `Selected: ${backup.kind === 'Daily' ? backup.id : 'safety copy'}, captured ${date(backup.created_at)}. ${backup.rows} records across ${backup.tables} tables.`;
                        el('restore-dialog').showModal();
                    }); action.append(button);
                }
                body.append(row);
            }
        } catch (error) { message('backup-error', error.message); }
        finally { setBusy(false); }
    };
    el('refresh-backups').addEventListener('click', load);
    el('create-backup').addEventListener('click', async () => {
        if (busy) return; setBusy(true); message('backup-error', ''); message('backup-notice', 'Creating and verifying today\'s backup...');
        try { const data = await request('backups/create', {}); message('backup-notice', `Today's backup is ready (${date(data.backup.created_at)}). Existing copies for today are preserved.`); await load(); }
        catch (error) { message('backup-error', error.message); message('backup-notice', ''); }
        finally { setBusy(false); }
    });
    el('cancel-restore').addEventListener('click', () => { if (!busy) el('restore-dialog').close(); });
    el('restore-dialog').addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    el('restore-dialog').addEventListener('close', () => { el('restore-form').reset(); selected = null; });
    el('restore-form').addEventListener('submit', async event => {
        event.preventDefault(); if (busy || !selected) return;
        const body = { backup_id: selected.id, confirmation: el('restore-confirmation').value, password: el('restore-password').value };
        if (body.confirmation !== 'RESTORE') { message('restore-error', 'Type RESTORE exactly.'); return; }
        setBusy(true); message('restore-error', 'Restoring. Keep this page open...');
        try { await request('backups/restore', body); window.location.href = 'login_page.php?restored=1'; }
        catch (error) { message('restore-error', error.message); el('restore-password').value = ''; }
        finally { setBusy(false); }
    });
    load();
})();
