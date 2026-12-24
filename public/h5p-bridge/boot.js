/*
 * Runs before H5P: hands it the data of the page and, in the sandbox, gives it
 * a storage that lasts as long as the page (a page without an origin has none).
 */
(function () {
    'use strict';

    function memoryStorage() {
        var values = new Map();
        var api = {
            getItem: function (key) {
                return values.has(String(key)) ? values.get(String(key)) : null;
            },
            setItem: function (key, value) {
                values.set(String(key), String(value));
            },
            removeItem: function (key) {
                values.delete(String(key));
            },
            clear: function () {
                values.clear();
            },
            key: function (index) {
                return Array.from(values.keys())[index] || null;
            },
        };

        Object.defineProperty(api, 'length', {
            get: function () {
                return values.size;
            },
        });

        return api;
    }

    ['localStorage', 'sessionStorage'].forEach(function (name) {
        try {
            window[name].getItem('x');
        } catch (e) {
            Object.defineProperty(window, name, {
                value: memoryStorage(),
                configurable: true,
            });
        }
    });

    try {
        void document.cookie;
    } catch (e) {
        Object.defineProperty(document, 'cookie', {
            value: '',
            writable: true,
            configurable: true,
        });
    }

    window.FalconH5P = JSON.parse(
        document.getElementById('falcon-h5p').textContent,
    );
    window.H5PIntegration = window.FalconH5P.integration;
    // Started by player.js, once the saved progress is known.
    window.H5P = { preventInit: true };
})();
