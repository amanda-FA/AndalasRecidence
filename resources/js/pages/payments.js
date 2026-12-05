const va = document.querySelector('[data-va-payment]');
if (va) {
    va.querySelector('[data-copy-va]')?.addEventListener('click', async () => {
        const input = va.querySelector('#nomor-va');
        try { await navigator.clipboard.writeText(input.value); va.querySelector('[data-copy-info]').textContent = 'Nomor VA berhasil disalin.'; }
        catch { input.focus(); input.select(); va.querySelector('[data-copy-info]').textContent = 'Salin nomor VA yang dipilih.'; }
    });
    let busy = false;
    let stopped = false;
    let timer;
    const button = va.querySelector('[data-check-va]');
    const info = va.querySelector('[data-sync-info]');
    async function sync() {
        if (busy || stopped) return;
        clearTimeout(timer);
        busy = true;
        button.disabled = true;
        try {
            const response = await fetch(va.dataset.statusUrl, { method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ id_pembayaran: Number(va.dataset.paymentId) }) });
            if ([401, 403, 404, 409, 419].includes(response.status)) { stopped = true; info.textContent = 'Muat ulang halaman untuk memeriksa sesi dan status tagihan.'; return; }
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (['settlement', 'expire', 'cancel', 'deny'].includes(data.midtrans_status)) { stopped = true; location.reload(); return; }
            info.textContent = 'Menunggu pembayaran. Status diperiksa otomatis setiap 10 detik.';
        } catch { info.textContent = 'Status belum dapat diperiksa. Sistem akan mencoba kembali.'; }
        finally { busy = false; button.disabled = stopped; if (!stopped) timer = setTimeout(sync, 10000); }
    }
    button.addEventListener('click', sync);
    sync();
}
