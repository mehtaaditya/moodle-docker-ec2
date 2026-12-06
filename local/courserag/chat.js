(function() {
    const form = document.getElementById('courserag-chat-form');
    const widget = document.getElementById('courserag-widget');
    const chat = document.getElementById('courserag-chat');
    if (!form || !widget || !chat) {
        return;
    }

    const input = document.getElementById('courserag-question');
    const messages = document.getElementById('courserag-messages');
    const submit = document.getElementById('courserag-submit');
    const status = document.getElementById('courserag-status');
    const historyWarning = document.createElement('p');
    historyWarning.className = 'courserag-history-warning';
    historyWarning.setAttribute('role', 'status');
    historyWarning.hidden = true;
    historyWarning.textContent = chat.dataset.historyWarning;
    messages.before(historyWarning);

    const storagePrefix = chat.dataset.userId && chat.dataset.courseId
        ? 'local_courserag:chat:v1:' + chat.dataset.userId + ':' + chat.dataset.courseId
        : null;
    const historyKey = storagePrefix ? storagePrefix + ':messages' : null;
    const openKey = storagePrefix ? storagePrefix + ':open' : null;
    const history = [];

    const showHistoryWarning = function() {
        historyWarning.hidden = false;
    };

    const readStorage = function(key) {
        if (!key) {
            showHistoryWarning();
            return null;
        }
        try {
            return window.sessionStorage.getItem(key);
        } catch {
            showHistoryWarning();
            return null;
        }
    };

    const writeStorage = function(key, value) {
        if (!key) {
            showHistoryWarning();
            return;
        }
        try {
            window.sessionStorage.setItem(key, value);
            if (key === historyKey) {
                historyWarning.hidden = true;
            }
        } catch {
            showHistoryWarning();
        }
    };

    const normalizeSources = function(sources) {
        if (!Array.isArray(sources)) {
            return [];
        }

        return sources.reduce(function(normalized, source) {
            if (!source || typeof source.label !== 'string' || typeof source.url !== 'string') {
                return normalized;
            }

            let target;
            try {
                target = new URL(source.url, window.location.origin);
            } catch {
                return normalized;
            }
            if (target.origin !== window.location.origin) {
                return normalized;
            }

            normalized.push({
                reference: typeof source.reference === 'string' ? source.reference : '',
                label: source.label,
                url: target.href
            });
            return normalized;
        }, []);
    };

    const normalizeHistoryEntry = function(entry) {
        if (!entry
                || !['user', 'assistant', 'error'].includes(entry.kind)
                || typeof entry.text !== 'string') {
            return null;
        }

        return {
            kind: entry.kind,
            text: entry.text,
            sources: entry.kind === 'assistant' ? normalizeSources(entry.sources) : []
        };
    };

    const addSources = function(parent, sources) {
        if (!Array.isArray(sources) || sources.length === 0) {
            return;
        }

        const heading = document.createElement('h4');
        heading.textContent = chat.dataset.sourcesLabel;
        const list = document.createElement('ul');
        sources.forEach(function(source) {
            if (!source || typeof source.label !== 'string' || typeof source.url !== 'string') {
                return;
            }
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = source.url;
            link.textContent = '[' + String(source.reference || '') + '] ' + source.label;
            item.appendChild(link);
            list.appendChild(item);
        });
        if (list.childElementCount > 0) {
            parent.append(heading, list);
            messages.scrollTop = messages.scrollHeight;
        }
    };

    if (chat.dataset.stylesheetUrl
            && !document.querySelector('link[data-courserag-styles]')) {
        const stylesheet = document.createElement('link');
        stylesheet.rel = 'stylesheet';
        stylesheet.href = chat.dataset.stylesheetUrl;
        stylesheet.dataset.courseragStyles = '';
        document.head.appendChild(stylesheet);
    }

    input.addEventListener('keydown', function(event) {
        if (event.key === 'Enter'
                && !event.shiftKey
                && !event.isComposing
                && event.keyCode !== 229) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    const renderMessage = function(entry) {
        const welcome = messages.querySelector('.courserag-welcome');
        if (welcome) {
            welcome.remove();
        }

        const label = entry.kind === 'user'
            ? chat.dataset.userLabel
            : chat.dataset.assistantLabel;
        const className = entry.kind === 'user'
            ? 'courserag-user-message'
            : entry.kind === 'error'
                ? 'courserag-error-message'
                : 'courserag-assistant-message';
        const article = document.createElement('article');
        article.className = 'courserag-message ' + className;

        const heading = document.createElement('h3');
        heading.textContent = label;
        const body = document.createElement('p');
        body.textContent = entry.text;
        article.append(heading, body);
        messages.appendChild(article);
        messages.scrollTop = messages.scrollHeight;
        if (entry.kind === 'assistant') {
            addSources(article, entry.sources);
        }
        return article;
    };

    const persistHistory = function() {
        writeStorage(historyKey, JSON.stringify(history));
    };

    const appendMessage = function(kind, text, sources) {
        const entry = normalizeHistoryEntry({kind: kind, text: text, sources: sources});
        if (!entry) {
            return null;
        }
        history.push(entry);
        const article = renderMessage(entry);
        persistHistory();
        return article;
    };

    const restoreHistory = function() {
        const stored = readStorage(historyKey);
        if (!stored) {
            return;
        }

        let entries;
        try {
            entries = JSON.parse(stored);
        } catch {
            showHistoryWarning();
            return;
        }
        if (!Array.isArray(entries)) {
            showHistoryWarning();
            return;
        }

        entries.forEach(function(entry) {
            const normalized = normalizeHistoryEntry(entry);
            if (!normalized) {
                showHistoryWarning();
                return;
            }
            history.push(normalized);
            renderMessage(normalized);
        });
    };

    const savedOpenState = readStorage(openKey);
    if (savedOpenState === 'true') {
        widget.open = true;
    }
    widget.addEventListener('toggle', function() {
        writeStorage(openKey, widget.open ? 'true' : 'false');
    });
    restoreHistory();

    form.addEventListener('submit', async function(event) {
        event.preventDefault();
        const question = input.value.trim();
        if (!question || submit.disabled) {
            return;
        }

        const requestBody = new URLSearchParams(new FormData(form)).toString();
        appendMessage('user', question);
        input.value = '';
        submit.disabled = true;
        form.setAttribute('aria-busy', 'true');
        status.textContent = chat.dataset.sending;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: requestBody
            });
            const payload = await response.json();
            if (!response.ok || typeof payload.answer !== 'string') {
                throw new Error(typeof payload.error === 'string' ? payload.error : 'The answer could not be loaded.');
            }
            appendMessage('assistant', payload.answer, normalizeSources(payload.sources));
            status.textContent = '';
        } catch (error) {
            appendMessage('error', error.message || chat.dataset.error);
            status.textContent = '';
        } finally {
            submit.disabled = false;
            form.setAttribute('aria-busy', 'false');
            input.focus();
        }
    });
})();
