const placementPage = document.getElementById('penempatan-kamar-page');

if (placementPage) {
    const rows = [...placementPage.querySelectorAll('[data-placement-row]')];
    const period = document.getElementById('placement-period-filter');
    const status = document.getElementById('placement-status-filter');
    const count = document.getElementById('placement-history-count');
    const empty = document.getElementById('placement-history-empty');

    function filterHistory() {
        let visible = 0;
        rows.forEach(row => {
            const matchesPeriod = period.value === 'semua' || row.dataset.period === period.value;
            const matchesStatus = status.value === 'semua' || row.dataset.status === status.value;
            row.hidden = !(matchesPeriod && matchesStatus);
            if (!row.hidden) visible++;
        });
        empty.hidden = visible !== 0;
        count.textContent = `Menampilkan ${visible} dari ${rows.length} catatan hunian`;
    }

    period.addEventListener('change', filterHistory);
    status.addEventListener('change', filterHistory);
    document.getElementById('placement-reset-filter').addEventListener('click', () => {
        period.value = 'semua';
        status.value = 'semua';
        filterHistory();
    });

    filterHistory();

    const dialog = document.getElementById('placement-detail-dialog');
    const content = dialog.querySelector('[data-placement-detail-content]');
    let controller;
    dialog.querySelectorAll('[data-close-placement-detail]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        controller?.abort();
        document.documentElement.classList.remove('room-detail-open');
        content.replaceChildren();
    });
    placementPage.addEventListener('click', async event => {
        const button = event.target.closest('[data-placement-detail]');
        if (!button) return;
        controller?.abort();
        const request = new AbortController();
        controller = request;
        content.textContent = 'Memuat detail riwayat penempatan...';
        content.setAttribute('aria-busy', 'true');
        content.scrollTop = 0;
        if (!dialog.open) dialog.showModal();
        document.documentElement.classList.add('room-detail-open');
        try {
            const response = await fetch(button.dataset.placementDetail, {
                credentials: 'same-origin', signal: request.signal,
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok || response.redirected) throw new Error('Detail riwayat penempatan tidak dapat dimuat. Tutup modal dan coba kembali.');
            const html = await response.text();
            if (controller === request && dialog.open) content.innerHTML = html;
        } catch (failure) {
            if (failure.name !== 'AbortError' && controller === request) content.textContent = failure.message;
        } finally {
            if (controller === request) content.removeAttribute('aria-busy');
        }
    });
}
