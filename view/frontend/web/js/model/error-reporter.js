/**
 * Reports failures in this module's storefront code to Affirm's Sentry project.
 *
 * Captured automatically: uncaught errors, rejected promises and console warnings and errors that come from this
 * module's scripts. Failures the module handles itself are reported by calling captureException.
 *
 * The page belongs to the merchant, so the SDK is an isolated client (no Sentry.init, no window.Sentry, no SDK
 * integrations), it is only loaded once there is something to send, and what it sends is rebuilt from a list of
 * allowed fields. Nothing here may throw.
 */
define(['require'], function (require) {
    'use strict';

    // Per page, so a failure in a loop cannot flood the project
    var MAX_EVENTS = 5;
    var MAX_LOGS = 20;
    var MODULE_PATH = '/Astound_Affirm/';
    var OWN_FILE = /\/Astound_Affirm\/js\/(model\/error-reporter|lib\/sentry-sdk)/;
    // Code that is called on someone's behalf: the script that called it is the one at fault
    var LIBRARY_FILE = /\/(jquery|knockoutjs|requirejs|underscore)\/|\/(jquery|knockout|require|underscore)(\.min)?\.js$/;
    var settings = null;
    var client = null;
    var seen = [];
    var events = 0;
    var logs = 0;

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
     * @returns {Array} the script addresses, innermost first
     */
    function stackFiles(stack) {
        return String(stack || '').split('\n').map(function (line) {
            var match = line.match(/(https?:\/\/.*?):\d+:\d+\)?\s*$/);

            return match && match[1].split(/[?#]/)[0];
        }).filter(Boolean);
    }

    /**
     * Whether the innermost script, leaving out libraries and the reporter itself, belongs to this module
     *
     * @param {String[]} files innermost first
     * @returns {Boolean}
     */
    function fromModule(files) {
        var caller = files.filter(function (file) {
            return !OWN_FILE.test(file) && !LIBRARY_FILE.test(file);
        })[0];

        return !!caller && caller.indexOf(MODULE_PATH) !== -1;
    }

    /**
     * @param {Object} event as built by the SDK, which may include what the merchant's own Sentry setup added
     * @param {Object} hint
     * @returns {Object}
     */
    function cleanEvent(event, hint) {
        if (hint) {
            hint.attachments = [];
        }

        return {
            event_id: event.event_id,
            timestamp: event.timestamp,
            platform: event.platform,
            level: event.level,
            environment: event.environment,
            release: event.release,
            sdk: event.sdk,
            tags: {transaction_step: event.tags.transaction_step, source: 'frontend'},
            exception: {
                values: (event.exception && event.exception.values || []).map(function (exception) {
                    var frames = exception.stacktrace && exception.stacktrace.frames;

                    return {
                        type: exception.type,
                        value: scrub(exception.value),
                        mechanism: exception.mechanism,
                        stacktrace: frames && {
                            // Script files only: an inline script's address is the page's own
                            frames: frames.filter(function (frame) {
                                return /^https?:[^?#]*\.js([?#]|$)/.test(frame.filename);
                            }).map(function (frame) {
                                return {
                                    'function': frame['function'],
                                    filename: frame.filename.split(/[?#]/)[0],
                                    lineno: frame.lineno,
                                    colno: frame.colno
                                };
                            })
                        }
                    };
                })
            }
        };
    }

    /**
     * @param {Object} log
     * @returns {Object}
     */
    function cleanLog(log) {
        var attributes = {'source': 'frontend'};

        Object.keys(log.attributes || {}).forEach(function (name) {
            if (/^sentry\.(environment|release|sdk\.)/.test(name)) {
                attributes[name] = log.attributes[name];
            }
        });
        log.message = scrub(log.message);
        log.attributes = attributes;

        return log;
    }

    /**
     * Load the SDK the first time it is needed
     *
     * @param {Function} callback called with the SDK and the client's scope
     */
    function withClient(callback) {
        require(['Astound_Affirm/js/lib/sentry-sdk.min'], function (sdk) {
            try {
                var scope, sdkClient;

                if (!client) {
                    scope = new sdk.Scope();
                    sdkClient = new sdk.BrowserClient({
                        dsn: settings.dsn,
                        environment: settings.environment,
                        release: settings.release,
                        integrations: [],
                        // Sentry is not to record the shopper's IP address
                        dataCollection: {userInfo: false},
                        transport: sdk.makeFetchTransport,
                        // The checkout page's address is not sent
                        transportOptions: {fetchOptions: {credentials: 'omit', referrerPolicy: 'origin'}},
                        stackParser: sdk.defaultStackParser,
                        enableLogs: true,
                        beforeSend: cleanEvent,
                        beforeSendLog: cleanLog
                    });
                    scope.setClient(sdkClient);
                    sdkClient.init();
                    client = {scope: scope, sdkClient: sdkClient};
                }
                callback(sdk, client);
            } catch (e) {
                // Reporting must not affect checkout
            }
        });
    }

    /**
     * @param {String} step Where in the checkout it happened
     * @param {Error|String} error
     */
    function send(step, error) {
        var signature;

        try {
            signature = step + (error && error.name) + (error && error.message || error);
            if (!settings || events >= MAX_EVENTS || seen.indexOf(signature) !== -1) {
                return;
            }
            seen.push(signature);
            events++;
            withClient(function (sdk, isolated) {
                var scope = isolated.scope.clone();

                scope.setTag('transaction_step', step);
                scope.captureException(error instanceof Error ? error : new Error(String(error)));
            });
        } catch (e) {
            // Reporting must not affect checkout
        }
    }

    /**
     * @param {String} level warn or error
     * @param {Array} values what was passed to the console
     */
    function log(level, values) {
        // Only text and error messages: an object, such as a server response, may hold the shopper's details
        var message = values.map(function (value) {
                return typeof value === 'string' ? value : value instanceof Error ? value.message : '';
            }).join(' ').trim(),
            signature = level + message;

        if (!message || logs >= MAX_LOGS || seen.indexOf(signature) !== -1) {
            return;
        }
        seen.push(signature);
        logs++;
        withClient(function (sdk, isolated) {
            sdk.logger[level](message, {}, {scope: isolated.scope});
            // The shopper may be about to leave the page, so do not wait for a batch to fill
            isolated.sdkClient.flush();
        });
    }

    /**
     * Watch the page for this module's errors. Everyone else's are left alone.
     */
    function watch() {
        window.addEventListener('error', function (event) {
            var files;

            try {
                files = stackFiles(event.error && event.error.stack);
                if (!files.length && event.filename) {
                    files = [event.filename];
                }
                if (fromModule(files)) {
                    send('uncaught', event.error || event.message);
                }
            } catch (e) {
                // Reporting must not affect checkout
            }
        });
        window.addEventListener('unhandledrejection', function (event) {
            try {
                if (fromModule(stackFiles(event.reason && event.reason.stack))) {
                    send('unhandled_rejection', event.reason);
                }
            } catch (e) {
                // Reporting must not affect checkout
            }
        });
        ['warn', 'error'].forEach(function (level) {
            var original = window.console && window.console[level];

            if (!original) {
                return;
            }
            window.console[level] = function () {
                var values = Array.prototype.slice.call(arguments);

                try {
                    if (fromModule(stackFiles(new Error().stack))) {
                        log(level, values);
                    }
                } catch (e) {
                    // Reporting must not affect checkout
                }

                return original.apply(this, values);
            };
        });
    }

    /**
     * Called by x-magento-init with the store's settings
     *
     * @param {Object} config dsn, environment, release
     */
    function reporter(config) {
        if (!settings && config && config.dsn) {
            watch();
        }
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
