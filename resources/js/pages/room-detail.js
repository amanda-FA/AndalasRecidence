const dialog = document.querySelector('[data-room-detail-dialog]');
if (dialog) {
    const content = dialog.querySelector('[data-room-detail-content]');
    let controller;
    dialog.querySelectorAll('[data-close-room-detail]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        controller?.abort();
        document.documentElement.classList.remove('room-detail-open');
    });
    document.addEventListener('click', async event => {
        const link = event.target.closest('[data-room-detail]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        controller?.abort();
        const request = new AbortController();
        controller = request;
        const url = new URL(link.href);
        url.searchParams.set('modal', '1');
        content.textContent = 'Memuat detail kamar...';
        content.setAttribute('aria-busy', 'true');
        if (!dialog.open) dialog.showModal();
        document.documentElement.classList.add('room-detail-open');
        try {
            const response = await fetch(url, { credentials: 'same-origin', signal: request.signal, headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) throw new Error('Detail kamar tidak dapat dimuat. Tutup modal dan coba kembali.');
            const html = await response.text();
            if (controller === request && dialog.open) content.innerHTML = html;
        } catch (failure) {
            if (failure.name !== 'AbortError' && controller === request) content.textContent = failure.message;
        } finally {
            if (controller === request) content.removeAttribute('aria-busy');
        }
    });
}
