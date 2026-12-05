const historyDialog = document.getElementById('verification-history-dialog');
if (historyDialog) {
    let request;
    const content = historyDialog.querySelector('[data-verification-history-content]');
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-verification-history]');
        if (!button) return;
        request?.abort();
        request = new AbortController();
        content.textContent = 'Memuat detail pendaftaran…';
        historyDialog.showModal();
        try {
            const response = await fetch(button.dataset.verificationHistory, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: request.signal });
            if (!response.ok || response.redirected) throw new Error('Detail belum dapat dimuat. Tutup modal lalu coba kembali.');
            const html = await response.text();
            content.innerHTML = html;
        } catch (error) {
            if (error.name !== 'AbortError') content.textContent = error.message;
        }
    });
    historyDialog.querySelectorAll('[data-close-verification-history]').forEach(button => button.addEventListener('click', () => historyDialog.close()));
    historyDialog.addEventListener('close', () => request?.abort());
}
