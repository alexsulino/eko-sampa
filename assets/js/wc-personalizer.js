/**
 * WooCommerce product personalization modal (fork session → iframe editor).
 */
(function () {
    'use strict';

    const cfg = window.ekoSampaWcPersonalizer || {};
    const restRoot = String(cfg.restRoot || '').replace(/\/?$/, '/');
    const nonce = String(cfg.nonce || '');
    const productId = parseInt(String(cfg.productId || '0'), 10);
    const editorBase = String(cfg.editorBaseUrl || '');
    const templates = Array.isArray(cfg.templates) ? cfg.templates : [];

    const state = {
        open: false,
        sessionTemplateId: 0,
        sessionToken: '',
        sourceTemplateId: 0,
        busy: false,
    };

    function el(sel) {
        return document.querySelector(sel);
    }

    function setHidden(node, hidden) {
        if (!node) {
            return;
        }
        if (hidden) {
            node.setAttribute('hidden', '');
            node.setAttribute('aria-hidden', 'true');
        } else {
            node.removeAttribute('hidden');
            node.removeAttribute('aria-hidden');
        }
    }

    function showError(msg) {
        const box = el('[data-eko-wc-error]');
        if (!box) {
            return;
        }
        box.textContent = msg || '';
        setHidden(box, !msg);
    }

    function setBusy(busy) {
        state.busy = busy;
        const loading = el('[data-eko-wc-loading]');
        setHidden(loading, !busy);
    }

    async function api(path, options) {
        const url = restRoot + path.replace(/^\//, '');
        const headers = Object.assign(
            {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
            },
            (options && options.headers) || {}
        );
        const res = await fetch(url, Object.assign({}, options || {}, { headers }));
        let data = null;
        try {
            data = await res.json();
        } catch (e) {
            data = null;
        }
        if (!res.ok) {
            const msg =
                (data && data.message) ||
                (data && data.code) ||
                'Request failed (' + res.status + ')';
            throw new Error(String(msg));
        }
        return data;
    }

    function buildEditorUrl(query) {
        let base = editorBase.trim();
        if (base.indexOf('http') !== 0) {
            base = window.location.origin.replace(/\/?$/, '/') + base.replace(/^\//, '');
        }
        const u = new URL(base);
        Object.keys(query).forEach(function (key) {
            if (query[key] != null && query[key] !== '') {
                u.searchParams.set(key, String(query[key]));
            }
        });
        return u.toString();
    }

    function renderTemplates() {
        const grid = el('[data-eko-wc-templates]');
        const picker = el('[data-eko-wc-picker]');
        if (!grid) {
            return;
        }
        grid.innerHTML = '';
        if (!templates.length) {
            showError(cfg.i18n && cfg.i18n.noTemplates ? cfg.i18n.noTemplates : 'No templates available.');
            setHidden(picker, true);
            return;
        }

        templates.forEach(function (tpl) {
            const id = parseInt(String(tpl.template_id || '0'), 10);
            if (!id) {
                return;
            }
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'eko-wc-personalizer__card';
            btn.setAttribute('data-template-id', String(id));

            const thumb = document.createElement('div');
            thumb.className = 'eko-wc-personalizer__card-thumb';
            if (tpl.thumbnail_url) {
                thumb.style.backgroundImage = 'url("' + String(tpl.thumbnail_url).replace(/"/g, '\\"') + '")';
            }

            const body = document.createElement('div');
            body.className = 'eko-wc-personalizer__card-body';

            const title = document.createElement('p');
            title.className = 'eko-wc-personalizer__card-title';
            title.textContent = String(tpl.nome || 'Template #' + id);

            const meta = document.createElement('p');
            meta.className = 'eko-wc-personalizer__card-meta';
            meta.textContent = String(tpl.categoria || tpl.template_type || '');

            body.appendChild(title);
            body.appendChild(meta);
            btn.appendChild(thumb);
            btn.appendChild(body);
            btn.addEventListener('click', function () {
                void startSession(id);
            });
            grid.appendChild(btn);
        });

        if (templates.length === 1) {
            void startSession(parseInt(String(templates[0].template_id || '0'), 10));
        }
    }

    function showEditor(query) {
        const iframe = el('[data-eko-wc-iframe]');
        const picker = el('[data-eko-wc-picker]');
        const done = el('[data-eko-wc-done]');
        setHidden(picker, true);
        setHidden(done, false);
        if (iframe) {
            iframe.src = buildEditorUrl(query);
            setHidden(iframe, false);
        }
    }

    async function startSession(templateId) {
        if (!productId || !templateId || state.busy) {
            return;
        }
        showError('');
        setBusy(true);
        state.sourceTemplateId = templateId;

        const body = { template_id: templateId };
        if (state.sessionTemplateId > 0 && state.sessionToken) {
            body.reuse = {
                session_template_id: state.sessionTemplateId,
                session_token: state.sessionToken,
            };
        }

        try {
            const data = await api('wc/products/' + productId + '/session', {
                method: 'POST',
                body: JSON.stringify(body),
            });
            const sid = data && data.id ? parseInt(String(data.id), 10) : 0;
            const tok = data && data.session_token ? String(data.session_token) : '';
            const q =
                data && data.derivation && data.derivation.editor_query
                    ? data.derivation.editor_query
                    : {
                          template_id: sid,
                          session_token: tok,
                          eko_wc_embed: '1',
                          product_id: productId,
                      };
            if (!sid || !tok) {
                throw new Error(cfg.i18n && cfg.i18n.badSession ? cfg.i18n.badSession : 'Invalid session response.');
            }
            state.sessionTemplateId = sid;
            state.sessionToken = tok;
            showEditor(q);
        } catch (e) {
            showError(String((e && e.message) || e));
        } finally {
            setBusy(false);
        }
    }

    async function finalizeSession() {
        if (!productId || !state.sessionTemplateId || !state.sessionToken || state.busy) {
            return;
        }
        showError('');
        setBusy(true);
        try {
            await api('wc/products/' + productId + '/session', {
                method: 'POST',
                body: JSON.stringify({
                    finalize: true,
                    session_template_id: state.sessionTemplateId,
                    session_token: state.sessionToken,
                }),
            });
            closeModal(true);
            window.alert(
                cfg.i18n && cfg.i18n.saved ? cfg.i18n.saved : 'Personalização salva. Você pode continuar comprando.'
            );
        } catch (e) {
            showError(String((e && e.message) || e));
        } finally {
            setBusy(false);
        }
    }

    function openModal() {
        const root = el('#eko-wc-personalizer');
        if (!root || state.open) {
            return;
        }
        state.open = true;
        root.removeAttribute('hidden');
        root.setAttribute('aria-hidden', 'false');
        document.body.classList.add('eko-wc-personalizer-open');
        showError('');
        setHidden(el('[data-eko-wc-iframe]'), true);
        setHidden(el('[data-eko-wc-done]'), true);
        setHidden(el('[data-eko-wc-picker]'), false);
        renderTemplates();
    }

    function closeModal(reset) {
        const root = el('#eko-wc-personalizer');
        if (!root) {
            return;
        }
        state.open = false;
        root.setAttribute('hidden', '');
        root.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('eko-wc-personalizer-open');
        const iframe = el('[data-eko-wc-iframe]');
        if (iframe) {
            iframe.removeAttribute('src');
            setHidden(iframe, true);
        }
        if (reset) {
            state.sessionTemplateId = 0;
            state.sessionToken = '';
            state.sourceTemplateId = 0;
        }
        showError('');
        setBusy(false);
    }

    function bind() {
        document.addEventListener('click', function (ev) {
            const t = ev.target;
            if (!t || !t.closest) {
                return;
            }
            if (t.closest('[data-eko-wc-personalize]')) {
                ev.preventDefault();
                openModal();
                return;
            }
            if (t.closest('[data-eko-wc-close]')) {
                ev.preventDefault();
                closeModal(false);
                return;
            }
            if (t.closest('[data-eko-wc-done]')) {
                ev.preventDefault();
                void finalizeSession();
            }
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && state.open) {
                closeModal(false);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();
