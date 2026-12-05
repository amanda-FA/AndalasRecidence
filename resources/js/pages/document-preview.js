let previewDialog;
function showDocument(url, mime, title) {
    if (!previewDialog) {
        previewDialog = document.createElement('dialog');
        previewDialog.className = 'app-dialog app-dialog-wide rounded-2xl bg-white text-on-surface shadow-2xl';
        previewDialog.setAttribute('aria-labelledby', 'document-preview-title');
        previewDialog.innerHTML = '<div class="flex flex-col max-h-[90dvh]"><header class="p-5 border-b border-surface-container flex justify-between gap-4"><h2 id="document-preview-title" class="font-title-md text-primary"></h2><button type="button" aria-label="Tutup preview dokumen" class="rounded-lg bg-surface-container-low px-3 py-2">Tutup</button></header><div data-document-content class="p-4 overflow-auto min-h-0"></div></div>';
        previewDialog.querySelector('button').addEventListener('click', () => previewDialog.close());
        document.body.append(previewDialog);
    }
    previewDialog.querySelector('h2').textContent = title || 'Preview Dokumen';
    const image = mime.startsWith('image/') || ['jpg', 'jpeg', 'png', 'webp'].includes(mime);
    const content = document.createElement(image ? 'img' : 'iframe');
    content.src = url;
    if (image) {
        content.alt = title || 'Preview dokumen';
        content.className = 'w-full max-h-[72dvh] object-contain';
    } else {
        content.title = title || 'Preview dokumen PDF';
        content.className = 'w-full h-[70dvh] border-0 rounded-xl';
    }
    previewDialog.querySelector('[data-document-content]').replaceChildren(content);
    previewDialog.showModal();
}

document.addEventListener('click', event => {
    const button = event.target.closest('[data-document-preview]');
    if (button && !button.disabled && button.dataset.url) showDocument(button.dataset.url, button.dataset.mime || '', button.dataset.title);
});
document.querySelectorAll('[data-registration-document]').forEach(input => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = 'Preview Dokumen';
    button.className = 'mt-3 text-secondary text-label-md font-semibold disabled:opacity-40 cursor-pointer';
    button.disabled = true;
    input.insertAdjacentElement('afterend', button);
    let objectUrl;
    input.addEventListener('change', () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        const file = input.files[0];
        const valid = file && ['application/pdf', 'image/jpeg', 'image/png'].includes(file.type) && file.size <= 10 * 1024 * 1024;
        button.disabled = !valid;
        if (valid) objectUrl = URL.createObjectURL(file);
    });
    button.addEventListener('click', () => {
        if (objectUrl) showDocument(objectUrl, input.files[0].type, input.files[0].name);
    });
});
