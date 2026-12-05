const inspectionPage = document.querySelector('[data-inspection-page]');
if (inspectionPage) {
    const dialog = document.getElementById('inspection-report-dialog');
    const form = document.getElementById('inspection-report-form');
    let activeRow;
    inspectionPage.addEventListener('change', event => {
        const row = event.target.closest('[data-facility-inspection]');
        if (row && event.target.matches('[data-facility-condition]')) row.querySelector('[data-damage-action]').hidden = event.target.value !== 'rusak';
    });
    inspectionPage.addEventListener('click', event => {
        const button = event.target.closest('[data-inspection-report]');
        if (!button) return;
        activeRow = button.closest('[data-facility-inspection]'); form.reset();
        form.elements.id_fasilitas.value = button.dataset.inspectionReport;
        form.querySelector('[data-report-facility]').textContent = activeRow.dataset.facilityName;
        form.querySelector('[data-report-error]').hidden = true;
        dialog.showModal();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('[type="submit"]'); if (button.disabled) return; button.disabled = true;
        const error = form.querySelector('[data-report-error]'); error.hidden = true;
        try {
            const data = new FormData(form); const photo = activeRow.querySelector('input[type="file"]').files[0]; if (photo) data.set('foto', photo);
            const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Laporan belum berhasil disimpan.');
            activeRow.querySelector('[data-report-feedback]').textContent = result.message;
            activeRow.querySelector('[data-inspection-report]').disabled = true;
            dialog.close();
        } catch (failure) { error.textContent = failure.message; error.hidden = false; }
        finally { button.disabled = false; }
    });
}
