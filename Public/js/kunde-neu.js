(() => {
    const form = document.getElementById('saveNewClientForm');
    const message = document.getElementById('meldung');
    const submit = form.querySelector('[type=submit]');
    const classic = form.classList.contains('classic-client');
    const values = () => new URLSearchParams(new FormData(form)).toString();
    let savedValues = values();

    // Warn before leaving, including when switching to the other view.
    window.addEventListener('beforeunload', event => {
        if (values() === savedValues) return;
        event.preventDefault();
        event.returnValue = '';
    });

    function clearError(field) {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
        document.getElementById(field.id + '-error')?.remove();
    }

    function showMessage(text, kind) {
        message.textContent = text;
        message.className = classic ? 'card-panel' : 'alert alert-' + kind;
        message.hidden = false;
        message.focus();
    }

    function showErrors(result) {
        const errors = result.fehler.split(/<br\s*\/?>/i).filter(Boolean);
        const names = result.fehlerInput || [];
        showMessage(errors.join('\n'), 'danger');
        names.forEach((name, index) => {
            const field = form.elements.namedItem(name);
            if (!field) return;
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            if (classic || !errors[index]) return;
            const hint = document.createElement('div');
            hint.id = field.id + '-error';
            hint.className = 'invalid-feedback';
            hint.textContent = errors[index];
            field.setAttribute('aria-describedby', hint.id);
            field.after(hint);
        });
    }

    form.addEventListener('input', event => {
        if (event.target.classList.contains('is-invalid')) clearError(event.target);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        const submitted = values();
        form.querySelectorAll('.is-invalid').forEach(clearError);
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        message.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new URLSearchParams(submitted)
            });
            if (!response.ok) throw new Error('Save failed');
            const result = await response.json();
            if (result.fehler) {
                showErrors(result);
            } else if (result.info) {
                if (result.saved) savedValues = submitted;
                showMessage(result.info, result.saved ? 'success' : 'warning');
            } else {
                throw new Error('Unexpected response');
            }
        } catch (error) {
            showMessage('Speichern konnte nicht bestätigt werden. Bitte vor einem erneuten Versuch die Kundenliste prüfen.', 'danger');
        } finally {
            form.removeAttribute('aria-busy');
            submit.disabled = false;
        }
    });
})();
