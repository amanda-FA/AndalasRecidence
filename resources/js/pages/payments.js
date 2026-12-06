const va = document.querySelector('[data-va-payment]');

if (va) {
    const button = va.querySelector('[data-check-va]');
    const info = va.querySelector('[data-sync-info]');

    const POLLING_INTERVAL = 10000;

    let busy = false;
    let stopped = false;
    let timer;

    // Salin nomor Virtual Account.
    va.querySelector('[data-copy-va]')
        ?.addEventListener('click', async () => {
            const input = va.querySelector('#nomor-va');
            const copyInfo = va.querySelector('[data-copy-info]');

            if (!input || !copyInfo) return;

            try {
                await navigator.clipboard.writeText(input.value);

                copyInfo.textContent =
                    'Nomor VA berhasil disalin.';
            } catch {
                input.focus();
                input.select();

                copyInfo.textContent =
                    'Salin nomor VA yang dipilih.';
            }
        });

    async function sync() {
        if (busy || stopped || !button || !info) return;

        clearTimeout(timer);

        busy = true;
        button.disabled = true;

        try {
            const response = await fetch(
                va.dataset.statusUrl,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',

                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document
                            .querySelector(
                                'meta[name="csrf-token"]'
                            ).content,
                    },

                    body: JSON.stringify({
                        id_pembayaran: Number(
                            va.dataset.paymentId
                        ),
                    }),
                }
            );

            // Hentikan polling jika sesi atau akses tidak valid.
            if (
                [401, 403, 404, 409, 419]
                    .includes(response.status)
            ) {
                stopped = true;

                info.textContent =
                    'Muat ulang halaman untuk memeriksa '
                    + 'sesi dan status tagihan.';

                return;
            }

            if (!response.ok) {
                throw new Error(
                    'Status pembayaran belum tersedia.'
                );
            }

            const data = await response.json();

            // Pembayaran berhasil.
            if (
                data.is_paid === true
                || data.midtrans_status === 'settlement'
            ) {
                stopped = true;

                info.textContent =
                    'Pembayaran berhasil. Memperbarui halaman...';

                window.location.reload();

                return;
            }

            // Transaksi sudah berakhir.
            if (
                ['expire', 'cancel', 'deny']
                    .includes(data.midtrans_status)
            ) {
                stopped = true;
                window.location.reload();

                return;
            }

            // BSI masih menunggu notifikasi webhook.
            if (data.waiting_webhook) {
                info.textContent =
                    'Menunggu konfirmasi pembayaran BSI. '
                    + 'Status diperiksa otomatis.';
            } else {
                info.textContent =
                    'Menunggu pembayaran. Status diperiksa '
                    + 'otomatis setiap 10 detik.';
            }

        } catch {
            info.textContent =
                'Status belum dapat diperiksa. '
                + 'Sistem akan mencoba kembali.';

        } finally {
            busy = false;
            button.disabled = stopped;

            if (!stopped) {
                timer = setTimeout(
                    sync,
                    POLLING_INTERVAL
                );
            }
        }
    }

    // Pemeriksaan manual.
    button?.addEventListener('click', sync);

    // Periksa segera ketika client kembali
    // dari tab pembayaran Midtrans.
    document.addEventListener(
        'visibilitychange',
        () => {
            if (
                document.visibilityState === 'visible'
                && !stopped
            ) {
                sync();
            }
        }
    );

    // Periksa ketika browser kembali aktif.
    window.addEventListener('focus', () => {
        if (!stopped) {
            sync();
        }
    });

    // Bersihkan timer ketika meninggalkan halaman.
    window.addEventListener('pagehide', () => {
        clearTimeout(timer);
    });

    // Mulai pemeriksaan otomatis.
    sync();
}
