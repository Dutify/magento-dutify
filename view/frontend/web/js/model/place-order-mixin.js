/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */

define([
    'mage/utils/wrapper',
    'Magento_Checkout/js/action/get-totals'
], function (wrapper, getTotalsAction) {
    'use strict';

    /**
     * Show the current totals after an order was refused.
     *
     * Duties can become available, or stop being available, between the last totals and the order.
     */
    return function (placeOrder) {
        return wrapper.wrap(placeOrder, function (originalPlaceOrder, serviceUrl, payload, messageContainer) {
            return originalPlaceOrder(serviceUrl, payload, messageContainer).fail(function () {
                getTotalsAction([]);
            });
        });
    };
});
