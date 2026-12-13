function automaticEnd(start, unit, days = 1) {
    const [year, month, day] = start.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));
    if (!Number.isFinite(date.getTime())) return '';
    if (unit === 'hari') {
        date.setUTCDate(day + Math.max(1, Number(days) || 1));
    } else {
        date.setUTCDate(1);
        if (unit === 'bulan') date.setUTCMonth(month);
        else date.setUTCFullYear(year + 1);
        const lastDay = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0)).getUTCDate();
        date.setUTCDate(Math.min(day, lastDay));
    }
    return date.toISOString().slice(0, 10);
}

document.querySelectorAll('[data-registration-schedule]').forEach(form => {
    const start = form.elements.tanggal_masuk;
    const end = form.elements.rencana_keluar;
    const save = document.querySelector('[data-registration-assignment] button[type="submit"]');
    const initiallyDisabled = save?.disabled;
    const appliedStart = start.value;
    const appliedEnd = end.value;
    const requireAppliedDates = () => {
        if (save) save.disabled = initiallyDisabled || start.value !== appliedStart || end.value !== appliedEnd;
    };
    end.min = automaticEnd(start.value, 'hari');
    start.addEventListener('change', () => {
        if (!start.value) return;
        end.value = automaticEnd(start.value, form.dataset.scheduleUnit, form.dataset.scheduleDays);
        end.min = automaticEnd(start.value, 'hari');
        requireAppliedDates();
    });
    start.addEventListener('input', requireAppliedDates);
    end.addEventListener('input', requireAppliedDates);
});
