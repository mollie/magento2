/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'jquery',
    'mage/translate',
], function ($, $t) {
    'use strict';

    return function (config, wrapper) {
        var button = $('[data-role=mollie-check-status]', wrapper);
        var result = $('[data-role=mollie-check-status-result]', wrapper);

        function message(type, text) {
            return $('<div/>').addClass('message message-' + type).text(text);
        }

        function detailRow(detail) {
            return $('<tr/>').append(
                $('<th/>').attr('scope', 'row').text(detail.label),
                $('<td/>').text(detail.value)
            );
        }

        function showResult(response) {
            result.empty().append(
                message(response.severity, response.message),
                $('<table/>')
                    .addClass('admin__table-secondary mollie-order-diagnostics__summary')
                    .append($('<tbody/>').append(response.details.map(detailRow))),
                $('<p/>').addClass('note').text(response.checked_at)
            );
        }

        function showError(response) {
            var text = response.responseJSON && response.responseJSON.message
                ? response.responseJSON.message
                : $t('The status could not be fetched from Mollie. Try again in a moment.');

            result.empty().append(message('error', text));
        }

        function block(label, lines) {
            return $('<div/>').append(
                $('<strong/>').text(label),
                $('<pre/>').addClass('mollie-order-diagnostics__pre').text(lines.join('\n'))
            );
        }

        function showErrorDetails(content, response) {
            if (!response.is_stored) {
                content.empty().append($('<p/>').addClass('note').text(response.message));

                return;
            }

            content.empty().append(
                block(config.labels.exception, [response.exception]),
                block(config.labels.message, [response.message]),
                block(config.labels.frames, response.frames || []),
                response.log && response.log.length
                    ? block(config.labels.log, response.log)
                    : $('<p/>').addClass('note').text(config.labels.noLog),
                block(config.labels.search, ['run:' + response.run_id]),
                response.is_truncated ? $('<p/>').addClass('note').text(config.labels.truncated) : null
            );
        }

        function isMultiLine(text) {
            return text.trim().indexOf('\n') !== -1;
        }

        function addSupportFooter(event) {
            var clipboard = event.originalEvent && event.originalEvent.clipboardData;
            var selection = window.getSelection ? window.getSelection().toString() : '';

            if (!clipboard || !isMultiLine(selection)) {
                return;
            }

            clipboard.setData('text/plain', selection.trim() + '\n\n' + config.labels.copyFooter);
            event.preventDefault();
        }

        $(wrapper).on(
            'copy',
            '[data-role=mollie-technical-details], [data-role=mollie-error-details]',
            addSupportFooter
        );

        $(wrapper).find('[data-role=mollie-error-details]').one('toggle', function () {
            var content = $('[data-role=mollie-error-details-content]', this);

            content.empty().append(message('notice', $t('Fetching...')));

            $.ajax({
                url: $(this).data('url'),
                method: 'POST',
                dataType: 'json',
                data: {form_key: window.FORM_KEY},
                showLoader: false
            }).done(function (response) {
                showErrorDetails(content, response);
            }).fail(function () {
                content.empty().append(message('error', config.labels.failed));
            });
        });

        button.prop('disabled', false);

        button.on('click', function () {
            button.prop('disabled', true);
            result.empty().append(message('notice', $t('Fetching...')));

            $.ajax({
                url: config.endpoint,
                method: 'POST',
                dataType: 'json',
                data: {order_id: config.orderId, form_key: window.FORM_KEY},
                showLoader: false
            }).done(showResult).fail(showError).always(function () {
                button.prop('disabled', false);
            });
        });
    };
});
