/* global wp, jQuery, xplPoUpload */
(function ($) {
    'use strict';
    const { __ } = wp.i18n;
    let generation = 0;
    let record = { token: '', message: '' };
    const listeners = new Set();
    function notify(next) {
        record = next;
        for (const render of listeners) render(record);
    }
    function clear() {
        generation++;
        notify({ token: '', message: '' });
    }
    async function select(file) {
        if (!file) return clear();
        const id = ++generation;
        notify({ token: 'pending', message: __('Uploading PDF…', 'xponential-labs-purchase-order-terms') });
        try {
            if (file.size > xplPoUpload.max || !/\.pdf$/i.test(file.name)) {
                throw new Error(__('Choose a PDF up to 1 MB.', 'xponential-labs-purchase-order-terms'));
            }
            const response = await fetch(xplPoUpload.url, {
                method: 'POST', credentials: 'same-origin', body: file,
                headers: { 'X-WP-Nonce': xplPoUpload.nonce, 'Content-Type': 'application/pdf' }
            });
            const data = await response.json();
            if (!response.ok || !data.token) throw new Error(data.message);
            if (id === generation) notify({ token: data.token, message: __('Attached PDF', 'xponential-labs-purchase-order-terms') + ' · ' + file.name });
        } catch (error) {
            if (id === generation) notify({ token: 'error', message: error.message || __('Upload failed. Remove the document or retry.', 'xponential-labs-purchase-order-terms') });
        }
    }
    window.xplPoDocument = {
        clear, select, get: () => record,
        observe(fn) { listeners.add(fn); fn(record); return () => listeners.delete(fn); }
    };
    let number = '', terms = '';
    const render = ({token, message}) => {
        $('#xpl_po_file').val(token);
        $('#xpl_po_upload_status').text(message);
        $('#xpl_po_clear').prop('hidden', !token);
    };
    window.xplPoDocument.observe(render);
    $(document)
        .on('input', '#xpl_po_number', function () { number = this.value; })
        .on('change', '#xpl_po_terms', function () { terms = this.value; })
        .on('change', '#xpl_po_pdf', function () { select(this.files[0]); })
        .on('click', '#xpl_po_clear', () => { $('#xpl_po_pdf').val(''); clear(); });
    $(document.body).on('updated_checkout', () => {
        $('#xpl_po_number').val(number);
        if (terms) $('#xpl_po_terms').val(terms);
        render(record);
    });
})(jQuery);
