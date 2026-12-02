/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'jquery',
], function ($) {
    'use strict';

    return function (config) {
        $(document).on('tabsbeforeload', function (event, ui) {
            if (ui.ajaxSettings && String(ui.ajaxSettings.url).indexOf(config.tabPath) !== -1) {
                ui.ajaxSettings.showLoader = true;
            }
        });
    };
});
