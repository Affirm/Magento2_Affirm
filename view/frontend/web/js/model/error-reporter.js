/**
 * Reports failures in this module's storefront code to Affirm's Sentry project.
 *
 * Deliberately not the Sentry browser SDK: its bundle claims window.Sentry, which may belong to the merchant.
 * This sends only what a caller hands it, installs no global handlers, and never throws.
 */
define([], function () {
    'use strict';

    // Per page, so a failure in a loop cannot flood the project
    var MAX_EVENTS = 5;
    var settings = null;
    var seen = [];

    /**
     * Remove what could identify a shopper: email addresses, long digit runs and URL query strings
     *
     * @param {String} text
     * @returns {String}
     */
    function scrub(text) {
        return String(text)
            .replace(/[^\s@"'<>\/]+@[^\s@"'<>]+\.[A-Za-z]{2,}/g, '[email]')
            .replace(/(https?:\/\/[^\s?#)]+)[?#][^\s):]*/g, '$1')
            .replace(/\d{7,}/g, '[number]')
            .slice(0, 500);
    }

    /**
     * @param {String} stack Error.stack, in either the V8 or the Gecko/WebKit format
     * @returns {Array} Sentry frames, oldest first
     */
    function parseStack(stack) {
        return String(stack || '').split('\n').map(function (line) {
            var match = line.match(/^\s*(?:at\s+)?(?:(.*?)(?:\s+\(|@))?(https?:\/\/.*?):(\d+):(\d+)\)?\s*$/);

            return match && {
                'function': match[1] || '?',
                filename: match[2].split(/[?#]/)[0],
                lineno: Number(match[3]),
                colno: Number(match[4])
            };
        }).filter(Boolean).reverse().slice(-20);
    }

    /**
     * @param {String} step Where in the checkout it happened
     * @param {Error|String} error
     */
    function send(step, error) {
        var dsn, key, type, value, frames, signature, eventId, event;

        try {
            dsn = settings && /^https:\/\/(\w+)@([^\/]+)\/(\d+)$/.exec(settings.dsn);
            if (!dsn) {
                return;
            }
            key = dsn[1];
            type = error && error.name || 'Error';
            value = scrub(error && error.message || error);
            signature = step + type + value;
            if (seen.length >= MAX_EVENTS || seen.indexOf(signature) !== -1) {
                return;
            }
            seen.push(signature);
            frames = parseStack(error && error.stack);
            eventId = Array.apply(null, new Array(32)).map(function () {
                return Math.floor(Math.random() * 16).toString(16);
            }).join('');
            event = {
                event_id: eventId,
                timestamp: Date.now() / 1000,
                platform: 'javascript',
                level: 'error',
                environment: settings.environment,
                release: settings.release,
                tags: {transaction_step: step, source: 'frontend'},
                exception: {values: [{type: type, value: value}]}
            };
            if (frames.length) {
                event.exception.values[0].stacktrace = {frames: frames};
            }
            window.fetch(
                'https://' + dsn[2] + '/api/' + dsn[3] + '/envelope/?sentry_version=7&sentry_key=' + key,
                {
                    method: 'POST',
                    // A plain text body keeps this a simple request, with no preflight
                    body: JSON.stringify({event_id: eventId}) + '\n' + JSON.stringify({type: 'event'}) + '\n' +
                        JSON.stringify(event),
                    credentials: 'omit',
                    // The checkout page's address is not sent
                    referrerPolicy: 'origin',
                    keepalive: true
                }
            ).catch(function () {});
        } catch (e) {
            // Reporting must not affect checkout
        }
    }

    /**
     * Called by x-magento-init with the store's settings
     *
     * @param {Object} config dsn, environment, release
     */
    function reporter(config) {
        settings = config;
    }

    reporter.captureException = send;

    /**
     * Report a failed request, only when the server is at fault. A 4xx is an expected answer, such as validation.
     *
     * @param {String} step
     * @param {Object} response jqXHR
     */
    reporter.captureRequestFailure = function (step, response) {
        var status = response && response.status;

        if (status >= 500) {
            send(step, new Error('Request failed with HTTP ' + status));
        }
    };

    return reporter;
});
