(function() {
    const form = document.getElementById('courserag-chat-form');
    if (!form) {
        return;
    }

    const input = document.getElementById('courserag-question');
    const messages = document.getElementById('courserag-messages');
    const submit = document.getElementById('courserag-submit');
    const status = document.getElementById('courserag-status');
    const chat = document.getElementById('courserag-chat');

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

    const addMessage = function(label, text, className) {
        const welcome = messages.querySelector('.courserag-welcome');
        if (welcome) {
            welcome.remove();
        }

        const article = document.createElement('article');
        article.className = 'courserag-message ' + className;

        const heading = document.createElement('h3');
        heading.textContent = label;
        const body = document.createElement('p');
        body.textContent = text;
        article.append(heading, body);
        messages.appendChild(article);
        messages.scrollTop = messages.scrollHeight;
        return article;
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
            const target = new URL(source.url, window.location.origin);
            if (target.origin !== window.location.origin) {
                return;
            }
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = target.href;
            link.textContent = '[' + String(source.reference || '') + '] ' + source.label;
            item.appendChild(link);
            list.appendChild(item);
        });
        if (list.childElementCount > 0) {
            parent.append(heading, list);
            messages.scrollTop = messages.scrollHeight;
        }
    };

    form.addEventListener('submit', async function(event) {
        event.preventDefault();
        const question = input.value.trim();
        if (!question || submit.disabled) {
            return;
        }

        const requestBody = new URLSearchParams(new FormData(form)).toString();
        addMessage(chat.dataset.userLabel, question, 'courserag-user-message');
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
            const article = addMessage(chat.dataset.assistantLabel, payload.answer, 'courserag-assistant-message');
            addSources(article, payload.sources);
            status.textContent = '';
        } catch (error) {
            addMessage(chat.dataset.assistantLabel, error.message || chat.dataset.error, 'courserag-error-message');
            status.textContent = '';
        } finally {
            submit.disabled = false;
            form.setAttribute('aria-busy', 'false');
            input.focus();
        }
    });
})();
