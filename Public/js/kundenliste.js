(() => {
    const form = document.getElementById('customer-search');
    const panel = document.getElementById('client-panel');
    const print = document.getElementById('print-form');
    const printButton = document.getElementById('print-button');
    const error = document.getElementById('search-error');
    const inactive = form.elements.abgemeldet;
    let results = document.getElementById('customer-results');
    let timer;
    let request;

    panel?.addEventListener('show.bs.offcanvas', event => {
        const template = document.getElementById('client-' + event.relatedTarget.dataset.client);
        const body = panel.querySelector('.offcanvas-body');
        body.replaceChildren(template.content.cloneNode(true));
        body.scrollTop = 0;
    });

    print?.addEventListener('change', () => {
        print.querySelector('[type=submit]').disabled = !print.querySelector('input:checked');
    });

    function syncFilters() {
        if (inactive) {
            const all = form.elements.s_season.value === '-1';
            if (all && !inactive.disabled) {
                inactive.dataset.previous = inactive.checked ? '1' : '0';
                inactive.checked = true;
            } else if (!all && inactive.disabled) {
                inactive.checked = inactive.dataset.previous === '1';
            }
            inactive.disabled = all;
        }
        const values = new FormData(form);
        let count = 0;
        for (const input of document.querySelectorAll('#filters [name]')) {
            if (values.get(input.name)?.trim()) count++;
        }
        document.getElementById('filter-count').textContent = count ? '(' + count + ')' : '';
    }

    async function update(url, signal) {
        try {
            const response = await fetch(url, {
                headers: { 'X-Swiff-View': 'kunden-results' },
                cache: 'no-store',
                signal
            });
            if (!response.ok) throw new Error('Search failed');
            const html = await response.text();
            if (signal.aborted) return;
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const next = doc.getElementById('customer-results');
            if (!next) {
                // A session timeout returns the login page.
                window.location.assign(url);
                return;
            }
            results.replaceWith(next);
            results = next;
            const { total, query } = next.dataset;
            document.getElementById('result-count').textContent = total;
            if (print) {
                document.getElementById('print-count').textContent = total;
                print.action = print.action.split('?')[0] + '?' + query;
                printButton.disabled = total === '0';
            }
            window.history.replaceState(null, '', url);
        } catch (reason) {
            if (signal.aborted) return;
            error.hidden = false;
            results.hidden = true;
            results.removeAttribute('aria-busy');
        }
    }

    function search(delay = 0) {
        clearTimeout(timer);
        request?.abort();
        syncFilters();
        const url = new URL(form.action);
        for (const [name, value] of new FormData(form)) {
            if (value.trim()) url.searchParams.set(name, value.trim());
        }
        // Keep the switch in sync even during the search debounce.
        const classicUrl = new URL(url);
        classicUrl.searchParams.set('view', 'classic');
        document.getElementById('classic-view').href = classicUrl.href;
        error.hidden = true;
        if (printButton) printButton.disabled = true;
        results.setAttribute('aria-busy', 'true');
        request = new AbortController();
        timer = setTimeout(() => update(url, request.signal), delay);
    }

    syncFilters();
    form.addEventListener('submit', event => {
        event.preventDefault();
        search();
    });
    form.addEventListener('input', event => {
        if (['search', 'text'].includes(event.target.type) && !event.isComposing) search(350);
    });
    form.addEventListener('change', event => {
        if (!['search', 'text'].includes(event.target.type)) search();
    });
    document.addEventListener('change', event => {
        if (event.target.name === 'size' && event.target.form === form) {
            form.requestSubmit();
            form.scrollIntoView({ block: 'start' });
        }
    });
})();
