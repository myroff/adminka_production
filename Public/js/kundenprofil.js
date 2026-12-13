(() => {
    'use strict';
    const byId = id => document.getElementById(id);
    const profile = byId('profile');
    const {admin, client} = profile.dataset;
    const editor = byId('editor');
    const form = byId('edit-form');
    const body = byId('edit-body');
    const save = byId('save');
    const cancel = byId('cancel');
    const error = byId('edit-error');
    let action, initial, timer, request, pending = false;
    const values = () => {
        const data = new URLSearchParams(new FormData(form));
        // Search terms are not part of the customer record.
        for (const key of ['vorname', 'name', 'q', 'kurName', 'wochentag', 'kurAlter', 'kurKlasse']) data.delete(key);
        return data;
    };
    const dirty = () => editor.open && initial !== values().toString();
    const storageKey = 'swiff-saved-' + client;

    if (document.referrer) {
        const previous = new URL(document.referrer);
        if (previous.origin === location.origin && ['kundenListe', 'kundenBearbeitenListe'].some(
            name => previous.pathname === new URL(admin + name, location.href).pathname
        )) byId('back-list').href = previous.href;
    }

    const tabs = profile.querySelectorAll('[data-bs-toggle="tab"]');
    function restoreTab() {
        const tab = Array.from(tabs).find(item => item.dataset.bsTarget === location.hash);
        if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
    }
    restoreTab();
    window.addEventListener('hashchange', restoreTab);
    profile.querySelectorAll('[data-show-tab]').forEach(button => {
        button.addEventListener('click', () => {
            const tab = byId('tab-' + button.dataset.showTab);
            bootstrap.Tab.getOrCreateInstance(tab).show();
            tab.focus();
            tab.scrollIntoView({block: 'nearest'});
        });
    });
    profile.addEventListener('shown.bs.tab', event => {
        history.replaceState(null, '', event.target.dataset.bsTarget);
    });
    function openSeason(season) {
        const url = new URL(location.href);
        url.searchParams.set('season', season);
        url.hash = 'kurse';
        if (url.href === location.href) location.reload();
        else location.replace(url);
    }
    byId('course-season')?.addEventListener('change', event => openSeason(event.target.value));
    try {
        const message = sessionStorage.getItem(storageKey);
        if (message) {
            sessionStorage.removeItem(storageKey);
            byId('saved').textContent = message;
            byId('saved').hidden = false;
            setTimeout(() => byId('saved').hidden = true, 4500);
        }
    } catch { /* Storage is optional. */ }

    function warn(message, id) {
        error.textContent = message;
        if (id) {
            const link = document.createElement('a');
            link.href = admin + 'kundeBearbeitenById/' + encodeURIComponent(id);
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = 'Kunden öffnen';
            error.append(' ', link);
        }
        error.hidden = false;
        error.scrollIntoView({block: 'nearest'});
    }

    async function post(endpoint, data, signal) {
        const response = await fetch(endpoint === 'profile' ? location.pathname : admin + endpoint, {
            method: 'POST', body: new URLSearchParams(data), signal
        });
        if (!response.ok || response.redirected) throw new Error();
        return response.json();
    }

    function stopSearch() {
        clearTimeout(timer);
        request?.abort();
    }

    function search(target, endpoint, data, render) {
        stopSearch();
        const controller = new AbortController();
        request = controller;
        target.textContent = 'Suche läuft …';
        timer = setTimeout(async () => {
            try {
                const rows = await post(endpoint, data, controller.signal);
                if (controller.signal.aborted) return;
                if (!Array.isArray(rows)) throw new Error();
                target.textContent = rows.length ? '' : 'Keine Treffer.';
                render(rows);
            } catch {
                if (!controller.signal.aborted) target.textContent = 'Suche fehlgeschlagen. Bitte die Eingabe erneut prüfen.';
            }
        }, 250);
    }

    function referral() {
        const result = byId('referral-results');
        const inputs = Array.from(body.querySelectorAll('input[type=search]'));
        function choose(id, label) {
            stopSearch();
            form.elements.updateItemTable_Form_Value.value = id;
            byId('referral-name').textContent = label;
            result.replaceChildren();
            for (const input of inputs) input.value = '';
        }
        byId('clear-referral').onclick = () => choose('', 'Keine Empfehlung');
        for (const input of inputs) {
            input.onkeydown = event => { if (event.key === 'Enter') event.preventDefault(); };
            input.oninput = update;
        }
        function update() {
            stopSearch();
            result.replaceChildren();
            if (!inputs.some(input => input.value.trim())) return;
            const filters = {referralSearch: 1};
            for (const input of inputs) filters[input.name] = input.value.trim();
            search(result, 'profile', filters, rows => {
                for (const row of rows.slice(0, 50)) {
                    const button = document.createElement('button');
                    button.className = 'list-group-item list-group-item-action';
                    button.type = 'button';
                    const name = [row.vorname, row.name, '·', row.kundenNummer].join(' ');
                    button.textContent = [name, '·', row.strasse, row.strNr, row.plz, row.stadt].join(' ');
                    button.onclick = () => choose(row.kndId, name);
                    result.append(button);
                }
                if (rows.length > 50) result.append('Weitere Treffer vorhanden. Bitte die Suche eingrenzen.');
            });
        }
    }

    function coursePicker() {
        const fields = form.elements;
        const adding = action === 'ajaxAddKursToKunde';
        const options = byId('course-options');
        if (adding) {
            fields.isSonderPreisSet.onchange = event => {
                const fieldset = body.querySelector('fieldset');
                fieldset.disabled = fieldset.hidden = !event.target.checked;
            };
        } else fields.search_season.value = fields.oldSeasonId.value;

        const keys = ['search_season', 'kurName', 'wochentag', 'kurAlter', 'kurKlasse'];
        function update() {
            save.disabled = true;
            const data = {format: 'json'};
            for (const key of keys) data[key] = fields[key].value.trim();
            if (!data.search_season) {
                options.textContent = 'Bitte eine Saison wählen.';
                return;
            }
            search(options, 'ajaxKursSelectorUpdate', data, rows => {
                for (const row of rows) {
                    const label = document.createElement('label');
                    label.className = 'list-group-item list-group-item-action';
                    const radio = document.createElement('input');
                    radio.type = 'radio';
                    radio.name = adding ? 'kurId' : 'newKurId';
                    radio.value = row.kurId;
                    radio.className = 'form-check-input me-2';
                    radio.required = true;
                    radio.onchange = () => {
                        save.disabled = false;
                        if (!adding) return;
                        const date = new Date();
                        const today = new Date(date - date.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
                        fields.von.value = row.date_start >= today ? row.date_start : '';
                        fields.bis.value = row.date_end;
                    };
                    const details = document.createElement('small');
                    details.className = 'd-block text-body-secondary';
                    const range = (min, max) => Number(max) > Number(min) ? min + '–' + max : min;
                    details.textContent = [
                        [row.vorname, row.name].join(' '), row.schedule, row.kurPreis + ' €',
                        range(row.kurMinAlter, row.kurMaxAlter) + ' Jahre',
                        'Klasse ' + range(row.kurMinKlasse, row.kurMaxKlasse)
                    ].join(' · ');
                    const capacity = document.createElement('span');
                    const free = row.maxKnd - row.kunden_in_kurs;
                    capacity.textContent = ' · ' + (row.kunden_in_kurs || 0) + '/' + row.maxKnd + ' Plätze belegt';
                    if (free <= 2) capacity.className = free <= 0 ? 'text-danger-emphasis' : 'text-warning-emphasis';
                    label.append(radio, row.kurName, capacity, details);
                    options.append(label);
                }
            });
        }
        for (const key of keys) {
            fields[key].oninput = update;
            if (fields[key].tagName === 'INPUT') fields[key].onkeydown = event => {
                if (event.key === 'Enter') event.preventDefault();
            };
        }
        update();
    }

    profile.addEventListener('click', event => {
        const button = event.target.closest('[data-edit]');
        if (!button) return;
        action = button.dataset.action;
        const picker = button.hasAttribute('data-picker');
        byId('edit-title').textContent = button.dataset.edit;
        save.textContent = button.dataset.danger || (action === 'ajaxChangeKursReallyDo' ? 'Wechsel prüfen' : 'Speichern');
        save.className = button.dataset.danger ? 'btn btn-danger' : 'btn btn-primary';
        error.hidden = true;
        save.disabled = false;
        editor.classList.toggle('wide', picker);
        body.replaceChildren(button.nextElementSibling.content.cloneNode(true));
        if (picker) {
            body.prepend(byId('course-picker').content.cloneNode(true));
            coursePicker();
        }
        if (byId('referral-results')) referral();
        initial = values().toString();
        editor.showModal();
        const input = body.querySelector('input:not([type=hidden]), textarea, select');
        (input || cancel).focus();
        if (input?.type === 'text') input.select();
    });

    cancel.onclick = closeEditor;
    function closeEditor() {
        if (!pending && (!dirty() || confirm('Ungespeicherte Änderungen verwerfen?'))) editor.close();
    }
    editor.oncancel = event => { event.preventDefault(); closeEditor(); };
    editor.onclose = () => {
        if (editor.open) return;
        stopSearch();
        body.replaceChildren();
    };
    window.addEventListener('beforeunload', event => {
        if (dirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    function plain(text) {
        return typeof text === 'string' ? text.replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]*>/g, '').trim() : '';
    }

    form.onsubmit = async event => {
        event.preventDefault();
        if (pending || save.disabled) return;
        const data = values();
        data.set('kndId', client);
        const adding = action === 'ajaxAddKursToKunde';
        const changing = action === 'ajaxChangeKursReallyDo';
        if (adding || changing) data.set(adding ? 'seasonId' : 'newSeasonId', data.get('search_season'));
        if (adding && data.get('von') > data.get('bis')) return warn('Das Enddatum liegt vor dem Startdatum.');
        if ((action === 'profile' || action === 'ajaxBankDatesUpdate') && !dirty()) return editor.close();
        error.hidden = true;
        pending = save.disabled = cancel.disabled = true;
        const controls = Array.from(body.querySelectorAll('input, textarea, select')).filter(el => !el.disabled);
        controls.forEach(el => el.disabled = true);
        try {
            if (changing) {
                const preview = await post('ajaxChangeKursInfo', data);
                if (preview.status !== 'ok') return warn(plain(preview.message) || 'Kurswechsel konnte nicht geprüft werden.');
                if (!confirm('Kurs wirklich wechseln?\n\nVon\n' + plain(preview.message.oldKur) + '\n\nNach\n' + plain(preview.message.newKur))) return;
            }
            const result = await post(action, data);
            const legacy = ['ajaxKursVomKundeEntfernen', 'ajaxUpdateKursToKunde'].includes(action);
            if (legacy ? result.fehler || typeof result.info !== 'string' : result.status !== 'ok') {
                return warn(plain(result.fehler || result.message || result.info || result.status) || 'Änderung fehlgeschlagen.', result.duplicateId);
            }
            editor.close();
            if (action === 'ajaxDeleteKunde') return location.assign(admin + 'kundenBearbeitenListe');
            try {
                sessionStorage.setItem(storageKey, changing ? 'Bitte den Kurswechsel und die Rechnungen prüfen.' : 'Änderung gespeichert.');
            } catch { /* Storage is optional. */ }
            if (adding || changing) openSeason(data.get('search_season'));
            else location.reload();
        } catch {
            warn('Speichern konnte nicht bestätigt werden. Bitte vor einem erneuten Versuch die Kundendaten prüfen.');
        } finally {
            pending = save.disabled = cancel.disabled = false;
            controls.forEach(el => el.disabled = false);
        }
    };
})();
