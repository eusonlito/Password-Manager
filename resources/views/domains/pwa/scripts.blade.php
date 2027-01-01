<template id="pwa-list">
    <ul class="pwdmngr-modal__list">
        <li class="pwdmngr-modal__list-heading">
            <span class="pwdmngr-modal__list-name">CREDENTIAL</span>
            <span class="pwdmngr-modal__list-option">USER</span>
            <span class="pwdmngr-modal__list-option">PASSWORD</span>
        </li>
    </ul>
</template>

<template id="pwa-item">
    <li class="pwdmngr-modal__list-item">
        <span class="pwdmngr-modal__list-name"></span>
        @foreach (['user', 'password'] as $type)
            <button type="button" class="pwdmngr-modal__list-option" data-credential-type="{{ $type }}" aria-label="Copy {{ $type }}">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M15.8 3h1.4a2.3 2.3 0 012.3 2.3v15a2.3 2.3 0 01-2.3 2.2H6.8a2.3 2.3 0 01-2.3-2.3v-15A2.2 2.2 0 016.8 3h1.5" stroke="#7BBFCC" stroke-width="1.5" stroke-linejoin="round"/><path d="M14.5 1.5h-5c-.7 0-1.3.5-1.3 1.2v.6c0 .7.6 1.2 1.3 1.2h5c.7 0 1.3-.5 1.3-1.2v-.6c0-.7-.6-1.2-1.3-1.2z" stroke="#7BBFCC" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </button>
        @endforeach
    </li>
</template>

<template id="pwa-warning">
    <svg width="48" height="48" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M8 41.8h32a3 3 0 002.6-4.4l-16-29.7a3 3 0 00-5.2 0l-16 29.7A3 3 0 008 41.8v0z" stroke="#F7B73B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M23.5 18.3l.5 11.5.5-11.5a.5.5 0 00-.5-.5v0a.5.5 0 00-.5.5v0z" fill="#F7B73B" stroke="#F7B73B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M24 36.6l-.7-.2-.4-.6a1.1 1.1 0 01.2-1.2l.7-.4.7.1.5.4a1.1 1.1 0 01-.1 1.5c-.3.2-.6.4-.9.4z" fill="#F7B73B"/></svg>
</template>

<template id="pwa-empty">
    <svg width="48" height="48" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M36.4 34.5a18.4 18.4 0 10-2 1.9l7.8 7.6s.7.1 1.3-.5c.6-.6.5-1.3.5-1.3l-7.6-7.7zm-2.8-.9a15.8 15.8 0 114.7-11.2c0 4.2-1.7 8.3-4.7 11.2z" fill="#4095A5"/></svg>
</template>

<template id="pwa-preloader">
    <svg width="48" height="48" viewBox="0 0 57 57" xmlns="http://www.w3.org/2000/svg" stroke="#4094a5">
                    <g fill="none" fill-rule="evenodd">
                        <g transform="translate(1 1)" stroke-width="2">
                            <circle cx="5" cy="50" r="5">
                                <animate attributeName="cy"
                                     begin="0s" dur="2.2s"
                                     values="50;5;50;50"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                                <animate attributeName="cx"
                                     begin="0s" dur="2.2s"
                                     values="5;27;49;5"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                            </circle>
                            <circle cx="27" cy="5" r="5">
                                <animate attributeName="cy"
                                     begin="0s" dur="2.2s"
                                     from="5" to="5"
                                     values="5;50;50;5"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                                <animate attributeName="cx"
                                     begin="0s" dur="2.2s"
                                     from="27" to="27"
                                     values="27;49;5;27"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                            </circle>
                            <circle cx="49" cy="50" r="5">
                                <animate attributeName="cy"
                                     begin="0s" dur="2.2s"
                                     values="50;50;5;50"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                                <animate attributeName="cx"
                                     from="49" to="49"
                                     begin="0s" dur="2.2s"
                                     values="49;5;27;49"
                                     calcMode="linear"
                                     repeatCount="indefinite" />
                            </circle>
                        </g>
                    </g>
                </svg>
</template>

