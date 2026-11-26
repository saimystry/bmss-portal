(() => {
    window.BmssCsv = {
        async download(resource, filters) {
            const response = await fetch('api.php?' + new URLSearchParams({ path: resource + '/export', ...filters }), { cache: 'no-store' });
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                throw new Error(data.error || 'CSV export failed.');
            }
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            const disposition = response.headers.get('Content-Disposition') || '';
            link.download = /filename="([^"]+)"/.exec(disposition)?.[1] || resource + '.csv';
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        }
    };
})();
