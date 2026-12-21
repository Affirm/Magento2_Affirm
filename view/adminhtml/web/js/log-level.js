/**
 * The controls above the Affirm error log grid: saves the Error Log level chosen there, and asks before every
 * log entry is deleted.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/confirm'
], function ($, $t, confirm) {
    'use strict';

    return function (config, element) {
        var $select = $(element);
        var $message = $('#affirm-log-level-message');

        $(config.deleteAllForm).on('submit', function (event) {
            var form = this;

            event.preventDefault();
            confirm({
                title: $t('Delete all logs'),
                content: $t('Delete every Affirm log entry, not only the ones shown? This cannot be undone.'),
                actions: {
                    confirm: function () {
                        form.submit();
                    }
                }
            });
        });

        $select.on('change', function () {
            $message.css('color', '').text($t('Saving...'));
            $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                showLoader: true,
                data: {level: $select.val(), form_key: window.FORM_KEY}
            }).done(function (response) {
                $message.css('color', response.success ? 'green' : 'red').text(response.message);
            }).fail(function () {
                $message.css('color', 'red').text($t('The level could not be saved. Please try again.'));
            });
        });
    };
});
