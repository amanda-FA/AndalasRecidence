export function appMessage({ title, message, confirm = 'OK', cancel = false, error = false, variant = 'default' }) {
    const dialog = document.getElementById('app-message-dialog');
    const accept = document.getElementById('app-message-confirm');
    const reject = document.getElementById('app-message-cancel');
    if (!dialog || dialog.open) return Promise.resolve(false);
    document.getElementById('app-message-title').textContent = title;
    document.getElementById('app-message-text').textContent = message;
    document.getElementById('app-message-icon').textContent = error || cancel ? '!' : '✓';
    const destructive = cancel && ['danger', 'logout'].includes(variant);
    accept.classList.toggle('bg-error', destructive);
    accept.classList.toggle('text-on-error', destructive);
    accept.classList.toggle('bg-secondary', !destructive);
    accept.classList.toggle('text-on-secondary', !destructive);
    reject.classList.toggle('bg-secondary', destructive);
    reject.classList.toggle('text-on-secondary', destructive);
    reject.classList.toggle('bg-surface-container-low', !destructive);
    reject.classList.toggle('text-on-surface-variant', !destructive);
    const actions = accept.parentElement;
    if (destructive) actions.append(accept, reject); else actions.append(reject, accept);
    accept.textContent = confirm;
    reject.hidden = !cancel;
    return new Promise(resolve => {
        const finish = accepted => { dialog.returnValue = accepted ? 'yes' : ''; dialog.close(); };
        accept.onclick = () => finish(true);
        reject.onclick = () => finish(false);
        dialog.onclose = () => { resolve(dialog.returnValue === 'yes'); dialog.onclose = null; };
        dialog.returnValue = '';
        dialog.showModal();
        (cancel ? reject : accept).focus();
    });
}

const profileMenu = document.getElementById('profile-menu');
const profileToggle = document.getElementById('profile-menu-toggle');
function closeProfileMenu() {
    if (profileMenu) profileMenu.hidden = true;
    profileToggle?.setAttribute('aria-expanded', 'false');
}
profileToggle?.addEventListener('click', () => {
    profileMenu.hidden = !profileMenu.hidden;
    profileToggle.setAttribute('aria-expanded', String(!profileMenu.hidden));
});
document.addEventListener('click', async event => {
    if (!event.target.closest('[data-profile-menu]')) closeProfileMenu();
    const logout = event.target.closest('[data-logout]');
    if (!logout) return;
    event.preventDefault();
    closeProfileMenu();
    if (await appMessage({ title: 'Konfirmasi Keluar', message: 'Apakah Anda yakin ingin keluar?', confirm: 'Ya, Keluar', cancel: true, variant: 'logout' })) {
        logout.disabled = true;
        document.getElementById('logout-form').requestSubmit();
    }
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeProfileMenu();
});
const confirmedForms = new WeakSet();
window.openDeleteModal = async form => {
    if (await appMessage({ title: form.dataset.confirmTitle || 'Konfirmasi Penghapusan', message: form.dataset.confirm || 'Apakah Anda yakin ingin menghapus data ini?', confirm: 'Ya, Hapus', cancel: true, variant: 'danger' })) {
        confirmedForms.add(form);
        form.requestSubmit();
    }
};
window.closeDeleteModal = () => document.getElementById('app-message-dialog')?.close();
document.addEventListener('submit', async event => {
    const form = event.target;
    const method = (form.querySelector('input[name="_method"]')?.value || form.getAttribute('method') || 'GET').toUpperCase();
    if (method !== 'DELETE') return;
    if (confirmedForms.has(form)) { confirmedForms.delete(form); return; }
    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    if (await appMessage({ title: form.dataset.confirmTitle || 'Konfirmasi Penghapusan', message: form.dataset.confirm || 'Apakah Anda yakin ingin menghapus data ini?', confirm: form.dataset.confirmLabel || 'Ya, Hapus', cancel: true, variant: 'danger' })) {
        confirmedForms.add(form);
        form.requestSubmit(submitter);
    }
}, true);
document.addEventListener('submit', event => {
    if (!event.defaultPrevented && event.target.matches('[data-loading-form]')) {
        const button = event.submitter || event.target.querySelector('[type="submit"]');
        if (button) { button.disabled = true; button.textContent = 'Menyimpan…'; }
    }
});
document.addEventListener('click', event => {
    const open = event.target.closest('[data-open-dialog]');
    const close = event.target.closest('[data-close-dialog]');
    if (open && !open.disabled) document.getElementById(open.dataset.openDialog)?.showModal();
    if (close && !close.disabled) close.closest('dialog')?.close();
});
