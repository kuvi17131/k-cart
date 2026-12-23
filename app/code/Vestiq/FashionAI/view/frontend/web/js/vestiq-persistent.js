define(['jquery'], function ($) {
    'use strict';

    return function (config) {
        if (!config || !config.enabled) {
            return;
        }

        const $drawer = $('#vestiq-global-drawer');

        $('#vestiq-floating-launcher').on('click', function () {
            // If we are on an eligible product page, open the product Try-On modal directly
            const $productOpenBtn = $('#vestiq-open-btn');
            if (config.isProductPage && config.productEligible && $productOpenBtn.length) {
                $productOpenBtn.trigger('click');
                return;
            }
            $drawer.addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#vestiq-global-close, #vestiq-global-drawer .vestiq-modal-backdrop').on('click', function () {
            $drawer.removeClass('is-open').attr('aria-hidden', 'true');
        });

        $('#vestiq-global-find-btn').on('click', function () {
            const $list = $('#vestiq-global-recs').text('Loading recommendations...');
            $.ajax({
                url: config.apiBase + '/recommendations',
                type: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    modelCategory: $('#vestiq-global-model').val(),
                    colorPreference: $('#vestiq-global-color').val() || null
                })
            }).done(function (res) {
                $list.empty();
                const items = (res && res.recommendations) || [];
                if (!items.length) {
                    $list.text('No compatible products found in catalogue.');
                    return;
                }
                items.forEach(function (item) {
                    const badge = item.tryon_eligible ? 'Try-On Ready' : 'Catalogue Item';
                    const $card = $('<div class="vestiq-rec-card">')
                        .append($('<strong>').text(item.name))
                        .append($('<div>').text('SKU: ' + item.sku + ' · ' + badge))
                        .append($('<a>', { href: item.url, text: 'Open Product' }));
                    $list.append($card);
                });
            }).fail(function () {
                $list.text('Unable to load recommendations.');
            });
        });
    };
});
