/**
 * Loads the Affirm JS SDK on pages that do not have window.checkoutConfig
 * (e.g. the minicart). Same bootstrap snippet as action/send-to-affirm-checkout.js.
 */
define([], function () {
    'use strict';

    // An SDK that has not become ready this long after it was first seen is treated as failed
    var GRACE_MS = 10000;

    /**
     * Shared by every caller on the page, including the promo loaders that put the SDK there first
     *
     * @return {{ready: Boolean, failed: Boolean, since: Number}}
     */
    function getState() {
        window.__affirmExpressSdk = window.__affirmExpressSdk || {ready: false, failed: false, since: 0};

        return window.__affirmExpressSdk;
    }

    /**
     * Follow the SDK on the page, whoever loaded it. ui.ready runs its callback only once the real SDK is
     * running (while affirm is still the queue stub the callback just waits in the queue), and a failed
     * download of the script ends in an error event.
     *
     * @param {Object} state
     * @param {String} src SDK script URL
     */
    function watch(state, src) {
        if (window.affirm && window.affirm.ui && window.affirm.ui.ready) {
            window.affirm.ui.ready(function () {
                state.ready = true;
                state.failed = false;
            });
        }
        Array.prototype.forEach.call(document.querySelectorAll('script[src]'), function (el) {
            if (el.getAttribute('src') === src) {
                el.addEventListener('error', function () {
                    state.failed = true;
                });
            }
        });
    }

    return {
        /**
         * @param {Object} options public_api_key, script, locale, country_code
         */
        load: function (options) {
            var state = getState();
            var src = options.script;
            var now = Date.now();

            // The SDK may already be on the page (the as-low-as promos load it); running the snippet again would
            // overwrite it with queue stubs. It is only loaded again when it failed, or never became ready after
            // the grace period (a promo's download that fails leaves nothing but the stubs behind).
            if (window.affirm && window.affirm.checkout) {
                if (!state.since) {
                    state.since = now;
                    watch(state, src);
                }
                if (state.ready || (!state.failed && now - state.since < GRACE_MS)) {
                    return;
                }
            }
            state.ready = false;
            state.failed = false;
            state.since = now;
            window._affirm_config = {
                public_api_key: options.public_api_key,
                script: options.script,
                locale: options.locale,
                country_code: options.country_code
            };
            (function (m, g, n, d, a, e, h, c) {
                var b = m[n] || {},
                    k = document.createElement(e),
                    p = document.getElementsByTagName(e)[0],
                    l = function (a, b, c) {
                        return function () {
                            a[b]._.push([c, arguments]);
                        };
                    };
                b[d] = l(b, d, 'set');
                var f = b[d];
                b[a] = {};
                b[a]._ = [];
                f._ = [];
                b._ = [];
                b[a][h] = l(b, a, h);
                b[c] = function () {
                    b._.push([h, arguments]);
                };
                a = 0;
                for (c = 'set add save post open empty reset on off trigger ready setProduct'.split(' ');
                     a < c.length; a++) {
                    f[c[a]] = l(b, d, c[a]);
                }
                a = 0;
                for (c = ['get', 'token', 'url', 'items']; a < c.length; a++) {
                    f[c[a]] = function () {};
                }
                k.async = !0;
                k.src = g[e];
                // A blocked or failed load leaves only the queue stubs behind: the next call loads it again
                k.onerror = function () {
                    state.failed = true;
                };
                p.parentNode.insertBefore(k, p);
                delete g[e];
                f(g);
                m[n] = b;
            })(window, window._affirm_config, 'affirm', 'checkout', 'ui', 'script', 'ready', 'jsReady');
            watch(state, src);
        }
    };
});
