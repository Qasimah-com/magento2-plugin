define([
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/full-screen-loader'
], function (Component, fullScreenLoader) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Qasimha_Payment/payment/qasimha',
            redirectAfterPlaceOrder: false
        },

        /**
         * @returns {String}
         */
        getCode: function () {
            return 'qasimha';
        },

        /**
         * @returns {Object}
         */
        getConfig: function () {
            return window.checkoutConfig.payment.qasimha || {};
        },

        /**
         * @returns {String}
         */
        getTitle: function () {
            return this.getConfig().title || '';
        },

        /**
         * @returns {String}
         */
        getDescription: function () {
            return this.getConfig().description || '';
        },

        /**
         * @returns {String}
         */
        getLang: function () {
            return this.getConfig().lang || 'ar';
        },

        /**
         * @returns {Boolean}
         */
        showCardSnippet: function () {
            return Boolean(this.getConfig().showCardSnippet);
        },

        /**
         * The order exists; hand the shopper to the hosted checkout.
         */
        afterPlaceOrder: function () {
            fullScreenLoader.startLoader();
            window.location.replace(this.getConfig().startUrl);
        }
    });
});
