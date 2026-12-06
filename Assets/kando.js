/* KanDo 1.0.0: a command modal for Kanboard. Contract: README.md, "Adding commands". */
(function () {
    'use strict';

    var CONTRACT = 1;
    var ID_PATTERN = /^[a-z0-9]+(-[a-z0-9]+)*(\.[a-z0-9]+(-[a-z0-9]+)*)+$/;
    var RESERVED = ['kando.', 'core.'];
    var ICON_PATTERN = /^[a-z0-9-]{1,40}$/;
    var DEBOUNCE = 150;
    var COMMAND_LIMIT = 20;
    var EMPTY_LIMIT = 60;
    var IS_MAC = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent);

    var configNode = document.getElementById('kando-config');
    var config = null;
    try { config = configNode ? JSON.parse(configNode.textContent) : null; } catch (e) { config = null; }

    // Insertion order is the display order. Ids always hold a dot, so they are never array indexes and keep their place.
    var registry = Object.create(null);
    var queued = Array.isArray(window.KanDo) ? window.KanDo : [];

    function warn(message, command) {
        if (window.console && console.warn) { console.warn('KanDo: ' + message, command); }
    }

    // A same-site link: starts with ? or a single /. A browser drops tabs and line breaks and reads a backslash as a
    // slash, so control characters and backslashes are refused anywhere in the link, and the resolved link must stay
    // on this origin.
    function safeUrl(url) {
        if (typeof url !== 'string' || url === '' || /[\u0000-\u001f\u007f\\]/.test(url)) { return false; }
        if (!(url.charAt(0) === '?' || (url.charAt(0) === '/' && url.charAt(1) !== '/'))) { return false; }
        try {
            if (typeof URL === 'function' && window.location && window.location.href) {
                return new URL(url, window.location.href).origin === window.location.origin;
            }
        } catch (e) { return false; }
        return true;
    }

    function register(command) {
        try {
            return registerOne(command);
        } catch (e) {
            warn('a command could not be read (' + (e && e.message ? e.message : e) + ')');
            return false;
        }
    }

    function registerOne(command) {
        if (!command || typeof command !== 'object') { warn('a command must be an object', command); return false; }
        var id = command.id;
        if (typeof id !== 'string' || !ID_PATTERN.test(id)) { warn('bad id', command); return false; }
        for (var i = 0; i < RESERVED.length; i++) {
            if (id.indexOf(RESERVED[i]) === 0) { warn('reserved id prefix', command); return false; }
        }
        if (registry[id]) { warn('id already taken, the first command stays', command); return false; }
        if (typeof command.title !== 'string' || command.title.trim() === '') { warn('a title is required', command); return false; }
        var hasRun = typeof command.run === 'function';
        var hasUrl = command.url !== undefined;
        if (hasRun === hasUrl) { warn('give exactly one of run or url', command); return false; }
        if (hasUrl && !safeUrl(command.url)) { warn('url must start with ? or /', command); return false; }
        if (command.when !== undefined && typeof command.when !== 'function') { warn('when must be a function', command); return false; }
        registry[id] = {
            id: id,
            title: command.title.trim(),
            group: typeof command.group === 'string' && command.group.trim() !== '' ? command.group.trim() : null,
            keywords: Array.isArray(command.keywords) ? command.keywords.filter(function (k) { return typeof k === 'string'; }) : [],
            icon: typeof command.icon === 'string' && ICON_PATTERN.test(command.icon) ? command.icon : '',
            run: hasRun ? command.run : null,
            url: hasUrl ? command.url : null,
            when: command.when || null,
            source: 'browser'
        };
        return true;
    }

    function unregister(id) {
        if (typeof id !== 'string' || !registry[id]) { return false; }
        delete registry[id];
        return true;
    }

    var api = {
        contract: CONTRACT,
        version: '1.0.0',
        register: register,
        push: function () {
            for (var i = 0; i < arguments.length; i++) { register(arguments[i]); }
            return Object.keys(registry).length;
        },
        unregister: unregister,
        open: function (text) { open(typeof text === 'string' ? text : ''); },
        close: function () { close(); }
    };
    window.KanDo = api;
    queued.forEach(function (c) { register(c); });

    if (!config) {
        // Signed out, or a page without the layout. The API still works so skins never throw.
        // Settings page: the focus color picker previews itself, so the fields on that page show the chosen border at once.
    var focusPicker = document.getElementById('form-kando_focus');
    if (focusPicker && focusPicker.form) {
        var previewFocus = function () { focusPicker.form.style.setProperty('--kando-focus', focusPicker.value); };
        focusPicker.addEventListener('input', previewFocus);
        previewFocus();
    }

    document.dispatchEvent(new CustomEvent('kando:ready', { detail: { contract: CONTRACT } }));
        return;
    }

    var S = config.strings;
    var params = new URLSearchParams(window.location.search);
    var context = {
        projectId: parseInt(params.get('project_id'), 10) || 0,
        taskId: parseInt(params.get('task_id'), 10) || 0
    };

    // State. The DOM and the server commands are built on first open.
    var root = null, dialog = null, input = null, listbox = null, live = null, grip = null;
    var VISIBLE_ROWS = 8;
    var HEIGHT_KEY = 'kando.listHeight';
    var userHeight = null;
    try { userHeight = parseInt(window.localStorage.getItem(HEIGHT_KEY), 10) || null; } catch (e) { userHeight = null; }
    var serverCommands = null, commandsRequest = null, signedOut = false;
    var searchTimer = null, searchController = null, searchSeq = 0;
    var remote = { tasks: [], projects: [], query: null, error: false, loading: false };
    var items = [];
    var active = -1;
    var opener = null;
    var uid = 0;

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') { node.textContent = attrs[k]; } else if (k === 'className') { node.className = attrs[k]; } else { node.setAttribute(k, attrs[k]); }
        });
        (children || []).forEach(function (c) { if (c) { node.appendChild(c); } });
        return node;
    }

    function icon(name) {
        return el('i', { className: 'fa fa-fw fa-' + (ICON_PATTERN.test(name || '') ? name : 'angle-right'), 'aria-hidden': 'true' });
    }

    function build() {
        input = el('input', {
            type: 'text', className: 'kando-input', role: 'combobox', 'aria-expanded': 'false', 'aria-autocomplete': 'list',
            'aria-controls': 'kando-listbox', 'aria-label': S.placeholder, placeholder: S.placeholder,
            autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', enterkeyhint: 'go'
        });
        listbox = el('div', { id: 'kando-listbox', className: 'kando-list', role: 'listbox', 'aria-label': S.label, tabindex: '0' });
        grip = el('div', { className: 'kando-grip', 'aria-hidden': 'true', title: S.resize || 'Drag to resize' });
        live = el('div', { className: 'kando-live', role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true' });
        dialog = el('div', { className: 'kando-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': S.label }, [
            el('div', { className: 'kando-bar' }, [icon('search'), input]),
            listbox,
            grip,
            live
        ]);
        root = el('div', { className: 'kando-root', hidden: '' }, [el('div', { className: 'kando-backdrop' }), dialog]);
        document.body.appendChild(root);

        input.addEventListener('input', onInput);
        input.addEventListener('keydown', onKey);
        listbox.addEventListener('keydown', onKey);
        grip.addEventListener('pointerdown', startResize);
        grip.addEventListener('dblclick', function () { userHeight = null; saveHeight(); applyHeight(); });
        root.querySelector('.kando-backdrop').addEventListener('click', close);
        dialog.addEventListener('keydown', trapFocus);
        listbox.addEventListener('mousedown', function (e) { e.preventDefault(); });
        listbox.addEventListener('click', function (e) {
            var option = e.target.closest('[role="option"]');
            if (option) { run(parseInt(option.getAttribute('data-index'), 10), e.metaKey || e.ctrlKey); }
        });
        listbox.addEventListener('mousemove', function (e) {
            var option = e.target.closest('[role="option"]');
            if (option) { setActive(parseInt(option.getAttribute('data-index'), 10), false); }
        });
    }

    function isOpen() { return root && !root.hasAttribute('hidden'); }

    function open(text) {
        if (!root) { build(); }
        if (!isOpen()) {
            opener = document.activeElement;
            root.removeAttribute('hidden');
            document.documentElement.classList.add('kando-open');
        }
        input.value = text || '';
        loadCommands();
        input.focus();
        var end = input.value.length;
        input.setSelectionRange(end, end);
        query();
    }

    function close() {
        if (!isOpen()) { return; }
        root.setAttribute('hidden', '');
        document.documentElement.classList.remove('kando-open');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        if (searchController) { searchController.abort(); }
        clearTimeout(searchTimer);
        var back = opener;
        opener = null;
        if (back && typeof back.focus === 'function' && document.contains(back)) { back.focus(); }
    }

    function trapFocus(e) {
        if (e.key !== 'Tab') { return; }
        // Tab order: the search field, then the list.
        var stops = items.length ? [input, listbox] : [input];
        var at = stops.indexOf(document.activeElement);
        e.preventDefault();
        stops[(at + (e.shiftKey ? stops.length - 1 : 1)) % stops.length].focus();
    }

    function getJson(url, signal) {
        return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, signal: signal })
            .then(function (r) {
                var type = r.headers.get('Content-Type') || '';
                if (!r.ok || type.indexOf('json') === -1) {
                    var failure = new Error('HTTP ' + r.status);
                    failure.status = r.status;
                    throw failure;
                }
                return r.json();
            });
    }

    function withContext(url) {
        if (context.projectId) { url += '&project_id=' + context.projectId; }
        if (context.taskId) { url += '&task_id=' + context.taskId; }
        return url;
    }

    // A failure leaves serverCommands null, so the next open asks again. An expired session (401) is remembered so the
    // modal can offer a way back in.
    function loadCommands() {
        if (serverCommands || commandsRequest) { return; }
        commandsRequest = getJson(withContext(config.commands))
            .then(function (data) { signedOut = false; serverCommands = Array.isArray(data.commands) ? data.commands : []; })
            .catch(function (err) {
                if (err && err.status === 401) { signedOut = true; return; }
                // A project the user cannot open answers 403. Retry once without the page context.
                return getJson(config.commands).then(function (data) { signedOut = false; serverCommands = Array.isArray(data.commands) ? data.commands : []; })
                    .catch(function (err2) {
                        if (err2 && err2.status === 401) { signedOut = true; }
                        remote.error = true;
                    });
            })
            .then(function () { commandsRequest = null; if (isOpen()) { render(); } });
    }

    function onInput() {
        query();
    }

    // Commands filter at once. Tasks and projects come from the server 150 ms after the last keystroke, and each
    // keystroke cancels the request before it.
    function query() {
        var q = input.value.trim();
        clearTimeout(searchTimer);
        if (searchController) { searchController.abort(); searchController = null; }
        remote.loading = true;
        render();
        searchTimer = setTimeout(function () { search(q); }, q === '' && remote.query === null ? 0 : DEBOUNCE);
    }

    function search(q) {
        var seq = ++searchSeq;
        searchController = typeof AbortController === 'function' ? new AbortController() : null;
        getJson(config.search + '&q=' + encodeURIComponent(q), searchController ? searchController.signal : undefined)
            .then(function (data) {
                if (seq !== searchSeq) { return; }
                signedOut = false;
                remote = { tasks: data.tasks || [], projects: data.projects || [], query: q, error: false, loading: false };
                render();
            })
            .catch(function (err) {
                if (seq !== searchSeq || (err && err.name === 'AbortError')) { return; }
                if (err && err.status === 401) { signedOut = true; }
                remote = { tasks: [], projects: [], query: q, error: true, loading: false };
                render();
            });
    }

    function terms(q) { return q.toLowerCase().split(/\s+/).filter(Boolean); }

    function score(command, words, ctx) {
        if (command.when) {
            try { if (!command.when(ctx)) { return -1; } } catch (e) { warn('when() threw', e); return -1; }
        }
        if (!words.length) { return 1; }
        var title = command.title.toLowerCase();
        var hay = [title, (command.group || '').toLowerCase()].concat(command.keywords.map(function (k) { return String(k).toLowerCase(); })).join(' ');
        for (var i = 0; i < words.length; i++) { if (hay.indexOf(words[i]) === -1) { return -1; } }
        var phrase = words.join(' ');
        return title === phrase ? 4 : title.indexOf(phrase) === 0 ? 3 : title.indexOf(phrase) !== -1 ? 2 : 1;
    }

    function ctxFor(q, newTab) {
        return { projectId: context.projectId, taskId: context.taskId, query: q, newTab: !!newTab, close: close };
    }

    function render() {
        var q = input.value.trim();
        var words = terms(q);
        var ctx = ctxFor(q, false);
        var groups = [];
        var byGroup = {};
        function push(groupName, item) {
            if (!byGroup[groupName]) { byGroup[groupName] = []; groups.push(groupName); }
            byGroup[groupName].push(item);
        }

        var commands = (serverCommands || []).map(function (c) {
            return { id: c.id, title: c.title, group: c.group || S.commands, keywords: c.keywords || [], icon: c.icon, url: c.url, run: null, when: null };
        }).concat(Object.keys(registry).map(function (id) {
            var c = registry[id];
            return { id: c.id, title: c.title, group: c.group || S.commands, keywords: c.keywords, icon: c.icon, url: c.url, run: c.run, when: c.when };
        }));

        var projectsGroup = S.projects;
        var matched = [];
        commands.forEach(function (c, i) {
            var s = score(c, words, ctx);
            if (s >= 0) { matched.push({ c: c, s: s, i: i }); }
        });
        if (words.length) {
            matched.sort(function (a, b) { return b.s - a.s || a.i - b.i; });
            matched = matched.slice(0, COMMAND_LIMIT);
        } else {
            // The project list is not drawn without a query (see below), so it must not use up the slots.
            matched = matched.filter(function (m) { return m.c.group !== projectsGroup; }).slice(0, EMPTY_LIMIT);
        }
        // Projects are already in the command list, so the server's project matches only add ones it cut.
        var shown = {};
        matched.forEach(function (m) {
            if (!words.length && m.c.group === projectsGroup) { return; }
            shown[m.c.url] = true;
            push(m.c.group, { kind: 'command', title: m.c.title, icon: m.c.icon, url: m.c.url, run: m.c.run, meta: '' });
        });

        if (remote.query === q) {
            remote.tasks.forEach(function (t) {
                push(S.tasks, { kind: 'task', title: t.title, icon: t.open ? 'square-o' : 'check-square-o', url: t.url, meta: '#' + t.id + ' · ' + t.project_name });
            });
            remote.projects.forEach(function (p) {
                if (!shown[p.url]) { push(projectsGroup, { kind: 'project', title: p.name, icon: 'columns', url: p.url, meta: '' }); }
            });
        }

        // Tasks sit first while searching, since that is what most queries are for.
        if (words.length && byGroup[S.tasks]) {
            groups = [S.tasks].concat(groups.filter(function (g) { return g !== S.tasks; }));
        }

        // An expired session answers 401 to every request, so the way back in comes first.
        if (signedOut && safeUrl(config.login)) {
            groups = [S.signin];
            byGroup = {};
            byGroup[S.signin] = [{ kind: 'command', title: S.signin, icon: 'sign-in', url: config.login, run: null, meta: '' }];
        }

        items = [];
        listbox.textContent = '';
        groups.forEach(function (name) {
            var headingId = 'kando-g' + (++uid);
            var group = el('div', { role: 'group', className: 'kando-group', 'aria-labelledby': headingId }, [
                el('div', { id: headingId, className: 'kando-heading', role: 'presentation', text: name })
            ]);
            byGroup[name].forEach(function (item) {
                var index = items.length;
                item.id = 'kando-o' + index;
                items.push(item);
                var option = el('div', { id: item.id, role: 'option', className: 'kando-option', 'aria-selected': 'false', 'data-index': String(index) }, [
                    icon(item.icon),
                    el('span', { className: 'kando-title', text: item.title }),
                    item.meta ? el('span', { className: 'kando-meta', text: item.meta }) : null
                ]);
                group.appendChild(option);
            });
            listbox.appendChild(group);
        });

        var count = items.length;
        input.setAttribute('aria-expanded', count ? 'true' : 'false');
        var status;
        if (remote.error && !count) { status = S.error; } else if (remote.loading && remote.query !== q) { status = count ? '' : S.loading; } else { status = count === 0 ? S.none : count === 1 ? S.one : S.results.replace('@@N@@', count); }
        if (!count && status) { listbox.appendChild(el('div', { className: 'kando-empty', text: status })); }
        if (status !== '' && live.textContent !== status) { live.textContent = status; }
        applyHeight();
        setActive(count ? 0 : -1, false);
    }

    function setActive(index, scroll) {
        var prev = active >= 0 && items[active] ? document.getElementById(items[active].id) : null;
        if (prev) { prev.setAttribute('aria-selected', 'false'); prev.classList.remove('kando-active'); }
        active = index;
        if (index < 0 || !items[index]) { input.removeAttribute('aria-activedescendant'); listbox.removeAttribute('aria-activedescendant'); return; }
        var node = document.getElementById(items[index].id);
        node.setAttribute('aria-selected', 'true');
        node.classList.add('kando-active');
        // The search field and the list can each hold focus, so both name the active row.
        input.setAttribute('aria-activedescendant', node.id);
        listbox.setAttribute('aria-activedescendant', node.id);
        if (scroll !== false) { node.scrollIntoView({ block: 'nearest' }); }
    }

    // The first VISIBLE_ROWS rows show by default. Dragging the grip sets a taller list, which is remembered.
    function applyHeight() {
        if (!listbox) { return; }
        if (userHeight) { listbox.style.height = userHeight + 'px'; return; }
        var options = listbox.querySelectorAll('.kando-option');
        if (options.length > VISIBLE_ROWS) {
            listbox.style.height = (options[VISIBLE_ROWS].offsetTop - listbox.offsetTop) + 'px';
        } else {
            listbox.style.height = '';
        }
    }

    function saveHeight() {
        try {
            if (userHeight) { window.localStorage.setItem(HEIGHT_KEY, String(userHeight)); } else { window.localStorage.removeItem(HEIGHT_KEY); }
        } catch (e) { /* storage is optional */ }
    }

    function startResize(e) {
        if (e.button !== undefined && e.button !== 0) { return; }
        e.preventDefault();
        var startY = e.clientY;
        var startH = listbox.getBoundingClientRect().height;
        var minH = parseFloat(getComputedStyle(root).getPropertyValue('--kando-row')) * 3 || 108;
        var maxH = Math.max(minH, window.innerHeight - listbox.getBoundingClientRect().top - 24);
        function move(ev) {
            userHeight = Math.round(Math.min(maxH, Math.max(minH, startH + ev.clientY - startY)));
            listbox.style.height = userHeight + 'px';
        }
        function up() {
            document.removeEventListener('pointermove', move);
            document.removeEventListener('pointerup', up);
            document.removeEventListener('pointercancel', up);
            saveHeight();
        }
        document.addEventListener('pointermove', move);
        document.addEventListener('pointerup', up);
        document.addEventListener('pointercancel', up);
    }

    function onKey(e) {
        // An IME uses Enter and the arrows to pick a candidate. Leave them alone while it composes.
        if (e.isComposing || e.keyCode === 229) { return; }
        var n = items.length;
        // Typing from the list goes back to the search field.
        if (e.target === listbox && e.key.length === 1 && !e.metaKey && !e.ctrlKey && !e.altKey) { input.focus(); return; }
        if (e.target === listbox && e.key === 'Backspace') { input.focus(); return; }
        switch (e.key) {
            case 'ArrowDown': e.preventDefault(); if (n) { setActive((active + 1) % n); } break;
            case 'ArrowUp': e.preventDefault(); if (n) { setActive((active - 1 + n) % n); } break;
            case 'Home': if (n) { e.preventDefault(); setActive(0); } break;
            case 'End': if (n) { e.preventDefault(); setActive(n - 1); } break;
            case 'PageDown': if (n) { e.preventDefault(); setActive(Math.min(n - 1, active + 8)); } break;
            case 'PageUp': if (n) { e.preventDefault(); setActive(Math.max(0, active - 8)); } break;
            case 'Enter': e.preventDefault(); if (active >= 0) { run(active, e.metaKey || e.ctrlKey); } break;
            case 'Escape': e.preventDefault(); e.stopPropagation(); close(); break;
        }
    }

    function run(index, newTab) {
        var item = items[index];
        if (!item) { return; }
        var q = input.value.trim();
        if (item.run) {
            close();
            try { item.run(ctxFor(q, newTab)); } catch (err) { warn('run() threw', err); }
            return;
        }
        if (!safeUrl(item.url)) { return; }
        if (newTab) {
            window.open(item.url, '_blank', 'noopener');
            return;
        }
        close();
        window.location.href = item.url;
    }

    function typing(target) {
        if (!target || target === document.body) { return false; }
        if (target.isContentEditable) { return true; }
        var tag = target.tagName;
        if (tag === 'TEXTAREA' || tag === 'SELECT') { return true; }
        if (tag !== 'INPUT') { return false; }
        return !/^(button|checkbox|radio|submit|reset|range|color|file|image)$/i.test(target.type || 'text');
    }

    function matchesShortcut(e) {
        if (config.shortcut === 'off' || e.altKey || (e.key || '').toLowerCase() !== 'k') { return false; }
        var mod = IS_MAC ? e.metaKey && !e.ctrlKey : e.ctrlKey && !e.metaKey;
        return mod && e.shiftKey === (config.shortcut === 'mod+shift+k');
    }

    document.addEventListener('keydown', function (e) {
        if (e.defaultPrevented || e.isComposing) { return; }
        if (matchesShortcut(e)) {
            // Ctrl-K stays with text fields (kill line, browser search). Cmd-K on a Mac does nothing there, so it opens.
            if (typing(e.target) && !(IS_MAC && e.metaKey) && !(isOpen() && e.target === input)) { return; }
            e.preventDefault();
            if (isOpen()) { close(); } else { open(''); }
            return;
        }
        if (config.slash && e.key === '/' && !e.metaKey && !e.ctrlKey && !e.altKey && !isOpen() && !typing(e.target)) {
            e.preventDefault();
            open('');
        }
    });

    // The header button: core's header has no hook in its menu row, so it is added here. Skins without core's
    // header add their own button and call KanDo.open().
    function addButton() {
        var menus = document.querySelector('header .menus-container');
        if (!menus || menus.querySelector('.kando-button')) { return; }
        var keys = config.shortcut === 'off' ? '' : (IS_MAC ? '⌘' : 'Ctrl+') + (config.shortcut === 'mod+shift+k' ? (IS_MAC ? '⇧' : 'Shift+') : '') + 'K';
        var button = el('button', { type: 'button', className: 'kando-button', title: S.button + (keys ? ' (' + keys + ')' : ''), 'aria-label': S.label, 'aria-haspopup': 'dialog' }, [icon('search')]);
        button.addEventListener('click', function () { open(''); });
        menus.insertBefore(button, menus.firstChild);
    }
    addButton();

    document.dispatchEvent(new CustomEvent('kando:ready', { detail: { contract: CONTRACT } }));
}());
