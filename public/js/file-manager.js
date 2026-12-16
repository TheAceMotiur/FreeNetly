(function () {
    'use strict';

    var root = document.getElementById('fmWorkspace');

    if (!root) {
        return;
    }

    function byId(id) {
        return document.getElementById(id);
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function svgIcon(name) {
        var open = '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
        var close = '</svg>';

        switch (name) {
            case 'chevron':
                return '<svg class="icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/>' + close;
            case 'folder':
                return open + '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/>' + close;
            case 'eye':
                return '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>' + close;
            case 'more':
                return '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v.01M12 12v.01M12 19v.01"/>' + close;
            case 'close':
                return '<svg class="icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/>' + close;
            default:
                return '';
        }
    }

    var cfg = {
        treeUrl: root.dataset.treeUrl || '',
        openUrl: root.dataset.openUrl || '',
        saveUrl: root.dataset.saveUrl || '',
        uploadUrl: root.dataset.uploadUrl || '',
        folderUrl: root.dataset.folderUrl || '',
        newUrl: root.dataset.newUrl || '',
        deleteUrl: root.dataset.deleteUrl || '',
        renameUrl: root.dataset.renameUrl || '',
        archiveUrl: root.dataset.archiveUrl || '',
        extractUrl: root.dataset.extractUrl || '',
        chmodUrl: root.dataset.chmodUrl || '',
        copyUrl: root.dataset.copyUrl || '',
        moveUrl: root.dataset.moveUrl || '',
        bulkUrl: root.dataset.bulkUrl || '',
        downloadUrl: root.dataset.downloadUrl || '',
        previewUrl: root.dataset.previewUrl || '',
        editUrl: root.dataset.editUrl || '',
        browseUrl: root.dataset.browseUrl || '',
        website: root.dataset.website || '',
        websiteId: root.dataset.websiteId || '',
        csrf: root.dataset.csrf || ''
    };

    var ui = {};
    [
        'fmTree', 'fmTreeWrap', 'fmSide', 'fmSidePath', 'fmHiddenBtn', 'fmExplorerPanel', 'fmSearchPanel',
        'fmTabs', 'fmCrumbs', 'fmMain', 'fmEditorArea', 'fmWelcome', 'fmTextPane', 'fmImagePane',
        'fmTextarea', 'fmImage', 'fmImageName', 'fmImageSize', 'fmImageDownload', 'fmGutter',
        'fmHighlight', 'fmHighlightCode', 'fmSaveBtn', 'fmBulkBar', 'fmBulkCount',
        'fmStatusMessage', 'fmStatusCursor', 'fmStatusLang', 'fmStatusDirty', 'fmStatusFolder',
        'fmModal', 'fmModalTitle', 'fmModalForm', 'fmModalFields', 'fmModalError', 'fmModalSubmit',
        'fmMenu', 'fmToasts', 'fmDropVeil', 'fmDropFolder', 'fmToggleSide'
    ].forEach(function (id) {
        ui[id] = byId(id);
    });

    var state = {
        currentFolder: normalizePath(root.dataset.rootPath || ''),
        expanded: {},
        cache: {},
        selected: {},
        tabs: [],
        activePath: null,
        hidden: root.dataset.showHidden === '1',
        saving: false,
        treeReady: false
    };

    var modalState = {onSubmit: null, busy: false, lastFocus: null, busyLabel: 'Working…'};
    var editorTimer = null;
    var menuItem = null;

    function normalizePath(path) {
        return String(path === null || path === undefined ? '' : path).trim().replace(/^\/+|\/+$/g, '');
    }

    function baseName(path) {
        var value = String(path || '');
        var position = value.lastIndexOf('/');
        return position === -1 ? value : value.slice(position + 1);
    }

    function dirName(path) {
        var value = String(path || '');
        var position = value.lastIndexOf('/');
        return position === -1 ? '' : value.slice(0, position);
    }

    function joinPath(folder, name) {
        return folder ? folder + '/' + name : name;
    }

    function extOf(name) {
        var lower = String(name || '').toLowerCase();
        if (lower.charAt(0) === '.' && lower.indexOf('.', 1) === -1) {
            return lower.slice(1);
        }
        var position = lower.lastIndexOf('.');
        return position <= 0 ? '' : lower.slice(position + 1);
    }

    function formatBytes(bytes) {
        var value = Number(bytes) || 0;
        if (value < 1024) {
            return value + ' B';
        }
        if (value < 1024 * 1024) {
            return (value / 1024).toFixed(1) + ' KB';
        }
        return (value / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function displayFolder(path) {
        return path ? path : 'Site root';
    }

    function withQuery(url, params) {
        var parts = [];
        Object.keys(params).forEach(function (key) {
            var value = params[key];
            if (value === undefined || value === null) {
                return;
            }
            parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(String(value)));
        });
        if (!parts.length) {
            return url;
        }
        return url + (url.indexOf('?') === -1 ? '?' : '&') + parts.join('&');
    }

    function fileMeta(name, isDir) {
        if (isDir) {
            return {cls: 'folder', label: ''};
        }
        var map = {
            php: ['php', 'PHP'], phtml: ['php', 'PHP'], php5: ['php', 'PHP'], php7: ['php', 'PHP'], php8: ['php', 'PHP'], blade: ['php', 'PHP'],
            js: ['js', 'JS'], mjs: ['js', 'JS'], cjs: ['js', 'JS'], jsx: ['js', 'JS'],
            ts: ['ts', 'TS'], tsx: ['ts', 'TS'],
            css: ['css', 'CSS'], scss: ['scss', 'SCSS'], sass: ['scss', 'SCSS'], less: ['scss', 'SCSS'],
            html: ['html', 'HTML'], htm: ['html', 'HTML'], xhtml: ['html', 'HTML'],
            json: ['json', '{}'], map: ['json', '{}'], md: ['md', 'MD'], markdown: ['md', 'MD'],
            xml: ['xml', 'XML'], svg: ['xml', 'XML'], sql: ['sql', 'SQL'], py: ['py', 'PY'],
            sh: ['sh', 'SH'], bash: ['sh', 'SH'], zsh: ['sh', 'SH'],
            zip: ['zip', 'ZIP'], tar: ['zip', 'ZIP'], gz: ['zip', 'ZIP'], tgz: ['zip', 'ZIP'], rar: ['zip', 'ZIP'], '7z': ['zip', 'ZIP'], bz2: ['zip', 'ZIP'], xz: ['zip', 'ZIP'],
            jpg: ['img', 'IMG'], jpeg: ['img', 'IMG'], png: ['img', 'IMG'], gif: ['img', 'IMG'], webp: ['img', 'IMG'], bmp: ['img', 'IMG'], ico: ['img', 'IMG'], avif: ['img', 'IMG'],
            txt: ['txt', 'TXT'], log: ['txt', 'TXT'], ini: ['txt', 'TXT'], conf: ['txt', 'TXT'], env: ['txt', 'TXT'], yml: ['txt', 'TXT'], yaml: ['txt', 'TXT'], toml: ['txt', 'TXT'], htaccess: ['txt', 'TXT']
        };
        var ext = extOf(name);
        if (map[ext]) {
            return {cls: map[ext][0], label: map[ext][1]};
        }
        return {cls: 'other', label: ext ? ext.slice(0, 3).toUpperCase() : '?'};
    }

    function langFor(name) {
        var ext = extOf(name);
        if (['php', 'phtml', 'php5', 'php7', 'php8', 'blade'].indexOf(ext) !== -1) {
            return {lang: 'php', label: 'PHP'};
        }
        if (['js', 'mjs', 'cjs', 'jsx'].indexOf(ext) !== -1) {
            return {lang: 'js', label: 'JavaScript'};
        }
        if (['ts', 'tsx'].indexOf(ext) !== -1) {
            return {lang: 'js', label: 'TypeScript'};
        }
        if (['css', 'scss', 'sass', 'less'].indexOf(ext) !== -1) {
            return {lang: 'css', label: 'CSS'};
        }
        if (['html', 'htm', 'xhtml'].indexOf(ext) !== -1) {
            return {lang: 'html', label: 'HTML'};
        }
        if (ext === 'svg' || ext === 'xml') {
            return {lang: 'html', label: ext.toUpperCase()};
        }
        if (['json', 'map'].indexOf(ext) !== -1) {
            return {lang: 'json', label: 'JSON'};
        }
        if (ext === 'sql') {
            return {lang: 'sql', label: 'SQL'};
        }
        if (ext === 'py') {
            return {lang: 'python', label: 'Python'};
        }
        if (['sh', 'bash', 'zsh'].indexOf(ext) !== -1) {
            return {lang: 'bash', label: 'Shell'};
        }
        if (['md', 'markdown'].indexOf(ext) !== -1) {
            return {lang: 'markdown', label: 'Markdown'};
        }
        if (['yml', 'yaml'].indexOf(ext) !== -1) {
            return {lang: 'ini', label: 'YAML'};
        }
        if (['ini', 'conf', 'env', 'toml', 'htaccess'].indexOf(ext) !== -1) {
            return {lang: 'ini', label: 'Config'};
        }
        return {lang: 'plain', label: ext ? ext.toUpperCase() : 'Text'};
    }

    /* Syntax highlighting: one pass per file, so the result is always valid HTML. */

    var hlCache = {};

    function escapeHtml(value) {
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    var HL_RULES = {
        php: {ci: true, rules: [
            ['com', '\\/\\*[\\s\\S]*?\\*\\/|\\/\\/[^\\n]*|#(?!\\[)[^\\n]*'],
            ['str', "'(?:\\\\[\\s\\S]|[^'\\\\])*'|\"(?:\\\\[\\s\\S]|[^\"\\\\])*\""],
            ['meta', '<\\?(?:php|=)?|\\?>'],
            ['tag', '<\\/?[A-Za-z][\\w:-]*'],
            ['attr', '[A-Za-z_:][\\w:.-]*(?=\\s*=)'],
            ['num', '\\b(?:0x[0-9a-fA-F]+|\\d+(?:\\.\\d+)?)\\b'],
            ['var', '\\$[A-Za-z_]\\w*'],
            ['ctl', '\\b(?:if|else|elseif|endif|for|foreach|endforeach|endfor|while|endwhile|do|switch|endswitch|case|default|break|continue|return|throw|try|catch|finally|yield|match)\\b'],
            ['key', '\\b(?:abstract|and|array|as|callable|class|clone|const|declare|echo|enum|extends|final|fn|function|global|goto|implements|include|include_once|instanceof|insteadof|interface|isset|list|namespace|new|or|print|private|protected|public|readonly|require|require_once|static|trait|unset|use|var|xor|true|false|null|int|float|string|bool|void|mixed|never|self|parent)\\b'],
            ['fn', '\\b[A-Za-z_]\\w*(?=\\s*\\()']
        ]},
        js: {ci: false, rules: [
            ['com', '\\/\\*[\\s\\S]*?\\*\\/|\\/\\/[^\\n]*'],
            ['str', "'(?:\\\\[\\s\\S]|[^'\\\\])*'|\"(?:\\\\[\\s\\S]|[^\"\\\\])*\"|`(?:\\\\[\\s\\S]|[^`\\\\])*`"],
            ['num', '\\b(?:0x[0-9a-fA-F]+|\\d+(?:\\.\\d+)?(?:[eE][+-]?\\d+)?)\\b'],
            ['ctl', '\\b(?:if|else|for|while|do|switch|case|default|break|continue|return|throw|try|catch|finally|yield|await)\\b'],
            ['key', '\\b(?:var|let|const|function|class|extends|new|this|super|import|export|from|as|async|typeof|instanceof|in|of|delete|void|static|true|false|null|undefined|NaN|Infinity)\\b'],
            ['fn', '\\b[A-Za-z_$][\\w$]*(?=\\s*\\()']
        ]},
        css: {ci: true, rules: [
            ['com', '\\/\\*[\\s\\S]*?\\*\\/'],
            ['str', '"[^"\\n]*"|\'[^\'\\n]*\''],
            ['meta', '@[A-Za-z-]+'],
            ['num', '#[0-9a-f]{3,8}\\b|\\b\\d+(?:\\.\\d+)?(?:px|em|rem|%|vh|vw|vmin|vmax|s|ms|deg|fr|pt|ch|ex)?\\b'],
            ['key', '!important\\b'],
            ['prop', '[-A-Za-z]+(?=\\s*:)']
        ]},
        json: {ci: false, rules: [
            ['prop', '"(?:\\\\.|[^"\\\\])*"(?=\\s*:)'],
            ['str', '"(?:\\\\.|[^"\\\\])*"'],
            ['num', '-?\\b\\d+(?:\\.\\d+)?(?:[eE][+-]?\\d+)?\\b'],
            ['ctl', '\\b(?:true|false|null)\\b']
        ]},
        html: {ci: true, rules: [
            ['com', '<!--[\\s\\S]*?-->'],
            ['meta', '<![A-Za-z][^>]*>|\\{\\{[\\s\\S]*?\\}\\}|\\{%[\\s\\S]*?%\\}|\\{!![\\s\\S]*?!!\\}'],
            ['tag', '<\\/?[A-Za-z][\\w:-]*'],
            ['attr', '[A-Za-z_:][\\w:.-]*(?=\\s*=)'],
            ['str', '"[^"\\n]*"|\'[^\'\\n]*\''],
            ['num', '&[A-Za-z0-9#]+;']
        ]},
        sql: {ci: true, rules: [
            ['com', '--[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/'],
            ['str', "'(?:''|\\\\[\\s\\S]|[^'\\\\])*'|\"(?:[^\"]|\"\")*\""],
            ['num', '\\b\\d+(?:\\.\\d+)?\\b'],
            ['key', '\\b(?:select|from|where|insert|into|values|update|set|delete|create|alter|drop|table|index|view|join|left|right|inner|outer|on|as|and|or|not|null|order|by|group|having|limit|offset|primary|key|foreign|references|default|if|exists|like|in|is|distinct|union|all|count|sum|avg|min|max|auto_increment|varchar|int|text|datetime|timestamp|boolean|engine|charset|collate)\\b']
        ]},
        python: {ci: false, rules: [
            ['com', '#[^\\n]*'],
            ['str', '"""[\\s\\S]*?"""|\'\'\'[\\s\\S]*?\'\'\'|"(?:\\\\.|[^"\\\\\\n])*"|\'(?:\\\\.|[^\'\\\\\\n])*\''],
            ['meta', '@[A-Za-z_]\\w*'],
            ['num', '\\b\\d+(?:\\.\\d+)?\\b'],
            ['ctl', '\\b(?:if|elif|else|for|while|try|except|finally|with|return|yield|raise|break|continue|pass|match|case|assert)\\b'],
            ['key', '\\b(?:def|class|import|from|as|lambda|and|or|not|in|is|None|True|False|async|await|global|nonlocal|del|self)\\b'],
            ['fn', '\\b[A-Za-z_]\\w*(?=\\s*\\()']
        ]},
        bash: {ci: false, rules: [
            ['com', '#[^\\n]*'],
            ['str', '"(?:\\\\.|[^"\\\\])*"|\'[^\']*\''],
            ['var', '\\$\\{?[A-Za-z_][\\w]*\\}?|\\$[0-9@#?*!$-]'],
            ['key', '\\b(?:if|then|else|elif|fi|for|in|do|done|while|until|case|esac|function|return|exit|echo|export|local|readonly|source|alias|sudo|cd|ls|cat|rm|mv|cp|mkdir|chmod|chown|grep|sed|awk|curl|wget|apt|systemctl|service|zip|unzip|printf|test)\\b'],
            ['num', '\\b\\d+\\b']
        ]},
        markdown: {ci: false, rules: [
            ['com', '^>[^\\n]*'],
            ['key', '^#{1,6}[^\\n]*'],
            ['str', '```[\\s\\S]*?```|`[^`\\n]*`'],
            ['var', '\\[\\s*[^\\]]*\\]\\([^)]*\\)|\\*\\*[^*\\n]+\\*\\*|__[^_\\n]+__'],
            ['meta', '^\\s*(?:[-*+]|\\d+\\.)\\s']
        ]},
        ini: {ci: true, rules: [
            ['com', '^[;#][^\\n]*|\\s[;#][^\\n]*'],
            ['tag', '^\\[[^\\n]*\\]'],
            ['prop', '^[\\w.-]+(?=\\s*=)|^\\s+[\\w.-]+(?=\\s*=)'],
            ['str', '"[^"\\n]*"|\'[^\'\\n]*\''],
            ['num', '\\b\\d+(?:\\.\\d+)?\\b|\\b(?:true|false|yes|no|on|off|null)\\b']
        ]}
    };

    function compiledRules(lang) {
        if (Object.prototype.hasOwnProperty.call(hlCache, lang)) {
            return hlCache[lang];
        }
        var def = HL_RULES[lang];
        if (!def) {
            hlCache[lang] = null;
            return null;
        }
        var source = def.rules.map(function (rule) {
            return '(' + rule[1] + ')';
        }).join('|');
        var compiled = {re: null, classes: def.rules.map(function (rule) { return rule[0]; })};
        try {
            compiled.re = new RegExp(source, 'gm' + (def.ci ? 'i' : ''));
        } catch (error) {
            compiled.re = null;
        }
        hlCache[lang] = compiled;
        return compiled;
    }

    function highlight(code, lang) {
        var compiled = compiledRules(lang);
        if (!compiled || !compiled.re) {
            return escapeHtml(code);
        }
        var re = compiled.re;
        re.lastIndex = 0;
        var out = '';
        var last = 0;
        var match;
        while ((match = re.exec(code)) !== null) {
            if (match[0] === '') {
                re.lastIndex++;
                continue;
            }
            if (match.index > last) {
                out += escapeHtml(code.slice(last, match.index));
            }
            var cls = 'punct';
            for (var i = 1; i < match.length; i++) {
                if (match[i] !== undefined) {
                    cls = compiled.classes[i - 1] || cls;
                    break;
                }
            }
            out += '<span class="tok-' + cls + '">' + escapeHtml(match[0]) + '</span>';
            last = match.index + match[0].length;
        }
        out += escapeHtml(code.slice(last));
        return out;
    }

    /* Requests and messages */

    function firstErrorMessage(data, fallback) {
        if (data && data.errors) {
            var keys = Object.keys(data.errors);
            if (keys.length && data.errors[keys[0]] && data.errors[keys[0]].length) {
                return data.errors[keys[0]][0];
            }
        }
        if (data && data.message) {
            return data.message;
        }
        return fallback;
    }

    function requestJson(url, options) {
        options = options || {};
        var method = (options.method || 'GET').toUpperCase();
        var headers = options.headers || {};
        headers['Accept'] = 'application/json';
        headers['X-Requested-With'] = 'XMLHttpRequest';
        if (method !== 'GET') {
            headers['X-CSRF-TOKEN'] = cfg.csrf;
        }
        options.headers = headers;
        options.credentials = 'same-origin';

        return fetch(url, options).then(function (response) {
            return response.text().then(function (text) {
                var data = null;
                try {
                    data = text ? JSON.parse(text) : {};
                } catch (error) {
                    data = null;
                }
                if (!response.ok || !data || data.ok === false) {
                    throw new Error(firstErrorMessage(data, 'The action failed (HTTP ' + response.status + ').'));
                }
                return data;
            });
        }, function () {
            throw new Error('The server cannot be reached. Check the connection and try again.');
        });
    }

    function postForm(url, formData) {
        formData.append('_token', cfg.csrf);
        return requestJson(url, {method: 'POST', body: formData});
    }

    function setStatus(message) {
        if (!ui.fmStatusMessage) {
            return;
        }
        ui.fmStatusMessage.textContent = message || 'Ready';
        ui.fmStatusMessage.title = message || '';
    }

    function showToast(message, kind) {
        var toast = document.createElement('div');
        toast.className = 'fm-toast' + (kind ? ' ' + kind : '');
        var text = document.createElement('span');
        text.textContent = message;
        var close = document.createElement('button');
        close.type = 'button';
        close.setAttribute('aria-label', 'Close message');
        close.innerHTML = '&times;';
        toast.appendChild(text);
        toast.appendChild(close);
        while (ui.fmToasts.children.length >= 4) {
            ui.fmToasts.removeChild(ui.fmToasts.firstChild);
        }
        ui.fmToasts.appendChild(toast);
        var timer = setTimeout(function () {
            if (toast.parentNode) {
                toast.remove();
            }
        }, kind === 'err' ? 9000 : 4500);
        close.addEventListener('click', function () {
            clearTimeout(timer);
            toast.remove();
        });
    }

    /* Modal */

    function openModal(options) {
        modalState.onSubmit = options.onSubmit || null;
        modalState.busy = false;
        modalState.busyLabel = options.busyLabel || 'Working…';
        modalState.lastFocus = document.activeElement;
        ui.fmModalTitle.textContent = options.title || '';
        ui.fmModalSubmit.textContent = options.submitLabel || 'OK';
        ui.fmModalSubmit.className = 'fm-btn ' + (options.danger ? 'danger' : 'primary');
        ui.fmModalFields.innerHTML = options.body || '';
        ui.fmModalError.textContent = '';
        ui.fmModalError.classList.remove('show');
        ui.fmModal.hidden = false;
        var first = ui.fmModalFields.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea');
        if (first) {
            setTimeout(function () {
                try {
                    first.focus();
                    if (options.selectText && first.select) {
                        first.select();
                    }
                } catch (error) {
                    /* focus is best effort */
                }
            }, 30);
        }
    }

    function closeModal(force) {
        if (modalState.busy && !force) {
            return;
        }
        ui.fmModal.hidden = true;
        modalState.onSubmit = null;
        modalState.busy = false;
        if (modalState.lastFocus && document.contains(modalState.lastFocus) && modalState.lastFocus.focus) {
            try {
                modalState.lastFocus.focus();
            } catch (error) {
                /* restore focus is best effort */
            }
        }
    }

    function showModalError(message) {
        ui.fmModalError.textContent = message || 'The action failed. Try again.';
        ui.fmModalError.classList.add('show');
    }

    ui.fmModalForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!modalState.onSubmit || modalState.busy) {
            return;
        }
        ui.fmModalError.classList.remove('show');
        var submit = ui.fmModalSubmit;
        var originalLabel = submit.textContent;
        modalState.busy = true;
        submit.disabled = true;
        submit.textContent = modalState.busyLabel;
        var result;
        try {
            result = modalState.onSubmit(ui.fmModalForm);
        } catch (error) {
            result = Promise.reject(error);
        }
        Promise.resolve(result).then(function (ok) {
            modalState.busy = false;
            submit.disabled = false;
            submit.textContent = originalLabel;
            if (ok !== false) {
                closeModal(true);
            }
        }).catch(function (error) {
            modalState.busy = false;
            submit.disabled = false;
            submit.textContent = originalLabel;
            showModalError(error && error.message ? error.message : 'The action failed. Try again.');
        });
    });

    ui.fmModal.addEventListener('click', function (event) {
        if (event.target.closest('[data-fm-close]')) {
            closeModal();
        } else if (event.target === ui.fmModal) {
            closeModal();
        }
    });

    ui.fmModalFields.addEventListener('click', function (event) {
        var chip = event.target.closest('.fm-chip[data-fill]');
        if (!chip) {
            return;
        }
        var target = byId(chip.dataset.fill);
        if (target) {
            target.value = chip.dataset.value || '';
            target.focus();
        }
    });

    /* Tree */

    function expandChain(path) {
        state.expanded[''] = true;
        var clean = normalizePath(path);
        if (!clean) {
            return;
        }
        var walked = '';
        clean.split('/').forEach(function (part) {
            if (!part) {
                return;
            }
            walked = joinPath(walked, part);
            state.expanded[walked] = true;
        });
    }

    function loadFolder(path, force) {
        path = normalizePath(path);
        if (!force && Object.prototype.hasOwnProperty.call(state.cache, path)) {
            return Promise.resolve(state.cache[path]);
        }
        return requestJson(withQuery(cfg.treeUrl, {path: path, hidden: state.hidden ? 1 : 0})).then(function (data) {
            state.cache[path] = data.items || [];
            return state.cache[path];
        });
    }

    function loadExpanded(path) {
        var items = state.cache[path] || [];
        var dirs = items.filter(function (item) { return item.is_dir; });
        var childPaths = {};
        dirs.forEach(function (dir) { childPaths[dir.path] = true; });
        Object.keys(state.expanded).forEach(function (key) {
            if (key && dirName(key) === path && !childPaths[key]) {
                delete state.expanded[key];
            }
        });
        return dirs.reduce(function (chain, dir) {
            if (!state.expanded[dir.path]) {
                return chain;
            }
            return chain.then(function () {
                return loadFolder(dir.path, true).then(function () {
                    return loadExpanded(dir.path);
                }).catch(function () {
                    delete state.expanded[dir.path];
                    delete state.cache[dir.path];
                });
            });
        }, Promise.resolve());
    }

    function findItem(path) {
        var folders = Object.keys(state.cache);
        for (var i = 0; i < folders.length; i++) {
            var items = state.cache[folders[i]] || [];
            for (var j = 0; j < items.length; j++) {
                if (items[j].path === path) {
                    return items[j];
                }
            }
        }
        return null;
    }

    function itemFromRow(row) {
        return {
            path: row.dataset.path,
            name: row.dataset.name,
            isDir: row.dataset.dir === '1',
            image: row.dataset.image === '1'
        };
    }

    function buildRow(item, depth) {
        var meta = fileMeta(item.name, item.is_dir);
        var row = document.createElement('div');
        var isSelected = !!state.selected[item.path];
        row.className = 'fm-row ' + (item.is_dir ? 'fm-folder' : 'fm-file') +
            (item.is_link ? ' dim' : '') +
            (isSelected ? ' selected' : '') +
            (item.is_dir && state.expanded[item.path] ? ' open' : '');
        row.dataset.path = item.path;
        row.dataset.name = item.name;
        row.dataset.dir = item.is_dir ? '1' : '0';
        row.dataset.image = item.image ? '1' : '0';
        row.dataset.zipName = item.name + '.zip';
        row.style.paddingLeft = (6 + depth * 12) + 'px';
        row.setAttribute('role', 'treeitem');
        row.setAttribute('aria-level', String(depth + 1));
        if (item.is_dir) {
            row.setAttribute('aria-expanded', state.expanded[item.path] ? 'true' : 'false');
        }
        row.tabIndex = 0;

        var href;
        if (item.is_dir) {
            href = withQuery(cfg.browseUrl, {path: item.path});
        } else if (item.image) {
            href = withQuery(cfg.previewUrl, {path: item.path});
        } else {
            href = withQuery(cfg.editUrl, {path: item.path});
        }

        row.innerHTML =
            '<input type="checkbox" class="fm-row-check" tabindex="-1" aria-label="Select ' + esc(item.name) + '"' + (isSelected ? ' checked' : '') + '>' +
            '<button type="button" class="fm-row-toggle' + (item.is_dir ? '' : ' blank') + '" aria-label="' + (item.is_dir ? 'Open folder ' : 'Open file ') + esc(item.name) + '">' + (item.is_dir ? svgIcon('chevron') : '') + '</button>' +
            (item.is_dir
                ? '<span class="fm-fi fm-fi-folder">' + svgIcon('folder') + '</span>'
                : '<span class="fm-fi fm-fi-' + meta.cls + '">' + esc(meta.label) + '</span>') +
            '<a class="fm-row-name" href="' + esc(href) + '" title="' + esc(item.name) + '">' + esc(item.name) + '</a>' +
            (item.image ? '<a class="fm-row-quick" href="' + esc(withQuery(cfg.previewUrl, {path: item.path})) + '" title="Preview" aria-label="Preview ' + esc(item.name) + '">' + svgIcon('eye') + '</a>' : '') +
            '<button type="button" class="fm-row-more" title="Actions" aria-label="Actions for ' + esc(item.name) + '">' + svgIcon('more') + '</button>';
        return row;
    }

    function appendRows(parent, folder, depth) {
        var items = state.cache[folder] || [];
        items.forEach(function (item) {
            parent.appendChild(buildRow(item, depth));
            if (item.is_dir && state.expanded[item.path]) {
                if (Object.prototype.hasOwnProperty.call(state.cache, item.path)) {
                    appendRows(parent, item.path, depth + 1);
                } else {
                    var loading = document.createElement('div');
                    loading.className = 'fm-loading';
                    loading.style.paddingLeft = (10 + depth * 12) + 'px';
                    loading.textContent = 'Loading…';
                    parent.appendChild(loading);
                }
            }
        });
    }

    function renderTree() {
        var scrollTop = ui.fmTreeWrap.scrollTop;
        ui.fmTree.innerHTML = '';
        var rootItems = state.cache[''];
        if (!rootItems) {
            ui.fmTree.innerHTML = '<div class="fm-tree-empty">Loading files…</div>';
            return;
        }
        if (!rootItems.length) {
            ui.fmTree.innerHTML = '<div class="fm-tree-empty">This folder is empty.</div>';
            ui.fmTreeWrap.scrollTop = scrollTop;
            return;
        }
        var fragment = document.createDocumentFragment();
        appendRows(fragment, '', 0);
        ui.fmTree.appendChild(fragment);
        ui.fmTreeWrap.scrollTop = scrollTop;
    }

    function pruneSelection() {
        Object.keys(state.selected).forEach(function (path) {
            if (!findItem(path)) {
                delete state.selected[path];
            }
        });
    }

    function updateSelectionUi() {
        var count = Object.keys(state.selected).length;
        ui.fmBulkCount.textContent = count + ' selected';
        ui.fmBulkBar.hidden = count === 0;
        Array.prototype.forEach.call(ui.fmTree.querySelectorAll('.fm-row'), function (row) {
            var selected = !!state.selected[row.dataset.path];
            row.classList.toggle('selected', selected);
            var check = row.querySelector('.fm-row-check');
            if (check) {
                check.checked = selected;
            }
        });
    }

    function clearSelection() {
        state.selected = {};
        updateSelectionUi();
    }

    function selectedItems() {
        return Object.keys(state.selected).map(function (key) {
            return state.selected[key];
        });
    }

    function updateCurrentRow() {
        Array.prototype.forEach.call(ui.fmTree.querySelectorAll('.fm-row'), function (row) {
            row.classList.toggle('current', state.currentFolder === row.dataset.path && row.dataset.dir === '1');
        });
    }

    function updateCrumbs() {
        var html = '<button type="button" class="fm-crumb" data-path="">' + esc(cfg.website) + '</button>';
        var path = state.currentFolder;
        var walked = '';
        if (path) {
            path.split('/').forEach(function (part) {
                walked = joinPath(walked, part);
                html += '<span class="fm-crumb-sep">/</span><button type="button" class="fm-crumb" data-path="' + esc(walked) + '">' + esc(part) + '</button>';
            });
        }
        ui.fmCrumbs.innerHTML = html;
    }

    function updateFolderLabels() {
        var label = displayFolder(state.currentFolder);
        ui.fmStatusFolder.textContent = label;
        ui.fmStatusFolder.title = label;
        ui.fmSidePath.textContent = label;
        ui.fmSidePath.title = label;
        ui.fmDropFolder.textContent = state.currentFolder || cfg.website;
    }

    function setCurrentFolder(path) {
        state.currentFolder = normalizePath(path);
        updateCrumbs();
        updateFolderLabels();
        updateCurrentRow();
    }

    function scrollRowIntoView(path) {
        if (!path) {
            return;
        }
        setTimeout(function () {
            var rows = ui.fmTree.querySelectorAll('.fm-row');
            for (var i = 0; i < rows.length; i++) {
                if (rows[i].dataset.path === path) {
                    try {
                        rows[i].scrollIntoView({block: 'nearest'});
                    } catch (error) {
                        /* older browsers */
                    }
                    break;
                }
            }
        }, 20);
    }

    function finishTree(revealPath) {
        renderTree();
        updateCurrentRow();
        pruneSelection();
        updateSelectionUi();
        if (revealPath) {
            scrollRowIntoView(revealPath);
        }
    }

    function refreshTree(revealPath) {
        if (revealPath !== undefined && revealPath !== null) {
            expandChain(revealPath);
        }
        expandChain(state.currentFolder);
        state.cache = {};
        return loadFolder('', true).then(function () {
            return loadExpanded('');
        }).then(function () {
            finishTree(revealPath);
        }).catch(function (error) {
            ui.fmTree.innerHTML = '<div class="fm-tree-empty">' + esc(error.message) + '</div>';
            updateSelectionUi();
            showToast(error.message, 'err');
        });
    }

    function revealFolder(path) {
        path = normalizePath(path);
        expandChain(path);
        var chain = [''];
        var walked = '';
        if (path) {
            path.split('/').forEach(function (part) {
                walked = joinPath(walked, part);
                chain.push(walked);
            });
        }
        var sequence = Promise.resolve();
        chain.forEach(function (folder) {
            sequence = sequence.then(function () {
                return loadFolder(folder, false);
            });
        });
        return sequence.then(function () {
            return loadExpanded('');
        }).then(function () {
            finishTree(path);
        }).catch(function (error) {
            showToast(error.message, 'err');
        });
    }

    function toggleFolder(path) {
        path = normalizePath(path);
        if (state.expanded[path]) {
            delete state.expanded[path];
            renderTree();
            updateCurrentRow();
            return Promise.resolve();
        }
        state.expanded[path] = true;
        renderTree();
        updateCurrentRow();
        if (Object.prototype.hasOwnProperty.call(state.cache, path)) {
            return Promise.resolve();
        }
        return loadFolder(path).then(function () {
            renderTree();
            updateCurrentRow();
            pruneSelection();
            updateSelectionUi();
        }).catch(function (error) {
            delete state.expanded[path];
            renderTree();
            updateCurrentRow();
            showToast(error.message, 'err');
        });
    }

    function toggleSelect(row) {
        var path = row.dataset.path;
        if (state.selected[path]) {
            delete state.selected[path];
        } else {
            state.selected[path] = itemFromRow(row);
        }
        updateSelectionUi();
    }

    function initTree() {
        ui.fmTree.innerHTML = '<div class="fm-tree-empty">Loading files…</div>';
        expandChain(state.currentFolder);
        return loadFolder('', true).then(function () {
            return revealFolder(state.currentFolder);
        }).then(function () {
            updateCurrentRow();
            pruneSelection();
            updateSelectionUi();
            state.treeReady = true;
            root.dataset.fmReady = '1';
        }).catch(function (error) {
            ui.fmTree.innerHTML = '<div class="fm-tree-empty">' + esc(error.message) + '</div>';
            updateSelectionUi();
            showToast(error.message, 'err');
            state.treeReady = true;
            root.dataset.fmReady = '1';
        });
    }

    /* Editor and tabs */

    function activeTab() {
        if (!state.activePath) {
            return null;
        }
        for (var i = 0; i < state.tabs.length; i++) {
            if (state.tabs[i].path === state.activePath) {
                return state.tabs[i];
            }
        }
        return null;
    }

    function renderTabs() {
        ui.fmTabs.innerHTML = state.tabs.map(function (tab) {
            var meta = fileMeta(tab.name, false);
            var active = tab.path === state.activePath;
            return '<div class="fm-tab' + (active ? ' active' : '') + (tab.dirty ? ' dirty' : '') + '" data-path="' + esc(tab.path) + '" role="tab" aria-selected="' + (active ? 'true' : 'false') + '" title="' + esc(tab.path) + '">' +
                '<span class="fm-fi fm-fi-' + meta.cls + '">' + esc(meta.label) + '</span>' +
                '<span class="fm-tab-name">' + esc(tab.name) + '</span>' +
                '<span class="fm-tab-dirty" title="Unsaved changes"></span>' +
                '<button type="button" class="fm-tab-close" aria-label="Close ' + esc(tab.name) + '" title="Close">' + svgIcon('close') + '</button>' +
                '</div>';
        }).join('');
        var activeElement = ui.fmTabs.querySelector('.fm-tab.active');
        if (activeElement && activeElement.scrollIntoView) {
            try {
                activeElement.scrollIntoView({block: 'nearest', inline: 'nearest'});
            } catch (error) {
                /* scroll is best effort */
            }
        }
    }

    function updateDirtyIndicator() {
        var tab = activeTab();
        ui.fmStatusDirty.hidden = !(tab && tab.type === 'text' && tab.dirty);
    }

    function updateSaveButton() {
        var tab = activeTab();
        ui.fmSaveBtn.disabled = !tab || tab.type !== 'text' || state.saving || !tab.dirty;
    }

    function updateLanguageStatus(name) {
        ui.fmStatusLang.textContent = langFor(name).label;
    }

    function updateGutter() {
        var lines = ui.fmTextarea.value.split('\n').length;
        var numbers = [];
        for (var i = 1; i <= lines; i++) {
            numbers.push(String(i));
        }
        ui.fmGutter.textContent = numbers.join('\n');
        ui.fmGutter.style.minWidth = Math.max(54, 28 + String(lines).length * 8) + 'px';
    }

    function syncScroll() {
        ui.fmHighlight.scrollTop = ui.fmTextarea.scrollTop;
        ui.fmHighlight.scrollLeft = ui.fmTextarea.scrollLeft;
        ui.fmGutter.scrollTop = ui.fmTextarea.scrollTop;
    }

    function updateHighlight() {
        var tab = activeTab();
        var code = ui.fmTextarea.value;
        var lang = tab ? langFor(tab.name).lang : 'plain';
        var html = highlight(code, lang);
        if (code.charAt(code.length - 1) === '\n') {
            html += '\n';
        }
        ui.fmHighlightCode.innerHTML = html === '' ? ' ' : html;
        syncScroll();
    }

    function updateEditorAppearance() {
        updateGutter();
        updateHighlight();
        syncScroll();
    }

    function scheduleEditorRender() {
        if (editorTimer) {
            clearTimeout(editorTimer);
        }
        editorTimer = setTimeout(function () {
            editorTimer = null;
            updateEditorAppearance();
        }, 30);
    }

    function updateCursor() {
        var tab = activeTab();
        if (!tab || tab.type !== 'text' || ui.fmTextPane.hidden) {
            return;
        }
        var start = ui.fmTextarea.selectionStart || 0;
        var end = ui.fmTextarea.selectionEnd || 0;
        var before = ui.fmTextarea.value.slice(0, start);
        var lines = before.split('\n');
        var line = lines.length;
        var column = lines[lines.length - 1].length + 1;
        var text = 'Ln ' + line + ', Col ' + column;
        if (end > start) {
            text += ' (' + (end - start) + ' selected)';
        }
        ui.fmStatusCursor.textContent = text;
    }

    function gotoLine(line, focus) {
        var textarea = ui.fmTextarea;
        var lines = textarea.value.split('\n');
        line = Math.max(1, Math.min(Number(line) || 1, lines.length));
        var offset = 0;
        for (var i = 0; i < line - 1; i++) {
            offset += lines[i].length + 1;
        }
        try {
            textarea.setSelectionRange(offset, offset);
        } catch (error) {
            /* selection is best effort */
        }
        textarea.scrollTop = Math.max(0, (line - 1) * 20 - Math.floor(textarea.clientHeight / 4));
        syncScroll();
        updateCursor();
        if (focus) {
            textarea.focus();
        }
    }

    function saveEditorState() {
        var tab = activeTab();
        if (!tab || tab.type !== 'text' || ui.fmTextPane.hidden) {
            return;
        }
        tab.content = ui.fmTextarea.value;
        tab.scrollTop = ui.fmTextarea.scrollTop;
        tab.scrollLeft = ui.fmTextarea.scrollLeft;
        tab.caretStart = ui.fmTextarea.selectionStart;
        tab.caretEnd = ui.fmTextarea.selectionEnd;
    }

    function displayActiveTab(restore) {
        var tab = activeTab();
        if (!tab) {
            ui.fmWelcome.hidden = false;
            ui.fmTextPane.hidden = true;
            ui.fmImagePane.hidden = true;
            ui.fmStatusCursor.hidden = true;
            ui.fmStatusLang.textContent = 'Text';
            ui.fmStatusDirty.hidden = true;
            ui.fmSaveBtn.disabled = true;
            setStatus('Ready');
            return;
        }
        ui.fmWelcome.hidden = true;
        if (tab.type === 'image') {
            ui.fmTextPane.hidden = true;
            ui.fmImagePane.hidden = false;
            ui.fmImage.src = 'data:' + tab.mime + ';base64,' + tab.data;
            ui.fmImage.alt = tab.name;
            ui.fmImageName.textContent = tab.path;
            ui.fmImageSize.textContent = formatBytes(tab.size);
            ui.fmImageDownload.href = withQuery(cfg.downloadUrl, {path: tab.path});
            ui.fmStatusCursor.hidden = false;
            ui.fmStatusCursor.textContent = formatBytes(tab.size);
            ui.fmStatusCursor.title = 'Image size';
            ui.fmStatusLang.textContent = 'Image';
            ui.fmStatusDirty.hidden = true;
            ui.fmSaveBtn.disabled = true;
            setStatus('Opened ' + tab.path);
            return;
        }
        ui.fmTextPane.hidden = false;
        ui.fmImagePane.hidden = true;
        ui.fmStatusCursor.hidden = false;
        ui.fmStatusCursor.title = 'Line and column';
        ui.fmTextarea.value = tab.content;
        updateEditorAppearance();
        if (restore) {
            ui.fmTextarea.scrollTop = tab.scrollTop || 0;
            ui.fmTextarea.scrollLeft = tab.scrollLeft || 0;
            var start = typeof tab.caretStart === 'number' ? tab.caretStart : tab.content.length;
            var end = typeof tab.caretEnd === 'number' ? tab.caretEnd : start;
            try {
                ui.fmTextarea.setSelectionRange(start, end);
            } catch (error) {
                /* selection is best effort */
            }
            syncScroll();
        }
        updateLanguageStatus(tab.name);
        updateCursor();
        updateDirtyIndicator();
        updateSaveButton();
        setStatus('Opened ' + tab.path);
    }

    function activateTab(path) {
        if (!path || state.activePath === path) {
            return;
        }
        saveEditorState();
        state.activePath = path;
        renderTabs();
        displayActiveTab(true);
        var tab = activeTab();
        if (tab && tab.type === 'text' && window.innerWidth > 760) {
            ui.fmTextarea.focus();
        }
    }

    function openFile(path, options) {
        options = options || {};
        path = normalizePath(path);
        if (!path) {
            return Promise.resolve(null);
        }
        for (var i = 0; i < state.tabs.length; i++) {
            if (state.tabs[i].path === path) {
                activateTab(path);
                return Promise.resolve(state.tabs[i]);
            }
        }
        setStatus('Opening ' + path + '…');
        return requestJson(withQuery(cfg.openUrl, {path: path})).then(function (data) {
            if (data.type === 'image') {
                var imageTab = {
                    path: path,
                    name: baseName(path),
                    type: 'image',
                    data: data.data || '',
                    mime: data.mime || 'image/png',
                    size: data.size || 0,
                    dirty: false
                };
                state.tabs.push(imageTab);
                renderTabs();
                activateTab(path);
                return imageTab;
            }
            var textTab = {
                path: path,
                name: baseName(path),
                type: 'text',
                content: data.content || '',
                saved: data.content || '',
                dirty: false,
                scrollTop: 0,
                scrollLeft: 0,
                caretStart: 0,
                caretEnd: 0
            };
            state.tabs.push(textTab);
            renderTabs();
            activateTab(path);
            if (options.line && options.line > 1) {
                gotoLine(options.line, true);
            } else if (options.focus && window.innerWidth > 760) {
                ui.fmTextarea.focus();
            }
            setStatus('Opened ' + path);
            return textTab;
        }).catch(function (error) {
            showToast(error.message, 'err');
            setStatus(error.message);
            return null;
        });
    }

    function closeTab(path) {
        var index = -1;
        for (var i = 0; i < state.tabs.length; i++) {
            if (state.tabs[i].path === path) {
                index = i;
                break;
            }
        }
        if (index === -1) {
            return;
        }
        var tab = state.tabs[index];
        if (tab.dirty && !window.confirm('The file ' + tab.path + ' has unsaved changes. Close it and lose the changes?')) {
            return;
        }
        state.tabs.splice(index, 1);
        if (state.activePath === path) {
            var next = state.tabs[index] || state.tabs[index - 1] || null;
            state.activePath = next ? next.path : null;
            renderTabs();
            displayActiveTab(true);
            if (next && next.type === 'text' && window.innerWidth > 760) {
                ui.fmTextarea.focus();
            }
        } else {
            renderTabs();
            updateDirtyIndicator();
            updateSaveButton();
        }
    }

    function onEditorInput() {
        var tab = activeTab();
        if (!tab || tab.type !== 'text') {
            return;
        }
        var wasDirty = tab.dirty;
        tab.content = ui.fmTextarea.value;
        tab.dirty = tab.content !== tab.saved;
        if (wasDirty !== tab.dirty) {
            renderTabs();
        }
        updateDirtyIndicator();
        updateSaveButton();
        updateCursor();
        scheduleEditorRender();
    }

    function handleTabKey(event) {
        var textarea = ui.fmTextarea;
        var start = textarea.selectionStart;
        var end = textarea.selectionEnd;
        var value = textarea.value;
        var lines = value.split('\n');
        var starts = [];
        var position = 0;
        var i;
        for (i = 0; i < lines.length; i++) {
            starts.push(position);
            position += lines[i].length + 1;
        }
        var startLine = value.slice(0, start).split('\n').length - 1;
        var endLine = value.slice(0, end).split('\n').length - 1;
        if (end > start && endLine > startLine && starts[endLine] === end) {
            endLine--;
        }
        if (!event.shiftKey) {
            if (value.slice(start, end).indexOf('\n') !== -1) {
                for (i = startLine; i <= endLine; i++) {
                    lines[i] = '    ' + lines[i];
                }
                var newStart = starts[startLine] + 4 + (start - starts[startLine]);
                var newEnd = end + 4 * (endLine - startLine + 1);
                textarea.value = lines.join('\n');
                textarea.setSelectionRange(newStart, newEnd);
            } else {
                textarea.setRangeText('    ', start, end, 'end');
            }
        } else {
            var cuts = {};
            var removedTotal = 0;
            for (i = startLine; i <= endLine; i++) {
                var match = lines[i].match(/^ {1,4}/);
                if (match) {
                    cuts[i] = match[0].length;
                    removedTotal += match[0].length;
                }
            }
            if (!removedTotal) {
                return;
            }
            for (i = endLine; i >= startLine; i--) {
                if (cuts[i]) {
                    lines[i] = lines[i].slice(cuts[i]);
                }
            }
            var cutAtStart = cuts[startLine] || 0;
            var newStartOut = start - Math.min(cutAtStart, start - starts[startLine]);
            var newEndOut = end - removedTotal;
            if (newEndOut < newStartOut) {
                newEndOut = newStartOut;
            }
            textarea.value = lines.join('\n');
            textarea.setSelectionRange(newStartOut, newEndOut);
        }
        onEditorInput();
    }

    function saveActive() {
        var tab = activeTab();
        if (!tab || tab.type !== 'text') {
            return Promise.resolve();
        }
        if (state.saving) {
            return Promise.resolve();
        }
        if (!tab.dirty) {
            setStatus('No changes to save.');
            return Promise.resolve();
        }
        state.saving = true;
        updateSaveButton();
        setStatus('Saving ' + tab.path + '…');
        var content = tab.content;
        var formData = new FormData();
        formData.append('path', tab.path);
        formData.append('content', content);
        return postForm(cfg.saveUrl, formData).then(function (data) {
            tab.saved = content;
            tab.dirty = tab.content !== tab.saved;
            renderTabs();
            updateDirtyIndicator();
            updateSaveButton();
            var message = data.message || ('The file ' + tab.path + ' is saved.');
            showToast(message, 'ok');
            setStatus(message);
            return data;
        }).catch(function (error) {
            showToast(error.message, 'err');
            setStatus(error.message);
        }).then(function (result) {
            state.saving = false;
            updateSaveButton();
            return result;
        });
    }

    /* Path updates after rename, move or delete */

    function replacePathPrefix(path, oldPrefix, newPrefix) {
        if (path === oldPrefix) {
            return newPrefix;
        }
        if (path.indexOf(oldPrefix + '/') === 0) {
            return newPrefix + path.slice(oldPrefix.length);
        }
        return path;
    }

    function updatePathsAfterMove(oldPath, newPath) {
        state.tabs.forEach(function (tab) {
            var updated = replacePathPrefix(tab.path, oldPath, newPath);
            if (updated !== tab.path) {
                tab.path = updated;
                tab.name = baseName(updated);
            }
        });
        var nextSelected = {};
        Object.keys(state.selected).forEach(function (key) {
            var updated = replacePathPrefix(key, oldPath, newPath);
            var info = state.selected[key];
            info.path = updated;
            info.name = baseName(updated);
            nextSelected[updated] = info;
        });
        state.selected = nextSelected;
        if (state.activePath) {
            state.activePath = replacePathPrefix(state.activePath, oldPath, newPath);
        }
        if (state.currentFolder) {
            state.currentFolder = replacePathPrefix(state.currentFolder, oldPath, newPath);
        }
        var nextExpanded = {};
        Object.keys(state.expanded).forEach(function (key) {
            nextExpanded[replacePathPrefix(key, oldPath, newPath)] = true;
        });
        state.expanded = nextExpanded;
        renderTabs();
        updateCrumbs();
        updateFolderLabels();
        var tab = activeTab();
        if (tab && tab.type === 'image') {
            ui.fmImageName.textContent = tab.path;
            ui.fmImageDownload.href = withQuery(cfg.downloadUrl, {path: tab.path});
            ui.fmImage.alt = tab.name;
        }
    }

    function matchesAnyPrefix(path, prefixes) {
        return prefixes.some(function (prefix) {
            return path === prefix || path.indexOf(prefix + '/') === 0;
        });
    }

    function removePaths(paths) {
        var wasActiveRemoved = state.activePath && matchesAnyPrefix(state.activePath, paths);
        state.tabs = state.tabs.filter(function (tab) {
            return !matchesAnyPrefix(tab.path, paths);
        });
        Object.keys(state.selected).forEach(function (key) {
            if (matchesAnyPrefix(key, paths)) {
                delete state.selected[key];
            }
        });
        if (wasActiveRemoved) {
            var next = state.tabs.length ? state.tabs[state.tabs.length - 1] : null;
            state.activePath = next ? next.path : null;
            renderTabs();
            displayActiveTab(true);
        } else {
            renderTabs();
            updateDirtyIndicator();
            updateSaveButton();
        }
        updateSelectionUi();
    }

    function adjustFolderAfterDelete(paths) {
        var next = state.currentFolder;
        var changed = false;
        paths.forEach(function (prefix) {
            if (next === prefix || next.indexOf(prefix + '/') === 0) {
                next = dirName(prefix);
                changed = true;
            }
        });
        if (changed) {
            setCurrentFolder(next);
        }
    }

    /* Modals for file actions */

    function openNewFileModal() {
        var folder = state.currentFolder;
        openModal({
            title: 'New file',
            submitLabel: 'Create file',
            busyLabel: 'Creating…',
            body:
                '<label>Folder<div class="fm-modal-path">' + esc(folder || 'Site root') + '</div></label>' +
                '<label>File name<input type="text" name="name" id="fmModalName" maxlength="100" required placeholder="index.php" autocomplete="off"></label>' +
                '<p class="fm-modal-hint">Use letters, numbers, dots, spaces, - and _. The new file opens in a tab.</p>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                formData.append('path', folder);
                return postForm(cfg.newUrl, formData).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    var parent = data.parent === undefined ? folder : data.parent;
                    setCurrentFolder(parent);
                    return refreshTree(parent).then(function () {
                        scrollRowIntoView(data.path);
                        if (data.path) {
                            expandChain(data.path);
                        }
                        return openFile(data.path, {focus: true});
                    });
                });
            }
        });
    }

    function openNewFolderModal() {
        var folder = state.currentFolder;
        openModal({
            title: 'New folder',
            submitLabel: 'Create folder',
            busyLabel: 'Creating…',
            body:
                '<label>Inside folder<div class="fm-modal-path">' + esc(folder || 'Site root') + '</div></label>' +
                '<label>Folder name<input type="text" name="name" id="fmModalName" maxlength="100" required placeholder="assets" autocomplete="off"></label>' +
                '<p class="fm-modal-hint">Use letters, numbers, dots, spaces, - and _. The new folder becomes the current folder.</p>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                formData.append('path', folder);
                return postForm(cfg.folderUrl, formData).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    setCurrentFolder(data.path);
                    return refreshTree(data.path);
                });
            }
        });
    }

    function openUploadModal() {
        var folder = state.currentFolder;
        openModal({
            title: 'Upload files',
            submitLabel: 'Upload',
            busyLabel: 'Uploading…',
            body:
                '<label>Upload to<div class="fm-modal-path">' + esc(folder || 'Site root') + '</div></label>' +
                '<label>Files<input type="file" name="files[]" id="fmModalFiles" multiple required></label>' +
                '<label class="fm-modal-checks"><input type="checkbox" name="overwrite" value="1"> Replace an existing file with the same name</label>' +
                '<p class="fm-modal-hint">Choose one or more files, up to 20 at once and 32 MB each. Without the checkbox, an existing file with the same name is not replaced.</p>',
            onSubmit: function (form) {
                var input = byId('fmModalFiles');
                var files = input && input.files ? Array.prototype.slice.call(input.files) : [];
                if (!files.length) {
                    return Promise.reject(new Error('Choose at least one file to upload.'));
                }
                if (files.length > 20) {
                    return Promise.reject(new Error('Choose 20 files or less at one time.'));
                }
                var overwrite = form.querySelector('input[name="overwrite"]');
                return performUpload(files, folder, !!(overwrite && overwrite.checked)).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    return refreshTree(folder);
                });
            }
        });
    }

    function performUpload(files, folder, overwrite) {
        var formData = new FormData();
        files.forEach(function (file) {
            formData.append('files[]', file);
        });
        formData.append('path', folder || '');
        if (overwrite) {
            formData.append('overwrite', '1');
        }
        return postForm(cfg.uploadUrl, formData);
    }

    function openRenameModal(item) {
        openModal({
            title: item.isDir ? 'Rename folder' : 'Rename file',
            submitLabel: 'Rename',
            busyLabel: 'Renaming…',
            selectText: true,
            body:
                '<label>Current path<div class="fm-modal-path">' + esc(item.path) + '</div></label>' +
                '<label>New name<input type="text" name="name" id="fmModalName" maxlength="100" required value="' + esc(item.name) + '" autocomplete="off"></label>' +
                '<p class="fm-modal-hint">The content stays the same. Use letters, numbers, dots, spaces, - and _.</p>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                formData.append('path', item.path);
                var requestedName = String(formData.get('name') || item.name);
                return postForm(cfg.renameUrl, formData).then(function (data) {
                    var newPath = data.path || joinPath(data.parent === undefined ? dirName(item.path) : data.parent, baseName(requestedName));
                    var oldPath = data.old || item.path;
                    if (newPath !== oldPath) {
                        updatePathsAfterMove(oldPath, newPath);
                    }
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    var reveal = data.parent === undefined ? dirName(newPath) : data.parent;
                    return refreshTree(reveal).then(function () {
                        scrollRowIntoView(newPath);
                    });
                });
            }
        });
    }

    function openDeleteModal(items) {
        if (!items || !items.length) {
            return;
        }
        var many = items.length > 1;
        var title = many ? 'Delete ' + items.length + ' items' : (items[0].isDir ? 'Delete folder' : 'Delete file');
        var list = items.map(function (item) {
            return '<li><span class="fm-modal-path" style="display:inline-block">' + esc(item.path) + '</span></li>';
        }).join('');
        var hasFolder = items.some(function (item) { return item.isDir; });
        openModal({
            title: title,
            submitLabel: 'Delete',
            busyLabel: 'Deleting…',
            danger: true,
            body:
                '<p class="fm-modal-hint">This cannot be undone.' + (hasFolder ? ' A folder is removed with all files inside it.' : '') + '</p>' +
                '<ul style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:5px;font-size:12.5px">' + list + '</ul>',
            onSubmit: function () {
                if (!many) {
                    var formData = new FormData();
                    formData.append('path', items[0].path);
                    return postForm(cfg.deleteUrl, formData).then(function (data) {
                        removePaths([items[0].path]);
                        adjustFolderAfterDelete([items[0].path]);
                        showToast(data.message, 'ok');
                        setStatus(data.message);
                        return refreshTree(state.currentFolder);
                    });
                }
                var bulkData = new FormData();
                bulkData.append('action', 'delete');
                bulkData.append('path', state.currentFolder);
                items.forEach(function (item) {
                    bulkData.append('paths[]', item.path);
                });
                return postForm(cfg.bulkUrl, bulkData).then(function (data) {
                    var paths = items.map(function (item) { return item.path; });
                    removePaths(paths);
                    adjustFolderAfterDelete(paths);
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    return refreshTree(state.currentFolder);
                });
            }
        });
    }

    function knownFolders() {
        var set = {};
        Object.keys(state.cache).forEach(function (folder) {
            if (folder) {
                set[folder] = true;
            }
            (state.cache[folder] || []).forEach(function (item) {
                if (item.is_dir) {
                    set[item.path] = true;
                }
            });
        });
        if (state.currentFolder) {
            set[state.currentFolder] = true;
        }
        return Object.keys(set).sort();
    }

    function openCopyMoveModal(mode, items) {
        if (!items || !items.length) {
            return;
        }
        var isMove = mode === 'move';
        var single = items.length === 1;
        var defaultFolder = state.currentFolder;
        if (single) {
            if (dirName(items[0].path) === defaultFolder) {
                defaultFolder = '';
            }
        } else {
            var parents = items.map(function (item) { return dirName(item.path); });
            var common = parents[0];
            for (var i = 1; i < parents.length; i++) {
                if (parents[i] !== common) {
                    common = null;
                    break;
                }
            }
            defaultFolder = (common !== null && common === state.currentFolder) ? '' : state.currentFolder;
        }
        var options = knownFolders().map(function (folder) {
            return '<option value="' + esc(folder) + '"></option>';
        }).join('');
        var paths = items.map(function (item) { return item.path; }).join('\n');
        var title = (isMove ? 'Move ' : 'Copy ') + (single ? (items[0].isDir ? 'folder' : 'file') : items.length + ' items');
        openModal({
            title: title,
            submitLabel: isMove ? 'Move' : 'Copy',
            busyLabel: isMove ? 'Moving…' : 'Copying…',
            body:
                '<label>Items<div class="fm-modal-path" style="white-space:pre-wrap;max-height:90px;overflow:auto">' + esc(paths) + '</div></label>' +
                '<label>Target folder<input type="text" name="folder" id="fmModalFolder" list="fmFolderList" value="' + esc(defaultFolder) + '" placeholder="For example wp-content/uploads" autocomplete="off"><datalist id="fmFolderList">' + options + '</datalist></label>' +
                '<p class="fm-modal-hint">Write a folder path inside the site, or leave it empty for the site root. The target folder must already exist.</p>' +
                '<div class="fm-modal-chips">' +
                '<button type="button" class="fm-chip" data-fill="fmModalFolder" data-value="">Site root</button>' +
                '<button type="button" class="fm-chip" data-fill="fmModalFolder" data-value="' + esc(state.currentFolder) + '">Current folder</button>' +
                '</div>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                var target = normalizePath(formData.get('folder') || '');
                return runTransfer(mode, items, target).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    return refreshTree(state.currentFolder);
                });
            }
        });
    }

    function runTransfer(mode, items, targetFolder) {
        var isMove = mode === 'move';
        if (items.length === 1) {
            var formData = new FormData();
            formData.append('path', items[0].path);
            formData.append('folder', targetFolder);
            return postForm(isMove ? cfg.moveUrl : cfg.copyUrl, formData).then(function (data) {
                var from = data.from || items[0].path;
                var to = data.to || joinPath(targetFolder, baseName(from));
                if (isMove) {
                    updatePathsAfterMove(from, to);
                }
                expandChain(targetFolder);
                return data;
            });
        }
        var bulkData = new FormData();
        bulkData.append('action', isMove ? 'move' : 'copy');
        bulkData.append('path', state.currentFolder);
        items.forEach(function (item) {
            bulkData.append('paths[]', item.path);
        });
        bulkData.append('folder', targetFolder);
        return postForm(cfg.bulkUrl, bulkData).then(function (data) {
            if (isMove) {
                items.forEach(function (item) {
                    var to = joinPath(targetFolder, baseName(item.path));
                    updatePathsAfterMove(item.path, to);
                });
                state.selected = {};
                updateSelectionUi();
            }
            expandChain(targetFolder);
            return data;
        });
    }

    function openChmodModal(items) {
        if (!items || !items.length) {
            return;
        }
        var single = items.length === 1;
        var paths = items.map(function (item) { return item.path; }).join('\n');
        openModal({
            title: single ? 'Permissions' : 'Permissions for ' + items.length + ' items',
            submitLabel: 'Change permissions',
            busyLabel: 'Changing…',
            body:
                '<label>Items<div class="fm-modal-path" style="white-space:pre-wrap;max-height:90px;overflow:auto">' + esc(paths) + '</div></label>' +
                '<label>Mode<input type="text" name="mode" id="fmModalMode" maxlength="4" required value="644" inputmode="numeric" autocomplete="off"></label>' +
                '<p class="fm-modal-hint">Use 3 or 4 octal digits. 644 is usual for files, 755 for folders.</p>' +
                '<div class="fm-modal-chips">' +
                '<button type="button" class="fm-chip" data-fill="fmModalMode" data-value="644">644</button>' +
                '<button type="button" class="fm-chip" data-fill="fmModalMode" data-value="755">755</button>' +
                '<button type="button" class="fm-chip" data-fill="fmModalMode" data-value="775">775</button>' +
                '<button type="button" class="fm-chip" data-fill="fmModalMode" data-value="600">600</button>' +
                '</div>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                if (single) {
                    formData.append('path', items[0].path);
                    return postForm(cfg.chmodUrl, formData).then(function (data) {
                        showToast(data.message, 'ok');
                        setStatus(data.message);
                        return data;
                    });
                }
                var bulkData = new FormData();
                bulkData.append('action', 'chmod');
                bulkData.append('path', state.currentFolder);
                bulkData.append('mode', String(formData.get('mode') || ''));
                items.forEach(function (item) {
                    bulkData.append('paths[]', item.path);
                });
                return postForm(cfg.bulkUrl, bulkData).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    return data;
                });
            }
        });
    }

    function padNumber(number) {
        return number < 10 ? '0' + number : String(number);
    }

    function openZipModal(items) {
        if (!items || !items.length) {
            return;
        }
        var many = items.length > 1;
        if (many) {
            var mixed = items.some(function (item) {
                return dirName(item.path) !== state.currentFolder;
            });
            if (mixed) {
                showToast('Tick items in the same folder to zip them together.', 'err');
                return;
            }
        }
        var now = new Date();
        var stamp = String(now.getFullYear()) + padNumber(now.getMonth() + 1) + padNumber(now.getDate()) + '-' + padNumber(now.getHours()) + padNumber(now.getMinutes()) + padNumber(now.getSeconds());
        var defaultName = many ? ('archive-' + stamp + '.zip') : (items[0].name + '.zip');
        var paths = items.map(function (item) { return item.path; }).join('\n');
        openModal({
            title: many ? 'Zip ' + items.length + ' items' : 'Compress to ZIP',
            submitLabel: 'Create ZIP',
            busyLabel: 'Zipping…',
            selectText: true,
            body:
                '<label>Items<div class="fm-modal-path" style="white-space:pre-wrap;max-height:90px;overflow:auto">' + esc(paths) + '</div></label>' +
                '<label>ZIP file name<input type="text" name="name" id="fmModalName" maxlength="80" required value="' + esc(defaultName) + '" autocomplete="off"></label>' +
                '<p class="fm-modal-hint">Use a short name that ends with .zip. The archive is made in the folder that holds the items.</p>',
            onSubmit: function (form) {
                var formData = new FormData(form);
                if (many) {
                    formData.append('action', 'zip');
                    formData.append('path', state.currentFolder);
                    items.forEach(function (item) {
                        formData.append('paths[]', item.path);
                    });
                } else {
                    formData.append('path', items[0].path);
                }
                return postForm(many ? cfg.bulkUrl : cfg.archiveUrl, formData).then(function (data) {
                    showToast(data.message, 'ok');
                    setStatus(data.message);
                    var reveal = many ? state.currentFolder : (items[0].isDir ? items[0].path : dirName(items[0].path));
                    expandChain(reveal);
                    return refreshTree(reveal);
                });
            }
        });
    }

    function runExtract(item) {
        var formData = new FormData();
        formData.append('path', item.path);
        setStatus('Extracting ' + item.name + '…');
        return postForm(cfg.extractUrl, formData).then(function (data) {
            showToast(data.message, 'ok');
            setStatus(data.message);
            var folder = data.folder || joinPath(dirName(item.path), item.name.replace(/\.zip$/i, '') + '-extract');
            setCurrentFolder(folder);
            expandChain(folder);
            return refreshTree(folder);
        }).catch(function (error) {
            showToast(error.message, 'err');
            setStatus(error.message);
        });
    }

    /* Context menu */

    function hideMenu() {
        ui.fmMenu.hidden = true;
        menuItem = null;
    }

    function openRowMenu(item, x, y) {
        menuItem = item;
        var ext = extOf(item.name);
        var buttons = [];
        function add(action, label, danger) {
            buttons.push('<button type="button" role="menuitem" data-menu-action="' + action + '"' + (danger ? ' class="danger"' : '') + '>' + esc(label) + '</button>');
        }
        if (item.isDir) {
            add('open', 'Open folder');
            add('openNew', 'New file here');
            add('openFolderNew', 'New folder here');
            add('openUpload', 'Upload here');
        } else {
            add('open', item.image ? 'Preview image' : 'Open in editor');
            add('openNew', 'New file here');
            add('openFolderNew', 'New folder here');
            add('openUpload', 'Upload here');
            add('download', 'Download');
        }
        buttons.push('<hr>');
        add('rename', 'Rename…');
        add('copy', 'Copy to…');
        add('move', 'Move to…');
        if (!item.isDir && ext === 'zip') {
            add('extract', 'Extract here');
        }
        add('zip', 'Compress to ZIP…');
        add('chmod', 'Permissions…');
        buttons.push('<hr>');
        add('delete', 'Delete…', true);
        ui.fmMenu.innerHTML = buttons.join('');
        ui.fmMenu.hidden = false;
        var width = ui.fmMenu.offsetWidth || 200;
        var height = ui.fmMenu.offsetHeight || 260;
        var left = Math.min(Math.max(8, x), window.innerWidth - width - 8);
        var top = Math.min(Math.max(8, y), window.innerHeight - height - 8);
        ui.fmMenu.style.left = Math.max(8, left) + 'px';
        ui.fmMenu.style.top = Math.max(8, top) + 'px';
    }

    function openRowMenuFromButton(row, button) {
        var rect = button.getBoundingClientRect();
        openRowMenu(itemFromRow(row), rect.left, rect.bottom + 2);
    }

    function runMenuAction(action, item) {
        var folder;
        if (!item) {
            return;
        }
        if (action === 'open') {
            if (item.isDir) {
                setCurrentFolder(item.path);
                toggleFolder(item.path);
            } else {
                setCurrentFolder(dirName(item.path));
                openFile(item.path, {focus: true});
            }
            return;
        }
        if (action === 'openNew') {
            folder = item.isDir ? item.path : dirName(item.path);
            setCurrentFolder(folder);
            expandChain(folder);
            openNewFileModal();
            return;
        }
        if (action === 'openFolderNew') {
            folder = item.isDir ? item.path : dirName(item.path);
            setCurrentFolder(folder);
            expandChain(folder);
            openNewFolderModal();
            return;
        }
        if (action === 'openUpload') {
            folder = item.isDir ? item.path : dirName(item.path);
            setCurrentFolder(folder);
            expandChain(folder);
            openUploadModal();
            return;
        }
        if (action === 'download') {
            window.location.href = withQuery(cfg.downloadUrl, {path: item.path});
            setStatus('Downloading ' + item.name + '…');
            return;
        }
        if (action === 'rename') {
            openRenameModal(item);
            return;
        }
        if (action === 'copy') {
            openCopyMoveModal('copy', [item]);
            return;
        }
        if (action === 'move') {
            openCopyMoveModal('move', [item]);
            return;
        }
        if (action === 'extract') {
            runExtract(item);
            return;
        }
        if (action === 'zip') {
            openZipModal([item]);
            return;
        }
        if (action === 'chmod') {
            openChmodModal([item]);
            return;
        }
        if (action === 'delete') {
            openDeleteModal([item]);
        }
    }

    /* Side panels and hidden files */

    function setSidePanel(panel) {
        var search = panel === 'search';
        ui.fmExplorerPanel.hidden = search;
        ui.fmSearchPanel.hidden = !search;
        Array.prototype.forEach.call(root.querySelectorAll('[data-fm-panel]'), function (button) {
            button.classList.toggle('active', button.dataset.fmPanel === panel);
        });
        if (search) {
            var input = byId('fmSearchInput');
            if (input) {
                setTimeout(function () {
                    if (window.innerWidth > 760) {
                        input.focus();
                    }
                }, 30);
            }
        }
    }

    function updateHiddenButton() {
        ui.fmHiddenBtn.textContent = state.hidden ? 'Hide hidden files' : 'Show hidden files';
    }

    function toggleHidden() {
        state.hidden = !state.hidden;
        updateHiddenButton();
        if (!state.hidden) {
            Object.keys(state.selected).forEach(function (key) {
                if (state.selected[key].name.charAt(0) === '.') {
                    delete state.selected[key];
                }
            });
            Object.keys(state.expanded).forEach(function (key) {
                if (key && baseName(key).charAt(0) === '.') {
                    delete state.expanded[key];
                }
            });
        }
        updateSelectionUi();
        setStatus(state.hidden ? 'Hidden files are shown.' : 'Hidden files are hidden.');
        refreshTree(state.currentFolder);
    }

    /* File tree events */

    ui.fmTree.addEventListener('click', function (event) {
        var row = event.target.closest('.fm-row');
        if (!row) {
            return;
        }
        var path = row.dataset.path;
        var isDir = row.dataset.dir === '1';

        if (event.target.closest('.fm-row-check')) {
            event.preventDefault();
            event.stopPropagation();
            toggleSelect(row);
            return;
        }
        if (event.target.closest('.fm-row-more')) {
            event.preventDefault();
            event.stopPropagation();
            openRowMenuFromButton(row, event.target.closest('.fm-row-more'));
            return;
        }
        if (event.target.closest('.fm-row-quick')) {
            event.preventDefault();
            event.stopPropagation();
            setCurrentFolder(dirName(path));
            openFile(path, {focus: false});
            return;
        }
        if (event.target.closest('.fm-row-toggle')) {
            event.preventDefault();
            event.stopPropagation();
            if (isDir) {
                setCurrentFolder(path);
                toggleFolder(path);
            } else {
                setCurrentFolder(dirName(path));
                openFile(path, {focus: true});
            }
            return;
        }
        var link = event.target.closest('.fm-row-name');
        if (link && (event.ctrlKey || event.metaKey || event.shiftKey)) {
            return;
        }
        if (link) {
            event.preventDefault();
        }
        if (isDir) {
            setCurrentFolder(path);
            toggleFolder(path);
            row.focus();
        } else {
            setCurrentFolder(dirName(path));
            openFile(path, {focus: true});
            if (window.innerWidth <= 760) {
                root.classList.remove('fm-side-open');
            }
        }
    });

    ui.fmTree.addEventListener('contextmenu', function (event) {
        var row = event.target.closest('.fm-row');
        if (!row) {
            return;
        }
        event.preventDefault();
        openRowMenu(itemFromRow(row), event.clientX, event.clientY);
    });

    ui.fmTree.addEventListener('keydown', function (event) {
        var row = event.target.closest('.fm-row');
        if (!row) {
            return;
        }
        var item = itemFromRow(row);
        if (event.key === 'Enter') {
            event.preventDefault();
            if (item.isDir) {
                setCurrentFolder(item.path);
                toggleFolder(item.path);
            } else {
                setCurrentFolder(dirName(item.path));
                openFile(item.path, {focus: true});
            }
        } else if (event.key === 'F2') {
            event.preventDefault();
            openRenameModal(item);
        } else if (event.key === 'Delete') {
            event.preventDefault();
            openDeleteModal([item]);
        } else if (event.key === 'ArrowRight' && item.isDir) {
            event.preventDefault();
            if (!state.expanded[item.path]) {
                toggleFolder(item.path);
            }
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            if (item.isDir && state.expanded[item.path]) {
                toggleFolder(item.path);
            } else {
                var parent = dirName(item.path);
                setCurrentFolder(parent);
                scrollRowIntoView(parent);
            }
        }
    });

    /* Tab events */

    ui.fmTabs.addEventListener('click', function (event) {
        var tab = event.target.closest('.fm-tab');
        if (!tab) {
            return;
        }
        if (event.target.closest('.fm-tab-close')) {
            event.preventDefault();
            event.stopPropagation();
            closeTab(tab.dataset.path);
            return;
        }
        activateTab(tab.dataset.path);
    });

    ui.fmTabs.addEventListener('auxclick', function (event) {
        if (event.button !== 1) {
            return;
        }
        var tab = event.target.closest('.fm-tab');
        if (tab) {
            event.preventDefault();
            closeTab(tab.dataset.path);
        }
    });

    ui.fmTextarea.addEventListener('input', onEditorInput);
    ui.fmTextarea.addEventListener('scroll', syncScroll);
    ui.fmTextarea.addEventListener('keydown', function (event) {
        if (event.key === 'Tab' && !event.ctrlKey && !event.metaKey && !event.altKey) {
            event.preventDefault();
            handleTabKey(event);
        }
    });
    ['click', 'keyup', 'mouseup', 'select', 'focus'].forEach(function (name) {
        ui.fmTextarea.addEventListener(name, updateCursor);
    });
    document.addEventListener('selectionchange', function () {
        if (document.activeElement === ui.fmTextarea) {
            updateCursor();
        }
    });

    ui.fmTabs.addEventListener('dblclick', function (event) {
        var tab = event.target.closest('.fm-tab');
        if (tab) {
            // A double click on a tab keeps it open. This hook only prevents
            // accidental text selection.
            event.preventDefault();
        }
    });

    /* Toolbar and sidebar buttons */

    byId('fmNewFileBtn').addEventListener('click', openNewFileModal);
    byId('fmSideNewFile').addEventListener('click', openNewFileModal);
    byId('fmActNewFile').addEventListener('click', openNewFileModal);
    byId('fmWelcomeNew').addEventListener('click', openNewFileModal);
    byId('fmNewFolderBtn').addEventListener('click', openNewFolderModal);
    byId('fmSideNewFolder').addEventListener('click', openNewFolderModal);
    byId('fmActNewFolder').addEventListener('click', openNewFolderModal);
    byId('fmUploadBtn').addEventListener('click', openUploadModal);
    byId('fmActUpload').addEventListener('click', openUploadModal);
    byId('fmWelcomeUpload').addEventListener('click', openUploadModal);
    ui.fmSaveBtn.addEventListener('click', saveActive);

    byId('fmSideRefresh').addEventListener('click', function () {
        setStatus('Refreshing files…');
        refreshTree(state.currentFolder).then(function () {
            setStatus('Files are up to date.');
        });
    });

    ui.fmHiddenBtn.addEventListener('click', toggleHidden);

    Array.prototype.forEach.call(root.querySelectorAll('[data-fm-panel]'), function (button) {
        button.addEventListener('click', function () {
            setSidePanel(button.dataset.fmPanel);
            if (window.innerWidth <= 760) {
                root.classList.add('fm-side-open');
            }
        });
    });

    byId('fmSearchClose').addEventListener('click', function () {
        setSidePanel('explorer');
    });
    byId('fmSearchBack').addEventListener('click', function () {
        setSidePanel('explorer');
    });

    ui.fmToggleSide.addEventListener('click', function () {
        root.classList.toggle('fm-side-open');
    });

    ui.fmCrumbs.addEventListener('click', function (event) {
        var crumb = event.target.closest('.fm-crumb');
        if (!crumb) {
            return;
        }
        var path = crumb.dataset.path || '';
        setCurrentFolder(path);
        expandChain(path);
        revealFolder(path);
    });

    ui.fmMain.addEventListener('click', function (event) {
        if (window.innerWidth <= 760 && root.classList.contains('fm-side-open') && !event.target.closest('#fmSide') && !event.target.closest('#fmToggleSide')) {
            root.classList.remove('fm-side-open');
        }
    });

    /* Bulk actions */

    ui.fmBulkBar.addEventListener('click', function (event) {
        var button = event.target.closest('[data-bulk]');
        if (!button) {
            return;
        }
        var items = selectedItems();
        if (!items.length) {
            return;
        }
        var action = button.dataset.bulk;
        if (action === 'delete') {
            openDeleteModal(items);
        } else if (action === 'zip') {
            openZipModal(items);
        } else if (action === 'copy') {
            openCopyMoveModal('copy', items);
        } else if (action === 'move') {
            openCopyMoveModal('move', items);
        } else if (action === 'chmod') {
            openChmodModal(items);
        }
    });

    byId('fmBulkClear').addEventListener('click', clearSelection);

    /* Context menu events */

    ui.fmMenu.addEventListener('click', function (event) {
        var button = event.target.closest('button[data-menu-action]');
        if (!button || button.disabled) {
            return;
        }
        var action = button.dataset.menuAction;
        var item = menuItem;
        hideMenu();
        runMenuAction(action, item);
    });

    document.addEventListener('click', function (event) {
        if (!ui.fmMenu.hidden && !event.target.closest('#fmMenu')) {
            hideMenu();
        }
    });

    document.addEventListener('contextmenu', function (event) {
        if (!ui.fmMenu.hidden && !event.target.closest('#fmMenu') && !event.target.closest('#fmTree')) {
            hideMenu();
        }
    });

    /* Drag and drop upload */

    function hasFiles(event) {
        return !!(event.dataTransfer && Array.prototype.indexOf.call(event.dataTransfer.types || [], 'Files') !== -1);
    }

    ['dragenter', 'dragover'].forEach(function (name) {
        root.addEventListener(name, function (event) {
            if (!hasFiles(event)) {
                return;
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            ui.fmDropFolder.textContent = state.currentFolder || cfg.website;
            ui.fmDropVeil.hidden = false;
        });
    });

    root.addEventListener('dragleave', function (event) {
        if (!hasFiles(event)) {
            return;
        }
        if (event.relatedTarget && root.contains(event.relatedTarget)) {
            return;
        }
        ui.fmDropVeil.hidden = true;
    });

    root.addEventListener('drop', function (event) {
        if (!hasFiles(event)) {
            return;
        }
        event.preventDefault();
        ui.fmDropVeil.hidden = true;
        var files = Array.prototype.slice.call(event.dataTransfer.files || []);
        if (!files.length) {
            return;
        }
        if (files.length > 20) {
            showToast('Upload 20 files or less at one time.', 'err');
            return;
        }
        setStatus('Uploading ' + files.length + (files.length === 1 ? ' file' : ' files') + '…');
        performUpload(files, state.currentFolder, false).then(function (data) {
            showToast(data.message, 'ok');
            setStatus(data.message);
            return refreshTree(state.currentFolder);
        }).catch(function (error) {
            showToast(error.message, 'err');
            setStatus(error.message);
        });
    });

    /* Keyboard shortcuts */

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            if (!ui.fmMenu.hidden) {
                hideMenu();
            } else if (!ui.fmModal.hidden) {
                closeModal();
            } else if (root.classList.contains('fm-side-open') && window.innerWidth <= 760) {
                root.classList.remove('fm-side-open');
            }
            return;
        }
        if ((event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S')) {
            if (!ui.fmModal.hidden) {
                return;
            }
            event.preventDefault();
            saveActive();
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 760) {
            root.classList.remove('fm-side-open');
        }
    });

    window.addEventListener('beforeunload', function (event) {
        var dirty = state.tabs.some(function (tab) { return tab.dirty; });
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
            return '';
        }
        return undefined;
    });

    /* Start */

    function initInitialTab() {
        var initialPath = normalizePath(root.dataset.openPath || '');
        if (!initialPath) {
            state.activePath = null;
            displayActiveTab(false);
            return;
        }
        var content = ui.fmTextarea ? ui.fmTextarea.value : '';
        var tab = {
            path: initialPath,
            name: baseName(initialPath),
            type: 'text',
            content: content,
            saved: content,
            dirty: false,
            scrollTop: 0,
            scrollLeft: 0,
            caretStart: 0,
            caretEnd: 0
        };
        state.tabs = [tab];
        state.activePath = initialPath;
        renderTabs();
        displayActiveTab(true);
        var line = parseInt(root.dataset.line || '0', 10);
        if (line > 1) {
            gotoLine(line, false);
        }
    }

    updateHiddenButton();
    setCurrentFolder(state.currentFolder);
    initInitialTab();
    initTree();
})();
