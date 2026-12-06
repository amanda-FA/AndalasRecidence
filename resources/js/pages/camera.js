const urls = new WeakMap();
function previewInput(input) {
    const old = urls.get(input);
    if (old) URL.revokeObjectURL(old);
    const file = input.files?.[0];
    const maxMb = Number(input.dataset.maxPhotoMb || 5);
    const valid = file && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= maxMb * 1024 * 1024;
    const button = document.querySelector(`[data-preview-input="${input.id}"]`);
    if (button) { button.disabled = !valid; button.dataset.url = valid ? URL.createObjectURL(file) : ''; button.dataset.mime = file?.type || ''; button.dataset.title = 'Preview Foto'; button.dataset.documentPreview = ''; if (valid) urls.set(input, button.dataset.url); }
    const thumbnail = input.closest('[data-facility-inspection]')?.querySelector('[data-upload-thumbnail]');
    if (thumbnail) { thumbnail.hidden = !valid; if (valid) thumbnail.src = button.dataset.url; }
    input.setCustomValidity(file && !valid ? `Gunakan foto JPG, PNG, atau WEBP maksimal ${maxMb} MB.` : '');
}
document.addEventListener('change', event => { if (event.target.matches('[data-upload-preview]')) previewInput(event.target); });
let cameraDialog, stream, target, pending;

function stopCamera() {
    pending = null;
    stream?.getTracks().forEach(track => track.stop());
    stream = null;
    if (cameraDialog) cameraDialog.querySelector('video').srcObject = null;
}

function setPhoto(input, file) {
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

async function openCamera() {
    stopCamera();
    const token = {}; pending = token;
    const facing = cameraDialog.querySelector('[data-camera-facing]').value;
    const error = cameraDialog.querySelector('[data-camera-error]');
    const capture = cameraDialog.querySelector('[data-camera-capture]');
    const video = cameraDialog.querySelector('video');
    error.textContent = '';
    capture.disabled = true;
    try {
        let opened;
        try {
            opened = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { exact: facing } }, audio: false });
        } catch (exception) {
            if (!['OverconstrainedError', 'NotFoundError'].includes(exception.name)) throw exception;
            if (pending !== token || !cameraDialog.open) return;
            opened = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: facing } }, audio: false });
            if (pending === token) error.textContent = 'Pilihan kamera ini tidak tersedia. Menggunakan kamera yang tersedia pada perangkat.';
        }
        if (pending !== token || !cameraDialog.open) { opened.getTracks().forEach(track => track.stop()); return; }
        stream = opened;
        video.srcObject = stream;
        await video.play();
        if (pending === token && cameraDialog.open) capture.disabled = false;
    } catch {
        if (pending === token && cameraDialog.open) {
            stopCamera();
            error.textContent = 'Kamera belum dapat dibuka. Izinkan akses kamera, pilih kamera lain, atau gunakan tombol Kamera Perangkat.';
        }
    }
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-camera-target]');
    if (!trigger) return;
    target = document.getElementById(trigger.dataset.cameraTarget);
    if (!target) return;
    if (!cameraDialog) {
        cameraDialog = document.createElement('dialog');
        cameraDialog.className = 'app-dialog app-dialog-wide rounded-2xl bg-white text-primary shadow-2xl';
        cameraDialog.setAttribute('aria-label', 'Ambil foto menggunakan kamera');
        cameraDialog.innerHTML = '<header class="p-5 border-b border-surface-container flex justify-between items-center"><h2 class="font-title-md">Ambil Foto</h2><button type="button" data-camera-close class="rounded-xl bg-surface-container-low px-3 py-2" aria-label="Tutup kamera">Tutup</button></header><div class="p-5 space-y-4"><div><label for="camera-facing" class="block text-label-md mb-2">Pilih Kamera</label><select id="camera-facing" data-camera-facing class="w-full rounded-xl border border-outline-variant/40 p-3"><option value="environment">Kamera Belakang</option><option value="user">Kamera Depan</option></select></div><video autoplay playsinline muted class="w-full rounded-xl bg-primary-container max-h-[55dvh]"></video><p data-camera-error role="status" class="text-caption-sm text-error"></p><div class="flex flex-wrap justify-end gap-3"><button type="button" data-camera-native class="rounded-xl bg-surface-container-low text-secondary px-4 py-3">Kamera Perangkat</button><button type="button" data-camera-capture class="rounded-xl bg-secondary text-on-secondary px-4 py-3 disabled:opacity-50">Ambil Foto</button></div></div>';
        cameraDialog.querySelector('[data-camera-close]').onclick = () => cameraDialog.close();
        cameraDialog.addEventListener('cancel', stopCamera);
        cameraDialog.addEventListener('close', stopCamera);
        cameraDialog.querySelector('[data-camera-facing]').addEventListener('change', openCamera);
        cameraDialog.querySelector('[data-camera-native]').onclick = () => {
            const photoTarget = target;
            const input = document.createElement('input');
            input.type = 'file'; input.accept = 'image/*';
            input.capture = cameraDialog.querySelector('[data-camera-facing]').value;
            stopCamera();
            cameraDialog.querySelector('[data-camera-capture]').disabled = true;
            input.onchange = () => {
                if (input.files[0] && cameraDialog.open && target === photoTarget) {
                    setPhoto(photoTarget, input.files[0]);
                    cameraDialog.close();
                }
            };
            input.addEventListener('cancel', () => { if (cameraDialog.open && target === photoTarget) openCamera(); });
            input.click();
        };
        cameraDialog.querySelector('[data-camera-capture]').onclick = () => {
            const video = cameraDialog.querySelector('video');
            if (!video.videoWidth) return;
            const input = target; const token = pending;
            cameraDialog.querySelector('[data-camera-capture]').disabled = true;
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth; canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            canvas.toBlob(blob => {
                if (pending !== token || !cameraDialog.open) return;
                if (blob) {
                    setPhoto(input, new File([blob], `foto-kamera-${Date.now()}.jpg`, { type: 'image/jpeg' }));
                    cameraDialog.close();
                } else cameraDialog.querySelector('[data-camera-capture]').disabled = false;
            }, 'image/jpeg', .9);
        };
        document.body.append(cameraDialog);
    }
    cameraDialog.querySelector('[data-camera-facing]').value = 'environment';
    cameraDialog.showModal();
    openCamera();
});
