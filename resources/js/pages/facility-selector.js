document.querySelectorAll('[data-facility-selector]').forEach(selector => {
    const list = selector.querySelector('[data-facility-options]');
    const all = selector.querySelector('[data-facility-all]');
    const dialog = selector.querySelector('[data-facility-dialog]');
    const name = selector.querySelector('[data-facility-name]');
    const scope = selector.querySelector('[data-kind-scope]');
    const active = selector.querySelector('[data-kind-active]');
    const error = selector.querySelector('[data-facility-error]');
    const save = selector.querySelector('[data-save-facility]');
    const choices = () => [...list.querySelectorAll('[data-facility-choice]')];
    let editing;
    function updateCount() {
        const inputs = choices(); let total = 0;
        inputs.forEach(input => {
            const qty = input.closest('[data-facility-card]').querySelector('[data-facility-quantity]');
            qty.disabled = !input.checked;
            if (input.checked) total += Math.max(0, Number(qty.value) || 0);
        });
        const enabled = inputs.filter(input => !input.disabled);
        all.checked = enabled.length > 0 && enabled.every(input => input.checked);
        all.indeterminate = enabled.some(input => input.checked) && !all.checked;
        all.disabled = !enabled.length;
        selector.querySelector('[data-facility-count]').textContent = `${inputs.filter(i => i.checked).length} jenis dipilih, ${total} unit akan disimpan`;
        selector.querySelector('[data-facility-empty]').hidden = inputs.length > 0;
    }
    all.addEventListener('change', () => { choices().filter(i => !i.disabled).forEach(i => i.checked = all.checked); updateCount(); });
    list.addEventListener('change', updateCount); list.addEventListener('input', updateCount);
    selector.querySelector('[data-add-facility]').addEventListener('click', () => {
        editing = null; name.value = ''; scope.value = selector.dataset.facilityScope; active.checked = true;
        error.hidden = true; dialog.showModal(); name.focus();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-edit-facility]'); if (!button) return;
        editing = button; name.value = button.dataset.name; scope.value = button.dataset.scope; active.checked = button.dataset.active === '1';
        error.hidden = true; dialog.showModal();
    });
    selector.querySelectorAll('[data-close-facility]').forEach(button => button.addEventListener('click', () => dialog.close()));
    save.addEventListener('click', async () => {
        if (save.disabled) return;
        error.hidden = true; save.disabled = true;
        try {
            const response = await fetch(editing ? editing.dataset.url : selector.dataset.storeUrl, {
                method: editing ? 'PUT' : 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ nama_fasilitas: name.value.trim(), lingkup: scope.value, aktif: active.checked }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Perubahan belum disimpan.');
            if (editing) {
                const card = editing.closest('[data-facility-card]');
                card.querySelector('[data-kind-name]').textContent = name.value.trim();
                editing.dataset.name = name.value.trim(); editing.dataset.scope = scope.value; editing.dataset.active = active.checked ? '1' : '0';
                const qty = card.querySelector('[data-facility-quantity]'); const input = card.querySelector('[data-facility-choice]');
                const existing = Number(card.dataset.existing || 0);
                qty.max = active.checked ? 100 : existing;
                input.disabled = !active.checked && !existing;
                if (input.disabled || ![selector.dataset.facilityScope, 'keduanya'].includes(scope.value)) { input.checked = false; card.hidden = scope.value !== selector.dataset.facilityScope && scope.value !== 'keduanya'; }
            } else if ([selector.dataset.facilityScope, 'keduanya'].includes(scope.value)) {
                let input = choices().find(i => i.value === String(data.id));
                if (!input) {
                    const fragment = selector.querySelector('[data-facility-option-template]').content.cloneNode(true);
                    input = fragment.querySelector('[data-facility-choice]'); input.value = String(data.id);
                    fragment.querySelector('[data-kind-name]').textContent = data.name;
                    fragment.querySelector('[data-facility-quantity]').name = `jumlah_fasilitas[${data.id}]`;
                    const card = fragment.querySelector('[data-facility-card]');
                    card.dataset.existing = '0';
                    const edit = document.createElement('button'); edit.type = 'button'; edit.dataset.editFacility = '';
                    edit.dataset.id = String(data.id); edit.dataset.name = data.name; edit.dataset.scope = scope.value;
                    edit.dataset.active = active.checked ? '1' : '0'; edit.dataset.url = `${selector.dataset.storeUrl}/${data.id}`;
                    edit.className = 'text-secondary text-caption-sm'; edit.textContent = 'Atur jenis fasilitas'; card.append(edit);
                    list.append(fragment);
                }
                input.checked = active.checked; input.disabled = !active.checked;
            }
            dialog.close(); updateCount();
        } catch (failure) { error.textContent = failure.message; error.hidden = false; }
        finally { save.disabled = false; }
    });
    updateCount();
});
