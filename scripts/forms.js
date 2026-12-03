// Sends every <form data-api="..."> with fetch and shows the answer.
// data-confirm="..." asks first, in a box on the page (ui.js). data-confirm-yes names the yes button, data-confirm-danger makes it red.

function showError(form, field, text) {
    const input = field ? form.elements.namedItem(field) : null;
    const message = document.createElement('p');
    message.className = input ? 'error' : 'alert';
    message.dataset.formError = '';
    message.setAttribute('role', 'alert');
    message.textContent = text;   // textContent, so a message can never run as HTML

    if (input instanceof Element) {
        message.id = `${input.id}-error`;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', message.id);
        (input.closest('label.check, .password-wrap') ?? input).after(message);
    } else {
        form.prepend(message);
        window.toast?.(text, 'bad');
    }
}

function clearErrors(form) {
    form.querySelectorAll('[data-form-error]').forEach((message) => message.remove());
    form.querySelectorAll('[aria-invalid]').forEach((input) => {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
    });
}

document.addEventListener('submit', async (event) => {
    const form = event.target;

    if (!form.matches('form[data-api]')) {
        return;
    }

    event.preventDefault();

    if (form.dataset.confirm && !await window.askFirst({ text: form.dataset.confirm, yes: form.dataset.confirmYes, isDanger: form.dataset.confirmDanger !== undefined })) {
        return;
    }

    const buttons = form.querySelectorAll('button');
    clearErrors(form);
    buttons.forEach((button) => { button.disabled = true; });   // no double sending

    try {
        const response = await fetch(form.dataset.api, { method: 'POST', body: new FormData(form) });
        const answer = await response.json();

        if (answer.redirect) {
            window.location.assign(answer.redirect);
            return;
        }

        const errors = answer.errors ?? { '': answer.error ?? 'Something went wrong. Please try again.' };
        Object.entries(errors).forEach(([field, text]) => showError(form, field, text));
        form.querySelector('[aria-invalid]')?.focus();
    } catch {
        showError(form, '', 'The server did not answer. Please try again.');
    }

    buttons.forEach((button) => { button.disabled = false; });
});
