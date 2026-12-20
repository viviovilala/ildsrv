/* ! jdih-async.js - reusable async states for real requests only.
 *
 * Usage (server renders the skeleton, JS only drives the states):
 *
 *   <div class="jdih-skeleton-host" data-skeleton-source="/url"
 *        data-skeleton-method="GET" aria-busy="false"> ... </div>
 *
 * States: pending -> success | empty | error | timeout | cancelled.
 * - Stale responses are ignored (each request gets a sequence number).
 * - No request is retried automatically: retry is a user action, so a POST
 *   (AI question, CRUD) is never duplicated.
 * - Network failures, HTTP errors and timeouts (default 15 s) each have a
 *   visible state; the region is always released (aria-busy=false).
 */
(function () {
    'use strict';

    var DEFAULT_TIMEOUT = 15000;

    function setState(host, state, message) {
        host.setAttribute('data-skeleton-state', state);
        host.setAttribute('aria-busy', state === 'pending' ? 'true' : 'false');
        var status = host.querySelector('.jdih-skeleton__status');
        if (status) {
            status.textContent = message || '';
        }
    }

    function ensureErrorBox(host, onRetry) {
        var box = host.querySelector('.jdih-skeleton__error');
        if (box) {
            return box;
        }
        box = document.createElement('div');
        box.className = 'jdih-skeleton__error';
        box.setAttribute('role', 'alert');
        var text = document.createElement('span');
        text.className = 'jdih-skeleton__error-text';
        box.appendChild(text);
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-secondary';
        btn.textContent = 'Coba lagi';
        btn.addEventListener('click', function () {
            onRetry();
        });
        box.appendChild(btn);
        host.appendChild(box);
        return box;
    }

    /**
     * Load a region from its data-skeleton-source.
     * Returns a controller with cancel() so a page can abort in-flight work.
     */
    function load(host, options) {
        options = options || {};
        var url = host.getAttribute('data-skeleton-source');
        if (!url) {
            return null;
        }
        var timeout = parseInt(host.getAttribute('data-skeleton-timeout') || DEFAULT_TIMEOUT, 10);
        var method = (host.getAttribute('data-skeleton-method') || 'GET').toUpperCase();
        var seq = (host._jdihSeq || 0) + 1;
        host._jdihSeq = seq;

        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = null;
        var settled = false;

        function isCurrent() {
            return host._jdihSeq === seq && !settled;
        }

        function done(state, message) {
            if (!isCurrent()) {
                return;
            }
            settled = true;
            window.clearTimeout(timer);
            setState(host, state, message);
            if (state === 'success' && typeof options.onSuccess === 'function') {
                options.onSuccess(host);
            }
        }

        function start() {
            // Clear a previous payload but keep any server-rendered fallback markup.
            host.querySelectorAll('[data-skeleton-payload]').forEach(function (n) { n.remove(); });
            setState(host, 'pending', host.getAttribute('data-skeleton-label') || 'Memuat konten');
            timer = window.setTimeout(function () {
                if (!isCurrent()) { return; }
                if (controller) { controller.abort(); }
                done('timeout', 'Waktu pemuatan habis. Silakan coba lagi.');
            }, timeout);

            var init = { method: method, headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: controller ? controller.signal : undefined };
            if (method !== 'GET') {
                var token = document.querySelector('meta[name="csrf-token"]');
                if (token) { init.headers['X-CSRF-Token'] = token.getAttribute('content'); }
            }

            window.fetch(url, init)
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.text();
                })
                .then(function (html) {
                    if (!isCurrent()) { return; } // stale response: ignore
                    var trimmed = (html || '').trim();
                    if (trimmed === '') {
                        done('empty', 'Tidak ada data.');
                        return;
                    }
                    var payload = document.createElement('div');
                    payload.setAttribute('data-skeleton-payload', '1');
                    payload.innerHTML = html;
                    host.appendChild(payload);
                    done('success', '');
                })
                .catch(function (err) {
                    if (settled) { return; }
                    if (err && err.name === 'AbortError') {
                        done('cancelled', 'Pemuatan dibatalkan.');
                        return;
                    }
                    done('error', 'Gagal memuat. Periksa koneksi lalu coba lagi.');
                });
        }

        ensureErrorBox(host, start);
        start();

        return {
            cancel: function () {
                if (settled) { return; }
                if (controller) { controller.abort(); }
                done('cancelled', 'Pemuatan dibatalkan.');
            }
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.jdih-skeleton-host[data-skeleton-source]').forEach(function (host) {
            load(host, {});
        });
    });

    window.JdihAsync = { load: load, setState: setState };
})();