<script nonce="{{ $nonce }}">
(() => {
    'use strict';

    const api = @js(request()->getBaseUrl()) + '/app/api/';
    const element = name => document.getElementById('js-pwdmngr-' + name);
    const clone = name => document.getElementById('pwa-' + name).content.firstElementChild.cloneNode(true);
    const content = element('content');
    const config = element('config');
    const search = element('search');
    const secret = element('api-secret');
    const keyInput = config.querySelector('input');
    const secretInput = secret.querySelector('input');
    const query = search.querySelector('input');
    let apiKey = '';
    let pending;

    // Discard the old PWA key without importing it into the new session.
    try {
        if (typeof JSON.parse(localStorage.getItem('credentials'))?.apikey === 'string') {
            localStorage.removeItem('credentials');
        }
    } catch {
        // Storage can be disabled. The PWA only needs memory.
    }

    function show(panel) {
        for (const section of [config, search, secret]) {
            section.classList.toggle('pwdmngr-modal__hidden', section !== panel);
        }

        content.classList.toggle('pwdmngr-modal__hidden', panel !== search);
    }

    function reset() {
        pending?.abort();
        apiKey = keyInput.value = secretInput.value = query.value = '';
        content.replaceChildren();
        show(config);
    }

    function showError(message, icon = 'warning') {
        const error = document.createElement('p');
        error.className = 'pwdmngr-modal__error';
        error.append(clone(icon), document.createTextNode(message));
        content.replaceChildren(error);
    }

    async function request(path, body) {
        pending?.abort();
        const controller = new AbortController();
        pending = controller;

        try {
            const response = await fetch(api + path, {
                method: 'POST',
                mode: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'Authorization': apiKey
                },
                body: JSON.stringify(body)
            });
            const data = await response.json();

            if (controller.signal.aborted) {
                return;
            }

            if (response.ok && data !== null) {
                return data;
            }

            if (data?.status === 'api_secret_required') {
                content.replaceChildren();
                show(secret);
                return;
            }

            showError(typeof data?.message === 'string' ? data.message : 'Request failed.');
        } catch {
            if (!controller.signal.aborted) {
                showError('Request failed.');
            }
        }
    }

    async function findCredentials(body) {
        const loader = document.createElement('div');
        loader.className = 'pwdmngr-modal__preloader';
        loader.append(clone('preloader'));
        content.replaceChildren(loader);

        const items = await request('search', body);
        if (items === undefined) {
            return;
        }
        if (!Array.isArray(items)) {
            return showError('Unexpected response.');
        }
        if (!items.length) {
            return showError('No results :(', 'empty');
        }

        const list = clone('list');
        for (const item of items) {
            if (!Number.isSafeInteger(item?.id) || item.id < 1 || typeof item.name !== 'string') {
                return showError('Unexpected response.');
            }

            const row = clone('item');
            row.querySelector('.pwdmngr-modal__list-name').textContent = item.name;

            for (const button of row.querySelectorAll('[data-credential-type]')) {
                button.addEventListener('click', () => copy(button, item.id));
            }

            list.append(row);
        }
        content.replaceChildren(list);
    }

    function clipboard(text) {
        const field = document.createElement('textarea');
        field.className = 'pwdmngr-modal__clipboard';
        field.value = text;
        document.body.append(field);

        try {
            field.select();
            field.setSelectionRange(0, text.length);
            return document.execCommand('copy');
        } finally {
            field.remove();
        }
    }

    async function copy(button, id) {
        const data = await request(id + '/payload/' + button.dataset.credentialType);
        if (data === undefined || !button.isConnected) {
            return;
        }

        try {
            const bytes = typeof data.value === 'string' ? atob(data.value).split('\\x').join('') : '';
            if (!/^(?:[\da-f]{2})+$/i.test(bytes) || !clipboard(decodeURIComponent(bytes.replace(/../g, '%$&')))) {
                return showError('Could not copy the value.');
            }
        } catch {
            return showError('Could not copy the value.');
        }

        const icon = button.firstElementChild;
        button.disabled = true;
        button.textContent = 'Copied!';
        setTimeout(() => {
            button.replaceChildren(icon);
            button.disabled = false;
        }, 1000);
    }

    element('config-submit').addEventListener('click', () => {
        const key = keyInput.value.trim();
        reset();
        if (key) {
            apiKey = key;
            show(search);
        }
    });

    element('search-submit').addEventListener('click', () => {
        if (apiKey && query.value) {
            findCredentials({ q: query.value });
        }
    });

    element('api-secret-submit').addEventListener('click', () => {
        const apiSecret = secretInput.value;
        secretInput.value = '';
        show(search);
        findCredentials({ q: query.value, api_secret: apiSecret });
    });

    element('menu').addEventListener('click', event => {
        event.preventDefault();
        pending?.abort();
        secretInput.value = keyInput.value = '';
        content.replaceChildren();
        show(apiKey && !config.classList.contains('pwdmngr-modal__hidden') ? search : config);
    });

    element('home').addEventListener('click', event => {
        event.preventDefault();
        secretInput.value = keyInput.value = '';
        show(apiKey ? search : config);
    });

    window.addEventListener('pagehide', reset);
    reset();
})();
</script>
