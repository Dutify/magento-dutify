/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */

define([
    'Magento_Checkout/js/view/summary/abstract-total',
    'Magento_Checkout/js/model/totals'
], function (Component, totals) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Dutify_LandedCost/totals/line',
            segmentCode: 'dutify',
            isCartPage: false
        },

        /**
         * Total segment returned by the server, or null when duties do not apply.
         *
         * @return {Object|null}
         */
        getSegment: function () {
            return totals.totals() ? totals.getSegment(this.segmentCode) : null;
        },

        /**
         * The checkout sidebar only shows totals once the shipping step is complete.
         *
         * @return {Boolean}
         */
        isDisplayed: function () {
            return !!this.getSegment() && (this.isCartPage || this.isFullMode());
        },

        /**
         * @return {String}
         */
        getTitle: function () {
            var segment = this.getSegment();

            return segment ? segment.title : '';
        },

        /**
         * @return {String}
         */
        getValue: function () {
            var segment = this.getSegment();

            return this.getFormattedPrice(segment ? segment.value : 0);
        }
    });
});
