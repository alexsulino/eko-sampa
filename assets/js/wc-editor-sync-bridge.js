/**
 * WC iframe bridge: parent postMessage → editor sessionAutosaveFlush → response.
 * Does not modify editor-canvas.js; locates Alpine instance at runtime.
 */
(function () {
    'use strict';

    const ORIGIN = window.location.origin;

    function findEditorComponent() {
        const root =
            document.querySelector('[x-data*="ekoEditorCanvasFactory"]') ||
            document.querySelector('[x-data]');
        if (!root || typeof window.Alpine === 'undefined' || typeof window.Alpine.$data !== 'function') {
            return null;
        }

        return window.Alpine.$data(root);
    }

    function waitForEditor(maxMs) {
        const deadline = Date.now() + maxMs;
        return new Promise(function (resolve, reject) {
            (function poll() {
                const data = findEditorComponent();
                if (data && typeof data.sessionAutosaveFlush === 'function') {
                    resolve(data);
                    return;
                }
                if (Date.now() >= deadline) {
                    reject(new Error('Editor not ready'));
                    return;
                }
                setTimeout(poll, 100);
            })();
        });
    }

    function waitForPersistIdle(data, maxMs) {
        const deadline = Date.now() + maxMs;
        return new Promise(function (resolve, reject) {
            (function poll() {
                if (!data._persistRunning) {
                    resolve();
                    return;
                }
                if (Date.now() >= deadline) {
                    reject(new Error('Save still in progress'));
                    return;
                }
                setTimeout(poll, 50);
            })();
        });
    }

    function postReply(source, origin, payload) {
        if (!source || typeof source.postMessage !== 'function') {
            return;
        }
        const targetOrigin = origin && origin !== 'null' ? origin : ORIGIN;
        source.postMessage(payload, targetOrigin);
    }

    window.addEventListener('message', function (ev) {
        const data = ev.data;
        if (!data || data.type !== 'eko_sampa_request_sync') {
            return;
        }
        if (ev.origin !== ORIGIN) {
            return;
        }

        void (async function () {
            try {
                const editor = await waitForEditor(12000);
                if (editor._persistRunning) {
                    await waitForPersistIdle(editor, 10000);
                }
                const hadChanges = !!editor.hasUnsavedChanges;
                if (editor._sessionAutosaveTimer) {
                    clearTimeout(editor._sessionAutosaveTimer);
                    editor._sessionAutosaveTimer = null;
                }
                await editor.sessionAutosaveFlush();
                await waitForPersistIdle(editor, 10000);
                if (hadChanges) {
                    const sr = String(editor.saveResult || '');
                    if (sr.indexOf('guardado') === -1 && sr.indexOf('Gravado') === -1) {
                        throw new Error(sr || 'Could not save pending changes');
                    }
                }
                postReply(ev.source, ev.origin, {
                    type: 'eko_sampa_sync_completed',
                    ok: true,
                });
            } catch (e) {
                postReply(ev.source, ev.origin, {
                    type: 'eko_sampa_sync_completed',
                    ok: false,
                    error: String((e && e.message) || e || 'Sync failed'),
                });
            }
        })();
    });
})();
