function feedback(input, message) {
    let hint = input.parentElement.querySelector('[data-digits-feedback]');
    if (!hint) {
        hint = document.createElement('p');
        hint.dataset.digitsFeedback = '';
        hint.className = 'text-caption-sm text-error mt-1';
        hint.setAttribute('aria-live', 'polite');
        input.insertAdjacentElement('afterend', hint);
    }
    hint.textContent = message;
}

export function sanitizeDigits(input) {
    const raw = input.value;
    const cursor = input.selectionStart;
    const value = raw.replace(/[^0-9]/g, '').slice(0, input.maxLength > 0 ? input.maxLength : undefined);
    if (raw !== value) {
        input.value = value;
        if (cursor !== null) {
            const next = raw.slice(0, cursor).replace(/[^0-9]/g, '').length;
            input.setSelectionRange(next, next);
        }
    }
    const tooShort = value && input.minLength > 0 && value.length < input.minLength;
    const message = tooShort ? 'Nomor WhatsApp harus terdiri dari 11–13 digit angka (0–9).' : '';
    input.setCustomValidity(message);
    feedback(input, raw !== value ? 'Hanya angka (0–9) yang dapat dimasukkan.' : message);
}

document.addEventListener('beforeinput', event => {
    if (event.target.matches('[data-digits]') && event.data && /[^0-9]/.test(event.data) && event.cancelable) {
        event.preventDefault();
        feedback(event.target, 'Hanya angka (0–9) yang dapat dimasukkan.');
    }
});
document.addEventListener('paste', event => {
    const input = event.target;
    if (!input.matches('[data-digits]')) return;
    event.preventDefault();
    const raw = event.clipboardData.getData('text');
    input.setRangeText(raw.replace(/[^0-9]/g, ''), input.selectionStart, input.selectionEnd, 'end');
    sanitizeDigits(input);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    if (/[^0-9]/.test(raw)) feedback(input, 'Hanya angka (0–9) yang dapat dimasukkan.');
});
document.addEventListener('input', event => {
    if (event.target.matches('[data-digits]')) sanitizeDigits(event.target);
});
