/* Adds Falcon's protection against forged requests to what the H5P editor sends. */
(function () {
    'use strict';

    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.falconPost =
            String(method).toUpperCase() === 'POST' &&
            new URL(url, window.location.origin).origin ===
                window.location.origin;

        return open.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function () {
        if (this.falconPost) {
            var token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

            if (token) {
                this.setRequestHeader(
                    'X-XSRF-TOKEN',
                    decodeURIComponent(token[1]),
                );
            }

            this.setRequestHeader('Accept', 'application/json');
        }

        return send.apply(this, arguments);
    };
})();
