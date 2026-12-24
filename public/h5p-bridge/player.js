/*
 * Connects the content to the Falcon page around it. Messages to Falcon:
 * ready, started, height, xapi, state and failed. From Falcon: start and
 * get-state.
 */
(function () {
    'use strict';

    var id = window.FalconH5P.id;
    var framed = window.parent !== window;
    var started = false;
    var lastHeight = 0;
    var lastState = null;

    function send(type, data) {
        if (framed) {
            window.parent.postMessage(
                Object.assign({ source: 'falcon-h5p', type: type }, data),
                '*',
            );
        }
    }

    function instance() {
        return window.H5P && window.H5P.instances && window.H5P.instances[0];
    }

    function sendHeight() {
        if (document.fullscreenElement) {
            return;
        }

        var height = Math.ceil(document.body.getBoundingClientRect().height);

        if (height > 0 && Math.abs(height - lastHeight) > 1) {
            lastHeight = height;
            send('height', { height: height });
        }
    }

    function sendState(force) {
        var content = instance();

        if (!content || typeof content.getCurrentState !== 'function') {
            if (force) {
                send('state', { state: null, manual: true });
            }

            return;
        }

        try {
            var state = content.getCurrentState();
            var json =
                state === undefined || state === null
                    ? null
                    : JSON.stringify(state);

            if (force || (json !== null && json !== lastState)) {
                lastState = json;
                send('state', { state: json, manual: Boolean(force) });
            }
        } catch (e) {
            // A content type that cannot describe its state right now.
        }
    }

    function start(options) {
        if (started) {
            return;
        }

        started = true;

        if (options.css) {
            var style = document.createElement('style');
            style.textContent = options.css;
            document.head.appendChild(style);
        }

        if (!window.H5P || typeof window.H5P.init !== 'function') {
            send('failed', { message: 'libraries' });
            sendHeight();

            return;
        }

        var contents = window.H5PIntegration.contents['cid-' + id];

        // H5P has a fixed address here, but Falcon keeps the files elsewhere.
        window.H5P.getContentPath = function (contentId) {
            var content = window.H5PIntegration.contents['cid-' + contentId];

            return content ? content.contentUrl : '';
        };

        if (options.state) {
            contents.contentUserData = [{ state: options.state }];
            lastState = options.state;
        }

        window.H5P.externalDispatcher.on('xAPI', function (event) {
            try {
                send('xapi', {
                    statement: JSON.parse(JSON.stringify(event.data.statement)),
                });
            } catch (e) {
                // Not a statement that can be reported.
            }

            setTimeout(sendState, 300);
        });

        try {
            window.H5P.init(document.body);
        } catch (e) {
            console.error(e);
        }

        if (!instance()) {
            send('failed', { message: 'content' });
        } else {
            send('started', {
                resumable: typeof instance().getCurrentState === 'function',
            });
        }

        // H5P only listens to its own iframe code for size changes.
        var width = 0;
        window.addEventListener('resize', function () {
            if (window.innerWidth !== width && instance()) {
                width = window.innerWidth;
                window.H5P.trigger(instance(), 'resize');
            }
        });

        new ResizeObserver(sendHeight).observe(document.body);
        sendHeight();
        setInterval(sendState, 20000);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                sendState();
            }
        });
    }

    window.addEventListener('message', function (event) {
        if (
            event.source !== window.parent ||
            !event.data ||
            event.data.source !== 'falcon'
        ) {
            return;
        }

        if (event.data.type === 'start') {
            start(event.data);
        } else if (event.data.type === 'get-state') {
            sendState(true);
        }
    });

    function ready() {
        if (framed) {
            send('ready');
        } else {
            start({});
        }
    }

    // H5P sets up its events when the document is ready, right before this.
    if (window.H5P && window.H5P.jQuery) {
        window.H5P.jQuery(document).ready(ready);
    } else {
        ready();
    }
})();
