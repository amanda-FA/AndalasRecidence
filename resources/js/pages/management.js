import { appMessage } from '../ui';

document.querySelectorAll('[data-management]').forEach(root => {
    const filter = root.querySelector('[data-table-filter]');
    const results = root.querySelector('[data-table-results]');
    const loading = root.querySelector('[data-table-loading]');
    const error = root.querySelector('[data-table-error]');
    const dialog = root.querySelector('[data-editor]');
    const form = root.querySelector('[data-editor-form]');
    const formErrors = root.querySelector('[data-form-errors]');
    const title = root.querySelector('[data-editor-title]');
    const saveFeedback = root.querySelector('[data-save-feedback]');
    let currentUrl = new URL(location.href);
    let controller;
    let sequence = 0;
    let debounce;
    let saving = false;

    async function jsonRequest(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin', ...options,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, ...options.headers },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || response.redirected) {
            const message = response.status === 419 ? 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.'
                : [401, 403].includes(response.status) ? 'Sesi atau hak akses tidak tersedia. Silakan masuk kembali.'
                    : Object.values(data.errors || {}).flat().join('\n') || data.message || 'Permintaan gagal. Silakan coba lagi.';
            throw new Error(message);
        }
        return data;
    }

    async function load(url = currentUrl, updateHistory = true) {
        controller?.abort();
        controller = new AbortController();
        const requestSequence = ++sequence;
        loading.hidden = false;
        error.hidden = true;
        results.setAttribute('aria-busy', 'true');
        try {
            const data = await jsonRequest(url, { signal: controller.signal });
            if (requestSequence !== sequence) return;
            // Tahan tinggi area tabel agar hasil yang lebih pendek tidak menjepit scroll halaman.
            const scrollPosition = window.scrollY;
            results.style.minHeight = `${results.getBoundingClientRect().height}px`;
            results.innerHTML = data.html;
            window.scrollTo(window.scrollX, scrollPosition);
            currentUrl = new URL(url, location.origin);
            if (updateHistory) history.replaceState(null, '', currentUrl);
            if (data.summary) {
                Object.entries(data.summary).forEach(([key, value]) => {
                    const node = root.querySelector(`[data-summary="${key}"]`);
                    if (node) node.textContent = new Intl.NumberFormat('id-ID').format(value);
                });
            }
            if (data.years) {
                const select = filter.elements.namedItem('tahun');
                const value = select.value;
                select.replaceChildren(new Option('Semua Tahun Akademik', ''));
                data.years.forEach(year => select.add(new Option(year, year)));
                select.value = value;
            }
        } catch (failure) {
            if (failure.name !== 'AbortError') {
                error.textContent = failure.message;
                error.hidden = false;
            }
        } finally {
            if (requestSequence === sequence) { loading.hidden = true; results.removeAttribute('aria-busy'); }
        }
    }

    function search() {
        clearTimeout(debounce);
        const url = new URL(root.dataset.indexUrl, location.origin);
        for (const [key, value] of new FormData(filter)) if (value) url.searchParams.set(key, value);
        load(url);
    }
    filter.addEventListener('submit', event => { event.preventDefault(); search(); });
    filter.addEventListener('input', event => {
        if (event.target.matches('input')) {
            controller?.abort();
            clearTimeout(debounce);
            debounce = setTimeout(search, 250);
        }
    });
    filter.addEventListener('change', event => { if (event.target.matches('select')) search(); });
    root.querySelector('[data-reset-filter]')?.addEventListener('click', () => {
        for (const element of filter.elements) if (element.name) element.value = '';
        search();
    });

    function edit(button) {
        if (saveFeedback) saveFeedback.hidden = true;
        form.reset();
        form.querySelectorAll('input').forEach(input => input.setCustomValidity(''));
        form.querySelectorAll('[data-digits-feedback]').forEach(node => node.remove());
        formErrors.hidden = true;
        const record = button?.dataset.record ? JSON.parse(button.dataset.record) : null;
        form.action = record ? button.dataset.url : form.dataset.storeUrl;
        form.dataset.method = record ? 'PUT' : 'POST';
        title.textContent = record ? title.dataset.editTitle : title.dataset.createTitle;
        form.querySelectorAll('[data-required-on-create]').forEach(input => { input.required = !record; });
        if (record) {
            for (const [key, value] of Object.entries(record)) {
                const fields = form.querySelectorAll(`[name="${key}"], [name="${key}[]"]`);
                fields.forEach(input => {
                    if (input.type === 'checkbox') input.checked = (Array.isArray(value) ? value : []).includes(input.value);
                    else input.value = typeof value === 'boolean' ? Number(value) : value ?? '';
                });
            }
        }
        syncDates();
        dialog.showModal();
    }
    function syncDates() {
        const start = form.elements.namedItem('tanggal_buka');
        const end = form.elements.namedItem('tanggal_tutup');
        if (start && end) end.min = start.value;
    }
    form.elements.namedItem('tanggal_buka')?.addEventListener('input', syncDates);
    const year = form.elements.namedItem('tahun_akademik');
    year?.addEventListener('input', () => {
        const match = /^([0-9]{4})\/([0-9]{4})$/.exec(year.value);
        year.setCustomValidity(match && Number(match[2]) === Number(match[1]) + 1 ? '' : 'Gunakan tahun berurutan, misalnya 2026/2027.');
    });
    root.addEventListener('click', async event => {
        const add = event.target.closest('[data-add-record]');
        const editButton = event.target.closest('[data-edit-record]');
        const close = event.target.closest('[data-close-editor]');
        const remove = event.target.closest('[data-delete-record]');
        const link = event.target.closest('[data-table-results] a[href]');
        if (add || editButton) edit(editButton);
        if (close && !saving) dialog.close();
        if (link) { event.preventDefault(); clearTimeout(debounce); load(new URL(link.href)); }
        if (remove && !remove.disabled) {
            const accepted = await appMessage({ title: 'Konfirmasi Penghapusan', message: remove.dataset.message, confirm: remove.dataset.confirmLabel || 'Ya, Hapus', cancel: true, variant: 'danger' });
            if (!accepted) return;
            remove.disabled = true;
            try {
                const data = await jsonRequest(remove.dataset.url, { method: 'DELETE' });
                await load();
                await appMessage({ title: 'Berhasil', message: data.message });
            } catch (failure) { await appMessage({ title: 'Tindakan Gagal', message: failure.message, error: true }); }
            finally { remove.disabled = false; }
        }
    });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || !form.reportValidity()) return;
        saving = true;
        const button = form.querySelector('[type="submit"]');
        const label = button.textContent;
        button.disabled = true;
        formErrors.hidden = true;
        try {
            button.textContent = 'Menyimpan…';
            const data = new FormData(form);
            if (form.dataset.method === 'PUT') data.set('_method', 'PUT');
            const response = await jsonRequest(form.action, { method: 'POST', body: data });
            dialog.close();
            await load();
            if (saveFeedback) {
                saveFeedback.textContent = response.message;
                saveFeedback.hidden = false;
            } else {
                await appMessage({ title: 'Berhasil', message: response.message });
            }
        } catch (failure) {
            formErrors.textContent = failure.message;
            formErrors.hidden = false;
            await appMessage({ title: 'Penyimpanan Gagal', message: failure.message, error: true });
        } finally { saving = false; button.disabled = false; button.textContent = label; }
    });
});

