(function () {
    'use strict';

    var root = document.getElementById('terminalWorkspace');
    var screen = document.getElementById('terminalScreen');

    if (!root || !screen || typeof window.Terminal !== 'function') {
        return;
    }

    var term = new window.Terminal({
        cursorBlink: true,
        fontFamily: "ui-monospace, SFMono-Regular, Menlo, Consolas, 'Courier New', monospace",
        fontSize: 13,
        lineHeight: 1.2,
        scrollback: 5000,
        theme: {
            background: '#0b1020',
            foreground: '#d5daea',
            cursor: '#4ade80',
            selectionBackground: '#334155'
        }
    });

    var fit = null;

    if (window.FitAddon && typeof window.FitAddon.FitAddon === 'function') {
        fit = new window.FitAddon.FitAddon();
        term.loadAddon(fit);
    }

    term.open(screen);

    var urls = {
        start: root.dataset.start,
        output: root.dataset.output,
        input: root.dataset.input,
        resize: root.dataset.resize,
        reset: root.dataset.reset
    };

    var tokenMeta = document.querySelector('meta[name="csrf-token"]');
    var token = tokenMeta ? tokenMeta.getAttribute('content') : '';
    var encoder = new TextEncoder();

    var generation = 0;
    var offset = 0;
    var problemShown = false;
    var inputQueue = [];
    var sendingInput = false;
    var resizeTimer = null;

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body || {})
        }).then(function (response) {
            return response.text().then(function (text) {
                var data = null;

                try {
                    data = JSON.parse(text);
                } catch (error) {
                    data = null;
                }

                if (!data || typeof data !== 'object') {
                    return { ok: false, error: 'The panel did not answer. Reload the page and sign in again.' };
                }

                if (response.ok && data.ok === undefined) {
                    data.ok = true;
                }

                if (!data.ok) {
                    data.error = data.error || data.message || 'The request failed.';
                }

                return data;
            });
        });
    }

    function fitNow() {
        if (!fit) {
            return;
        }

        try {
            fit.fit();
        } catch (error) {
            // The terminal is hidden or has no size yet.
        }
    }

    function decodeBase64(text) {
        var binary = window.atob(text || '');
        var bytes = new Uint8Array(binary.length);

        for (var i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes;
    }

    function toHex(text) {
        var bytes = encoder.encode(text);
        var parts = [];

        for (var i = 0; i < bytes.length; i++) {
            var part = bytes[i].toString(16);
            parts.push(part.length < 2 ? '0' + part : part);
        }

        return parts.join(' ');
    }

    function showProblem(message) {
        if (problemShown) {
            return;
        }

        problemShown = true;
        term.write('\r\n\x1b[33m' + message + '\x1b[0m\r\n');
    }

    function queueInput(text) {
        if (!text) {
            return;
        }

        var chars = Array.from(text);

        for (var i = 0; i < chars.length; i += 400) {
            inputQueue.push(chars.slice(i, i + 400).join(''));
        }

        flushInput();
    }

    function flushInput() {
        if (sendingInput || inputQueue.length === 0) {
            return;
        }

        sendingInput = true;
        var chunk = inputQueue.shift();

        post(urls.input, { hex: toHex(chunk) }).then(function (result) {
            if (!result.ok) {
                showProblem(result.error || 'The keyboard input failed.');
            }
        }).catch(function () {
            showProblem('The panel cannot reach the server. Trying again.');
        }).then(function () {
            sendingInput = false;
            flushInput();
        });
    }

    function poll(id) {
        if (id !== generation) {
            return;
        }

        post(urls.output, { offset: offset }).then(function (result) {
            if (id !== generation) {
                return;
            }

            if (!result.ok) {
                showProblem(result.error || 'The terminal connection failed. Trying again.');
                setTimeout(function () { poll(id); }, 1500);
                return;
            }

            problemShown = false;

            if (typeof result.offset === 'number') {
                offset = result.offset;
            }

            if (result.data) {
                term.write(decodeBase64(result.data));
            }

            poll(id);
        }).catch(function () {
            if (id !== generation) {
                return;
            }

            showProblem('The panel cannot reach the server. Trying again.');
            setTimeout(function () { poll(id); }, 1500);
        });
    }

    function start(id) {
        fitNow();

        post(urls.start, { cols: term.cols, rows: term.rows }).then(function (result) {
            if (id !== generation) {
                return;
            }

            if (!result.ok) {
                term.write('\r\n\x1b[31m' + (result.error || 'The terminal did not start.') + '\x1b[0m\r\n');
                return;
            }

            offset = 0;
            poll(id);
        }).catch(function () {
            if (id !== generation) {
                return;
            }

            term.write('\r\n\x1b[31mThe panel cannot reach the server.\x1b[0m\r\n');
        });
    }

    function restart() {
        if (!window.confirm('Start a new root shell? The current shell and its running commands stop.')) {
            return;
        }

        generation += 1;
        var id = generation;
        offset = 0;
        inputQueue = [];
        sendingInput = false;
        problemShown = false;

        post(urls.reset, {}).then(function (result) {
            if (id !== generation) {
                return;
            }

            if (!result.ok) {
                term.write('\r\n\x1b[31m' + (result.error || 'The shell could not restart.') + '\x1b[0m\r\n');
                return;
            }

            term.reset();
            start(id);
        }).catch(function () {
            if (id !== generation) {
                return;
            }

            term.write('\r\n\x1b[31mThe panel cannot reach the server.\x1b[0m\r\n');
        });
    }

    term.onData(function (data) {
        queueInput(data);
    });

    term.onResize(function (size) {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            post(urls.resize, { cols: size.cols, rows: size.rows }).catch(function () {
                // The next input sends the new size again after a new start.
            });
        }, 200);
    });

    var copyBtn = document.getElementById('termCopy');
    var restartBtn = document.getElementById('termRestart');

    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var text = term.getSelection();

            if (!text) {
                term.selectAll();
                text = term.getSelection();
                term.clearSelection();
            }

            if (!text) {
                return;
            }

            function done() {
                copyBtn.textContent = 'Copied';
                setTimeout(function () { copyBtn.textContent = 'Copy selection'; }, 1500);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, fallback);
            } else {
                fallback();
            }

            function fallback() {
                var area = document.createElement('textarea');
                area.value = text;
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();

                try {
                    document.execCommand('copy');
                    done();
                } catch (error) {
                    // Nothing to copy, or the browser refused.
                }

                area.remove();
            }
        });
    }

    if (restartBtn) {
        restartBtn.addEventListener('click', restart);
    }

    window.addEventListener('resize', function () {
        fitNow();
    });

    if (typeof window.ResizeObserver === 'function') {
        new window.ResizeObserver(function () {
            fitNow();
        }).observe(screen);
    }

    term.focus();
    generation += 1;
    start(generation);
})();
