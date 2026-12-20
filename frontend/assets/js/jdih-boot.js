/* ! jdih-boot.js - one coordinator for the brand splash and the boot preloader.
 *
 * Contract:
 * - One overlay only: the splash element IS the preloader. There is never a
 *   second overlay or a flash between them.
 * - Shown on the first HTML page of a tab session only. The session key is set
 *   when the splash starts, so refresh, back/forward, PJAX, filters,
 *   pagination, login redirects and page changes never show it again.
 * - Denied/unavailable sessionStorage => skip the splash entirely.
 * - Reduced motion => no animation, quick exit.
 * - The page is usable while the splash is visible (no scroll lock, no focus
 *   trap); the overlay is aria-hidden and ignores pointer events.
 * - If initialization finishes during the splash, the page is shown right
 *   away. If it is slow, the same indicator keeps running (no second overlay).
 * - A visual timeout (8 s) shows a safe message with a retry for the part that
 *   failed; the overlay is always removed on success, failure, timeout,
 *   cancellation and pageshow from the back-forward cache.
 * - Non-HTML responses (API, PDF, download, print, feed, iframe) never load
 *   this file, and the element is only rendered in the HTML layout.
 */
(function () {
    'use strict';

    var SPLASH_KEY = 'jdih-upnvjt-splash-v2';
    var TOTAL_MS = 1200;
    var FADE_MS = 360;
    var VISUAL_TIMEOUT_MS = 8000;

    var splash = document.getElementById('jdih-splash');
    if (!splash) {
        return;
    }

    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var storageOk = true;
    var alreadyShown = false;

    try {
        alreadyShown = window.sessionStorage.getItem(SPLASH_KEY) === '1';
    } catch (e) {
        // Storage denied: skip the splash instead of replaying it on every page.
        storageOk = false;
        alreadyShown = true;
    }

    var startedAt = Date.now();
    var finished = false;
    var retryTarget = null;

    function release() {
        if (finished) {
            return;
        }
        finished = true;
        splash.classList.add('is-hidden');
        splash.setAttribute('aria-hidden', 'true');
        document.documentElement.classList.remove('jdih-booting');
        document.body.classList.remove('jdih-booting');
        window.setTimeout(function () {
            if (splash && splash.parentNode) {
                splash.parentNode.removeChild(splash);
            }
        }, reduced ? 0 : FADE_MS + 80);
    }

    function elapsed() {
        return Date.now() - startedAt;
    }

    function markShown() {
        if (!storageOk) {
            return;
        }
        try {
            window.sessionStorage.setItem(SPLASH_KEY, '1');
        } catch (e) {
            // Storage became unavailable: nothing else to do.
        }
    }

    if (alreadyShown) {
        release();
        return;
    }

    markShown();
    document.documentElement.classList.add('jdih-booting');

    // Timeout: never leave the overlay, pointer-events or aria-busy behind.
    var timeoutTimer = window.setTimeout(function () {
        if (finished) {
            return;
        }
        var msg = splash.querySelector('[data-splash-message]');
        var retry = splash.querySelector('[data-splash-retry]');
        if (msg) {
            msg.textContent = 'Halaman masih dimuat. Konten utama tetap dapat digunakan.';
        }
        if (retry) {
            retry.hidden = false;
        }
        release();
    }, VISUAL_TIMEOUT_MS);

    function exit() {
        window.clearTimeout(timeoutTimer);
        var remain = reduced ? 0 : Math.max(0, TOTAL_MS - elapsed());
        window.setTimeout(release, remain);
    }

    // The splash exits as soon as the document is ready; it never waits for
    // images, fonts, statistics or the AI service.
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        exit();
    } else {
        document.addEventListener('DOMContentLoaded', exit, { once: true });
        // Safety net if DOMContentLoaded never fires (broken asset).
        window.addEventListener('load', exit, { once: true });
    }

    // Back/forward cache restores must not show a stale overlay.
    window.addEventListener('pageshow', function (ev) {
        if (ev.persisted) {
            release();
        }
    });

    var retry = splash.querySelector('[data-splash-retry]');
    if (retry) {
        retry.addEventListener('click', function () {
            if (typeof retryTarget === 'function') {
                retryTarget();
            } else {
                window.location.reload();
            }
        });
    }

    // Pages with a slow initialization can register a retry target.
    window.JdihBoot = {
        registerRetry: function (fn) {
            retryTarget = fn;
        },
        finish: release,
        isVisible: function () {
            return !finished;
        }
    };
})();
