/*
 * Connects the H5P editor to the Falcon form around it. Messages to Falcon:
 * ready, loaded, height, content and invalid. From Falcon: title and collect.
 */
(function () {
    'use strict';

    var integration = window.H5PIntegration.editor;
    var ns = window.H5PEditor;
    var loaded = false;
    var title = '';
    var lastHeight = 0;

    ns.$ = window.H5P.jQuery;
    ns.basePath = integration.libraryUrl;
    ns.fileIcon = integration.fileIcon;
    ns.ajaxPath = integration.ajaxPath;
    ns.filesPath = integration.filesPath;
    ns.apiVersion = integration.apiVersion;
    ns.contentLanguage = integration.language;
    ns.copyrightSemantics = integration.copyrightSemantics;
    ns.metadataSemantics = integration.metadataSemantics;
    ns.assets = integration.assets;
    ns.baseUrl = '';
    ns.contentId = integration.nodeVersionId || undefined;

    function send(type, data) {
        window.parent.postMessage(
            Object.assign({ source: 'falcon-h5p-editor', type: type }, data),
            window.location.origin,
        );
    }

    var editor = new ns.Editor(
        window.FalconH5P.library,
        JSON.stringify(window.FalconH5P.params),
        document.getElementById('falcon-editor'),
        function () {
            // Runs inside the editor's own iframe: the same settings as here.
            var inner = this.H5PEditor;

            [
                'basePath',
                'fileIcon',
                'ajaxPath',
                'filesPath',
                'apiVersion',
                'contentLanguage',
                'copyrightSemantics',
                'metadataSemantics',
                'assets',
                'baseUrl',
                'contentId',
                'getAjaxUrl',
            ].forEach(function (key) {
                if (inner[key] === undefined) {
                    inner[key] = ns[key];
                }
            });
        },
    );

    function writeTitle() {
        var form = editor.selector && editor.selector.form;
        var field =
            form &&
            form.metadataForm &&
            form.metadataForm.getExtraTitleField &&
            form.metadataForm.getExtraTitleField();

        if (field && field.$input) {
            field.$input.val(title || 'H5P').trigger('change');
        }
    }

    // The editor marks empty required fields, but would still save them. Parts
    // that are not in use are hidden and do not count; other tabs of a list do.
    function firstError() {
        var errors =
            editor.iframeWindow.document.querySelectorAll('.h5p-errors');

        for (var i = 0; i < errors.length; i++) {
            var text = errors[i].textContent.trim();

            if (
                text &&
                (errors[i].offsetParent || errors[i].closest('.h5p-vtab-form'))
            ) {
                return text;
            }
        }

        return null;
    }

    window.H5P.externalDispatcher.on('editorloaded', function () {
        loaded = true;
        writeTitle();
        send('loaded');
    });

    window.addEventListener('message', function (event) {
        if (
            event.source !== window.parent ||
            event.origin !== window.location.origin ||
            !event.data ||
            event.data.source !== 'falcon'
        ) {
            return;
        }

        if (event.data.type === 'title') {
            title = String(event.data.title || '');
        } else if (event.data.type === 'collect') {
            title = String(event.data.title || '');

            if (!loaded) {
                send('invalid', { reason: 'loading' });

                return;
            }

            writeTitle();
            editor.getContent(
                function (content) {
                    // Saving can fail, so the form has to stay usable.
                    editor.formSubmitted = false;

                    var problem = event.data.force ? null : firstError();

                    if (problem) {
                        send('invalid', {
                            reason: 'required',
                            message: problem,
                        });

                        return;
                    }

                    send('content', {
                        library: content.library,
                        params: content.params,
                    });
                },
                function (reason) {
                    editor.formSubmitted = false;
                    send('invalid', { reason: String(reason) });
                },
            );
        }
    });

    new ResizeObserver(function () {
        var height = Math.ceil(document.body.getBoundingClientRect().height);

        if (height > 0 && height !== lastHeight) {
            lastHeight = height;
            send('height', { height: height });
        }
    }).observe(document.body);

    send('ready');
})();
