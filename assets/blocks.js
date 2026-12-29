/* global wc, wp */
(function () {
    'use strict';
    const { createElement: h, useState, useEffect, useRef } = wp.element;
    const { __, sprintf } = wp.i18n;
    const data = wc.wcSettings.getSetting('xpl_po_data', {});
    const docs = window.xplPoDocument;
    const title = data.title || __('Purchase order', 'xponential-labs-purchase-order-terms');
    function PurchaseOrder({eventRegistration, emitResponse}) {
        const [number, setNumber] = useState('');
        const [terms, setTerms] = useState((data.terms || [])[0]);
        const [file, show] = useState(docs.get());
        const input = useRef(null);
        useEffect(() => docs.observe(show), []);
        useEffect(() => eventRegistration.onPaymentSetup(() => {
            const current = docs.get();
            if (!number.trim() || !terms || current.token === 'pending' || current.token === 'error') {
                return {
                    type: emitResponse.responseTypes.ERROR,
                    message: !number.trim() || !terms ? __('Enter your PO number and select terms.', 'xponential-labs-purchase-order-terms') : current.message
                };
            }
            return {
                type: emitResponse.responseTypes.SUCCESS,
                meta: { paymentMethodData: {
                    xpl_po_number: number.trim(), xpl_po_terms: String(terms),
                    xpl_po_file: current.token, xpl_po_nonce: data.nonce
                } }
            };
        }), [eventRegistration, emitResponse, number, terms]);
        const style = { display: 'block', width: '100%', margin: '0.35em 0 1em', padding: '0.7em', boxSizing: 'border-box' };
        return h('div', {className: 'xpl-po-checkout'},
            h('label', null, __('Purchase order number', 'xponential-labs-purchase-order-terms'),
                h('input', { style, value: number, maxLength: 64, 'aria-required': true, onChange: e => setNumber(e.target.value) })),
            h('label', null, __('Payment terms', 'xponential-labs-purchase-order-terms'),
                h('select', { style, value: terms, onChange: e => setTerms(e.target.value) },
                    (data.terms || []).map(t => h('option', { key: t, value: t },
                        /* translators: %s: Number of days until due. */
                        sprintf(__('Net %s days', 'xponential-labs-purchase-order-terms'), t))))),
            h('label', null, __('Optional PO document (PDF, up to 1 MB)', 'xponential-labs-purchase-order-terms'),
                h('input', { type: 'file', ref: input, style, accept: '.pdf,application/pdf', onChange: e => docs.select(e.target.files[0]) })),
            h('span', { role: 'status' }, file.message),
            file.token && h('button', { type: 'button', onClick: () => { input.current.value = ''; docs.clear(); } }, __('Remove file', 'xponential-labs-purchase-order-terms'))
        );
    }
    wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'xpl_po', label: title, ariaLabel: title, content: h(PurchaseOrder),
        edit: h('span', null, __('Visible to approved buyers at checkout.', 'xponential-labs-purchase-order-terms')),
        canMakePayment: () => Boolean(data.available), supports: { features: data.supports || ['products'] }
    });
})();
