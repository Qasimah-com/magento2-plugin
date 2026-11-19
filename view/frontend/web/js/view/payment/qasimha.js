define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'qasimha',
        component: 'Qasimha_Payment/js/view/payment/method-renderer/qasimha-method'
    });

    return Component.extend({});
});
