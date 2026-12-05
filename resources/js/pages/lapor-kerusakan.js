const damagePage = document.getElementById('lapor-kerusakan-page');

if (damagePage) {
    const { reports, facilities, statuses, reporter, openForm } = JSON.parse(document.getElementById('damage-page-data').textContent);
    const search = document.getElementById('damage-search');
    const statusFilter = document.getElementById('damage-status-filter');
    const tbody = document.getElementById('damage-report-rows');
    const rowTemplate = document.getElementById('damage-row-template');
    const evidenceTemplate = document.getElementById('damage-evidence-template');
    const detailDialog = document.getElementById('damage-detail-dialog');
    const imageDialog = document.getElementById('damage-image-dialog');
    const formDialog = document.getElementById('damage-form-dialog');
    const form = document.getElementById('damage-report-form');
    const facilityField = document.getElementById('damage-facility');
    const facilityTypeField = document.getElementById('damage-facility-type');
    const descriptionField = document.getElementById('damage-description');
    const photoField = document.getElementById('damage-photo');
    const dateFormatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
    const photoUrls = new Set();
    let draftPhotoUrl = null;
    let selectedReport = null;
    let selectedStage = null;
    let selectedPhotos = [];
    const workflow = [
        { title: 'Laporan Kerusakan Dibuat', icon: 'description' },
        { title: 'Laporan Diterima', icon: 'mark_email_read' },
        { title: 'Pekerjaan Didistribusikan', icon: 'assignment_ind' },
        { title: 'Dalam Proses Pengerjaan', icon: 'build' },
        { title: 'Selesai Diperbaiki', icon: 'task_alt' },
    ];
    const stageDate = value => value ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(value)) + ' WIB' : 'Waktu belum tercatat';

    const date = value => value ? dateFormatter.format(new Date(`${value}T12:00:00+07:00`)) : '—';
    const ticket = report => `TKT-${report.tanggal_lapor.slice(0, 4)}-${String(report.id_laporan).padStart(4, '0')}`;
    const text = (id, value) => document.getElementById(id).textContent = value;

    function renderReports() {
        const query = search.value.trim().toLocaleLowerCase('id-ID');
        const filtered = reports.filter(report => {
            const facility = facilities[report.id_fasilitas];
            const haystack = `${ticket(report)} ${report.deskripsi} ${facility.nama_fasilitas} ${facility.gedung} ${facility.lokasi}`.toLocaleLowerCase('id-ID');
            return (statusFilter.value === 'semua' || statusFilter.value === report.status_perbaikan) && haystack.includes(query);
        });
        const fragment = document.createDocumentFragment();
        for (const report of filtered) {
            const row = rowTemplate.content.firstElementChild.cloneNode(true);
            const facility = facilities[report.id_fasilitas];
            const status = statuses[report.status_perbaikan];
            const values = { description: report.deskripsi, facility: facility.nama_fasilitas, location: facility.lokasi, building: facility.gedung, date: date(report.tanggal_lapor), status: status.label, completed: date(report.tanggal_selesai) };
            row.dataset.reportId = report.id_laporan;
            row.querySelectorAll('[data-report-field]').forEach(element => element.textContent = values[element.dataset.reportField]);
            row.querySelector('[data-report-field="status"]').className = `inline-flex rounded-full px-2.5 py-1 text-[11px] font-medium whitespace-nowrap ${status.warna}`;
            const button = row.querySelector('[data-open-report]');
            button.dataset.openReport = report.id_laporan;
            button.setAttribute('aria-label', `Lihat detail laporan ${ticket(report)}`);
            fragment.append(row);
        }
        tbody.replaceChildren(fragment);
        document.getElementById('damage-history-empty').hidden = filtered.length !== 0;
        text('damage-history-count', `Menampilkan ${filtered.length} dari ${reports.length} laporan`);
        const counts = { total: reports.length, menunggu: 0, dalam_pengerjaan: 0, selesai: 0 };
        reports.forEach(report => {
            const st = statuses[report.status_perbaikan];
            if (!st || st.stage <= 3) counts.menunggu++;
            else if (st.stage === 4) counts.dalam_pengerjaan++;
            else if (st.stage >= 5) counts.selesai++;
        });
        damagePage.querySelectorAll('[data-damage-count]').forEach(element => element.textContent = counts[element.dataset.damageCount]);
    }

    function renderEvidence(report, stage) {
        const section = document.getElementById('damage-documentation-section');
        const grid = document.getElementById('damage-documentation-grid');
        grid.replaceChildren();
        selectedPhotos = [];
        const detail = report.stages[stage - 1];
        section.hidden = !detail?.done || ![1, 4, 5].includes(stage);
        if (section.hidden) return;
        selectedPhotos = (detail.photos || []).map(photo => ({ ...photo, label: detail.title,
            description: detail.note, date: detail.time?.slice(0, 10) || report.tanggal_lapor, source: stage === 1 ? reporter : report.teknisi || 'Teknisi' }));
        document.getElementById('damage-documentation-empty').hidden = selectedPhotos.length !== 0;
        grid.className = 'grid grid-cols-1 sm:grid-cols-2 gap-4';
        text('damage-documentation-count', `${selectedPhotos.length} foto`);
        text('damage-documentation-description', detail.title);
        selectedPhotos.forEach((photo, index) => {
            const card = evidenceTemplate.content.firstElementChild.cloneNode(true);
            const image = card.querySelector('[data-evidence-image]');
            image.src = photo.src;
            image.alt = photo.title;
            card.querySelector('[data-evidence-label]').textContent = photo.label;
            card.querySelector('[data-evidence-title]').textContent = photo.title;
            card.querySelector('[data-evidence-description]').textContent = photo.description;
            card.querySelector('[data-evidence-date]').textContent = date(photo.date);
            card.querySelector('[data-evidence-source]').textContent = photo.source;
            const button = card.querySelector('[data-evidence-index]');
            button.dataset.evidenceIndex = index;
            button.setAttribute('aria-label', `Perbesar foto: ${photo.title}`);
            grid.append(card);
        });
    }

    function renderSelectedStage(stage) {
        const detail = selectedReport?.stages[stage - 1];
        if (!detail?.done) return;
        selectedStage = stage;
        detailDialog.querySelectorAll('[data-workflow-stage]').forEach(step => {
            const selected = Number(step.dataset.workflowStage) === stage;
            step.classList.toggle('is-selected', selected);
            step.querySelector('[data-select-stage]').setAttribute('aria-pressed', String(selected));
        });
        text('damage-stage-title', detail.title);
        text('damage-stage-state', 'Sudah terlaksana');
        text('damage-detail-work-note', detail.note);
        text('damage-detail-completed', stageDate(detail.time));
        text('damage-detail-technician', stage >= 3 && selectedReport.teknisi ? selectedReport.teknisi : 'Belum ditugaskan pada tahap ini');
        text('damage-detail-technician-description', 'Sesuai riwayat penanganan yang tersimpan');
        renderEvidence(selectedReport, stage);
    }

    function openReport(id) {
        const report = reports.find(item => item.id_laporan === Number(id));
        if (!report) return;
        selectedReport = report;
        const facility = facilities[report.id_fasilitas];
        const status = statuses[report.status_perbaikan];
        const stage = report.stages.findLastIndex(item => item.done) + 1;
        text('damage-detail-ticket', ticket(report));
        text('damage-detail-title', report.deskripsi.split(/\n|\.\s/)[0]);
        text('damage-detail-location', `${facility.gedung} - ${facility.lokasi}`);
        text('damage-detail-date', `Dilaporkan: ${date(report.tanggal_lapor)}`);
        text('damage-detail-status', status.label);
        text('damage-step-label', `${stage} dari 5 tahap terlaksana`);
        text('damage-detail-description', report.deskripsi);
        const initialPhoto = document.getElementById('damage-initial-photo');
        const initialUrl = report.stages[0]?.photos[0]?.src;
        initialPhoto.disabled = !initialUrl;
        initialPhoto.dataset.url = initialUrl || '';
        initialPhoto.title = initialUrl ? 'Lihat foto yang diunggah saat pelaporan' : 'Foto kondisi awal belum tersedia';
        detailDialog.querySelectorAll('[data-workflow-stage]').forEach(step => {
            const position = Number(step.dataset.workflowStage);
            const detail = report.stages[position - 1];
            step.className = `damage-step${detail.done ? ' is-complete' : ''}${position === stage ? ' is-current' : ''}`;
            const button = step.querySelector('[data-select-stage]');
            button.disabled = !detail.done;
            step.querySelector('[data-step-icon]').textContent = detail.done ? 'check' : workflow[position - 1].icon;
            step.querySelector('[data-step-date]').textContent = detail.done ? stageDate(detail.time) : 'Belum terlaksana';
            step.querySelector('[data-step-description]').textContent = detail.done ? detail.title : 'Menunggu tahap sebelumnya';
        });
        renderSelectedStage(stage);
        detailDialog.showModal();
        document.getElementById('damage-detail-body').scrollTop = 0;
    }

    function discardDraftPhoto() {
        if (draftPhotoUrl) {
            URL.revokeObjectURL(draftPhotoUrl);
            photoUrls.delete(draftPhotoUrl);
            draftPhotoUrl = null;
        }
        document.getElementById('damage-photo-preview').hidden = true;
        document.getElementById('damage-photo-thumbnail').removeAttribute('src');
    }

    function updateFacilityOptions() {
        const selected = facilityField.value;
        const type = facilityTypeField.value;
        const options = Object.entries(facilities).filter(([, facility]) => facility.available && facility.jenis_fasilitas === type);
        const placeholder = !type ? 'Pilih jenis fasilitas terlebih dahulu' : options.length ? 'Pilih fasilitas' : 'Belum ada fasilitas untuk jenis ini';
        facilityField.replaceChildren(new Option(placeholder, ''));
        for (const [id, facility] of options) {
            const option = new Option(facility.nama_fasilitas, id);
            option.selected = id === selected;
            facilityField.append(option);
        }
        facilityField.disabled = !type || options.length === 0;
        form.querySelector('[type="submit"]').disabled = facilityField.disabled;
        updateFacilityLocation();
    }

    function updateFacilityLocation() {
        const facility = facilities[facilityField.value];
        const type = facilityTypeField.value;
        const description = facility ? `${facility.gedung} · ${facility.lokasi}`
            : !type ? 'Pilih jenis fasilitas untuk menampilkan daftar fasilitas yang sesuai.'
                : facilityField.disabled ? 'Belum ada fasilitas jenis ini yang tercatat. Hubungi Admin Layanan.'
                    : type === 'kamar' ? 'Daftar hanya memuat fasilitas kamar yang sedang kamu tempati.'
                        : 'Daftar hanya memuat fasilitas bersama di gedung tempat kamu tinggal.';
        text('damage-facility-location', description);
    }

    function resetForm() {
        discardDraftPhoto();
        form.reset();
        photoField.setCustomValidity('');
        descriptionField.setCustomValidity('');
        text('damage-photo-error', '');
        form.querySelector('[type="submit"]').textContent = 'Tambahkan Laporan';
        updateFacilityOptions();
    }

    document.getElementById('damage-add-report').addEventListener('click', () => {
        resetForm();
        formDialog.showModal();
        facilityTypeField.focus();
        document.getElementById('damage-form-body').scrollTop = 0;
    });
    damagePage.querySelectorAll('[data-close-damage-form]').forEach(button => button.addEventListener('click', () => formDialog.close()));
    formDialog.addEventListener('close', resetForm);
    facilityTypeField.addEventListener('change', updateFacilityOptions);
    facilityField.addEventListener('change', updateFacilityLocation);
    descriptionField.addEventListener('input', () => descriptionField.setCustomValidity(''));
    photoField.addEventListener('change', () => {
        discardDraftPhoto();
        photoField.setCustomValidity('');
        text('damage-photo-error', '');
        const file = photoField.files[0];
        if (!file) return;
        const allowed = ['image/jpeg', 'image/png'].includes(file.type) && /\.(jpe?g|png)$/i.test(file.name);
        const error = !allowed ? 'Pilih foto JPG, JPEG, atau PNG.' : file.size > 2 * 1024 * 1024 ? 'Ukuran foto maksimal 2 MB.' : file.size === 0 ? 'Foto tidak boleh kosong.' : '';
        if (error) {
            photoField.setCustomValidity(error);
            text('damage-photo-error', error);
            photoField.reportValidity();
            return;
        }
        draftPhotoUrl = URL.createObjectURL(file);
        photoUrls.add(draftPhotoUrl);
        document.getElementById('damage-photo-thumbnail').src = draftPhotoUrl;
        text('damage-photo-name', file.name);
        document.getElementById('damage-photo-preview').hidden = false;
    });
    form.addEventListener('submit', event => {
        const description = descriptionField.value.trim();
        descriptionField.setCustomValidity(description.length < 10 ? 'Jelaskan kerusakan minimal 10 karakter.' : '');
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }
        const facilityId = Number(facilityField.value);
        if (!facilities[facilityId]?.available || facilities[facilityId].jenis_fasilitas !== facilityTypeField.value) {
            event.preventDefault();
            return;
        }
        descriptionField.value = description;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        submit.textContent = 'Mengirim laporan...';
    });

    damagePage.addEventListener('click', event => {
        const button = event.target.closest('[data-open-report]');
        if (button) openReport(button.dataset.openReport);
    });
    search.addEventListener('input', renderReports);
    statusFilter.addEventListener('change', renderReports);
    document.getElementById('damage-workflow').addEventListener('click', event => {
        const button = event.target.closest('[data-select-stage]');
        if (button) renderSelectedStage(Number(button.dataset.selectStage));
    });
    detailDialog.querySelectorAll('[data-close-damage-detail]').forEach(button => button.addEventListener('click', () => detailDialog.close()));
    detailDialog.addEventListener('close', () => {
        if (imageDialog.open) imageDialog.close();
        document.getElementById('damage-documentation-grid').replaceChildren();
        document.getElementById('damage-documentation-section').hidden = true;
        selectedReport = null;
        selectedStage = null;
        selectedPhotos = [];
    });
    document.getElementById('damage-documentation-grid').addEventListener('click', event => {
        const button = event.target.closest('[data-evidence-index]');
        if (!button || !selectedReport || !selectedReport.stages[selectedStage - 1]?.done) return;
        const photo = selectedPhotos[Number(button.dataset.evidenceIndex)];
        if (!photo) return;
        const image = document.getElementById('damage-full-image');
        image.src = photo.src;
        image.alt = photo.title;
        text('damage-image-title', photo.title);
        imageDialog.showModal();
    });
    document.getElementById('damage-close-image').addEventListener('click', () => imageDialog.close());
    imageDialog.addEventListener('close', () => document.getElementById('damage-full-image').removeAttribute('src'));
    window.addEventListener('beforeunload', () => photoUrls.forEach(url => URL.revokeObjectURL(url)));
    renderReports();
    updateFacilityOptions();
    if (openForm) formDialog.showModal();
}
