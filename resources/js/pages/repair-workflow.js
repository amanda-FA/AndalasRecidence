const repairData = document.querySelector('[data-repair-records]');
const repairDialog = document.querySelector('[data-repair-dialog]');
const technicianData = document.querySelector('[data-technician-report]');
if (technicianData) {
    const report = JSON.parse(technicianData.textContent);
    const root = document.querySelector('[data-technician-detail]');
    const dates = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
    root.querySelectorAll('[data-technician-stage]').forEach(button => button.addEventListener('click', () => {
        const stage = report.stages.find(item => item.key === button.dataset.technicianStage);
        if (!stage?.done) return;
        root.querySelectorAll('[data-technician-stage]').forEach(item => {
            const selected = item === button;
            item.setAttribute('aria-pressed', String(selected));
            item.closest('li').classList.toggle('is-selected', selected);
        });
        root.querySelector('[data-technician-stage-title]').textContent = stage.title;
        root.querySelector('[data-technician-stage-time]').textContent = stage.time ? dates.format(new Date(stage.time)) + ' WIB' : 'Waktu belum tercatat';
        root.querySelector('[data-technician-stage-note]').textContent = stage.note;
        const photos = root.querySelector('[data-technician-stage-photos]');
        photos.replaceChildren();
        for (const photo of stage.photos || []) {
            const preview = document.createElement('button');
            preview.type = 'button';
            preview.className = 'cursor-zoom-in';
            preview.dataset.documentPreview = '';
            preview.dataset.url = photo.src;
            preview.dataset.mime = 'image/jpeg';
            preview.dataset.title = photo.title;
            const image = document.createElement('img');
            image.src = photo.src;
            image.alt = photo.title;
            image.className = 'rounded-xl w-full h-60 object-cover';
            preview.append(image);
            photos.append(preview);
        }
    }));
}
if (repairData && repairDialog) {
    const reports = JSON.parse(repairData.textContent);
    const dates = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
    document.addEventListener('click', event => {
        const open = event.target.closest('[data-open-repair]');
        if (!open) return;
        const report = reports.find(item => Number(item.id_laporan) === Number(open.dataset.openRepair));
        if (!report) return;
        document.querySelectorAll('[data-repair-actions][open]').forEach(details => details.open = false);
        repairDialog.querySelector('[data-repair-description]').textContent = report.deskripsi;
        const list = repairDialog.querySelector('[data-repair-steps]');
        list.replaceChildren();
        const display = stage => {
            repairDialog.querySelector('[data-repair-stage-title]').textContent = stage.title;
            repairDialog.querySelector('[data-repair-time]').textContent = stage.time ? dates.format(new Date(stage.time)) + ' WIB' : 'Waktu tahap belum tercatat';
            repairDialog.querySelector('[data-repair-note]').textContent = stage.note;
            const photos = repairDialog.querySelector('[data-repair-photos]');
            photos.replaceChildren();
            for (const photo of stage.photos || []) {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.documentPreview = '';
                button.dataset.url = photo.src;
                button.dataset.mime = 'image/jpeg';
                button.dataset.title = photo.title;
                button.className = 'cursor-zoom-in';
                const image = document.createElement('img');
                image.src = photo.src;
                image.alt = photo.title;
                image.className = 'rounded-xl w-full h-48 object-cover';
                button.append(image);
                photos.append(button);
            }
            list.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button.textContent === stage.title)));
        };
        for (const stage of report.stages || []) {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = stage.title;
            button.disabled = !stage.done;
            button.className = 'w-full h-full p-3 rounded-xl text-caption-sm bg-surface-container-low text-secondary disabled:text-outline disabled:opacity-60 cursor-pointer';
            button.addEventListener('click', () => display(stage));
            item.append(button);
            list.append(item);
        }
        if (report.stages?.length) display(report.stages.findLast(stage => stage.done) || report.stages[0]);
        repairDialog.showModal();
    });
    repairDialog.querySelectorAll('[data-close-repair]').forEach(button => button.addEventListener('click', () => repairDialog.close()));
}
document.querySelectorAll('[data-work-photo]').forEach(input => {
    let url;
    const preview = input.closest('form').querySelector('[data-work-photo-preview]');
    input.addEventListener('change', () => {
        if (url) URL.revokeObjectURL(url);
        const file = input.files[0];
        preview.hidden = !file;
        input.setCustomValidity('');
        if (file && (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024)) {
            input.setCustomValidity('Gunakan foto JPG/PNG maksimal 5 MB.');
            preview.hidden = true;
            input.reportValidity();
        } else if (file) { url = URL.createObjectURL(file); preview.src = url; }
    });
});
document.addEventListener('click', event => {
    const button = event.target.closest('[data-start-repair], [data-close-work]');
    if (!button) return;
    const dialog = document.getElementById(button.dataset.startRepair || button.dataset.closeWork);
    if (button.hasAttribute('data-start-repair')) dialog.showModal(); else dialog.close();
    document.querySelectorAll('[data-repair-actions][open]').forEach(details => details.open = false);
});
document.addEventListener('toggle', event => {
    if (!event.target.matches('[data-repair-actions]') || !event.target.open) return;
    const menu = event.target.querySelector('div');
    const trigger = event.target.querySelector('summary');
    if (!menu || !trigger) return;
    const bounds = trigger.getBoundingClientRect();
    menu.style.position = 'fixed';
    menu.style.left = `${Math.max(12, Math.min(bounds.right - 220, innerWidth - 232))}px`;
    menu.style.top = `${Math.max(12, Math.min(bounds.bottom + 4, innerHeight - menu.offsetHeight - 12))}px`;
    menu.style.width = '220px';
}, true);
