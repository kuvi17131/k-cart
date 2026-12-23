define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        if (!config || !config.eligible) {
            return;
        }

        const state = {
            views: { FRONT: null, BACK: null, SIDE_1: null, SIDE_2: null },
            sessionToken: null,
            pollTimer: null
        };

        const $modal = $('#vestiq-modal');
        const $errorBox = $('#vestiq-error-box');

        $('#vestiq-product-name').text(config.productName + ' (' + config.sku + ')');
        $('#vestiq-product-meta').text((config.classification || '') + (config.garmentCategory ? ' · ' + config.garmentCategory : ''));

        const $sizeSelect = $('#vestiq-size-select');
        (config.availableSizes || ['XS', 'S', 'M', 'L', 'XL', 'XXL']).forEach(function (sz) {
            $sizeSelect.append($('<option>', { value: sz, text: sz }));
        });

        function showError(msg) {
            $errorBox.text(msg).prop('hidden', false);
        }

        function clearError() {
            $errorBox.text('').prop('hidden', true);
        }

        function apiCall(path, method, data) {
            return $.ajax({
                url: config.apiBase + path,
                type: method,
                contentType: 'application/json',
                data: data ? JSON.stringify(data) : undefined
            });
        }

        $('#vestiq-open-btn').on('click', function () {
            clearError();
            $modal.addClass('is-open').attr('aria-hidden', 'false');
        });

        $('#vestiq-close-btn, .vestiq-modal-backdrop').on('click', function () {
            $modal.removeClass('is-open').attr('aria-hidden', 'true');
            if (state.pollTimer) {
                clearInterval(state.pollTimer);
            }
        });

        $('.vestiq-file-input').on('change', function (e) {
            clearError();
            const file = e.target.files[0];
            const viewKey = $(this).data('view');
            if (!file) {
                return;
            }
            if (file.size > config.maxImageSizeMb * 1024 * 1024) {
                showError('Image exceeds maximum allowed size of ' + config.maxImageSizeMb + ' MB.');
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                const dataUrl = ev.target.result;
                state.views[viewKey] = dataUrl;
                state.sessionToken = null;
                $('#vestiq-preview-' + viewKey).html($('<img>', { src: dataUrl, alt: viewKey }));
            };
            reader.readAsDataURL(file);
        });

        function uploadCustomerImages() {
            clearError();
            if (config.requireConsent && !$('#vestiq-consent-checkbox').is(':checked')) {
                showError('Please accept the privacy consent before uploading photographs.');
                return $.Deferred().reject().promise();
            }
            const missing = Object.keys(state.views).filter(function (k) { return !state.views[k]; });
            if (missing.length > 0) {
                showError('Please upload all 4 customer views: ' + missing.join(', '));
                return $.Deferred().reject().promise();
            }

            $('#vestiq-photo-status').text('Validating photographs...');
            return apiCall('/customer-images', 'POST', {
                consentAccepted: $('#vestiq-consent-checkbox').is(':checked'),
                modelCategory: $('#vestiq-model-category').val(),
                frontImageBase64: state.views.FRONT,
                backImageBase64: state.views.BACK,
                side1ImageBase64: state.views.SIDE_1,
                side2ImageBase64: state.views.SIDE_2
            }).done(function (res) {
                if (res && res.success) {
                    state.sessionToken = res.session_token;
                    $('#vestiq-photo-status').text('All 4 views validated.');
                } else {
                    $('#vestiq-photo-status').text('');
                    showError((res && res.message) || 'Photograph validation failed.');
                }
            }).fail(function () {
                $('#vestiq-photo-status').text('');
                showError('Unable to validate photographs with server.');
            });
        }

        $('#vestiq-validate-photos-btn').on('click', uploadCustomerImages);

        $('#vestiq-recommend-size-btn').on('click', function () {
            clearError();
            apiCall('/size/recommend', 'POST', {
                productId: config.productId,
                chestCm: parseFloat($('#vestiq-chest').val()) || null,
                waistCm: parseFloat($('#vestiq-waist').val()) || null,
                heightCm: parseFloat($('#vestiq-height').val()) || null,
                weightKg: parseFloat($('#vestiq-weight').val()) || null
            }).done(function (res) {
                if (res && res.success) {
                    $sizeSelect.val(res.recommended_size);
                    const est = res.is_estimate ? ' (Estimate)' : '';
                    $('#vestiq-size-result')
                        .text('Recommended Size: ' + res.recommended_size + est + ' — ' + res.reason)
                        .prop('hidden', false);
                } else {
                    showError((res && res.reason) || 'Unable to recommend size.');
                }
            }).fail(function () {
                showError('Size recommendation service unavailable.');
            });
        });

        function pollJob(jobId) {
            state.pollTimer = setInterval(function () {
                apiCall('/jobs/' + encodeURIComponent(jobId), 'GET').done(function (job) {
                    $('#vestiq-progress-fill').css('width', (job.progress_percent || 25) + '%');
                    $('#vestiq-progress-text').text('Status: ' + job.status + ' (' + (job.progress_percent || 0) + '%)');

                    if (job.status === 'COMPLETED') {
                        clearInterval(state.pollTimer);
                        apiCall('/jobs/' + encodeURIComponent(jobId) + '/result', 'GET').done(function (res) {
                            $('#vestiq-progress-wrap').prop('hidden', true);
                            if (res && res.success && res.result_image_base64) {
                                $('#vestiq-original-img').attr('src', state.views.FRONT);
                                $('#vestiq-generated-img').attr('src', 'data:image/png;base64,' + res.result_image_base64);
                                if (res.multi_view_limitation_note) {
                                    $('#vestiq-limitation-note').text(res.multi_view_limitation_note).prop('hidden', false);
                                }
                                $('#vestiq-result-section').prop('hidden', false);
                            } else {
                                showError((res && res.message) || 'Try-on result unavailable.');
                            }
                        });
                    } else if (job.status === 'FAILED') {
                        clearInterval(state.pollTimer);
                        $('#vestiq-progress-wrap').prop('hidden', true);
                        showError(job.message || 'Virtual try-on failed.');
                    }
                });
            }, 1500);
        }

        function startTryon() {
            clearError();
            const run = function () {
                $('#vestiq-progress-wrap').prop('hidden', false);
                $('#vestiq-progress-fill').css('width', '15%');
                $('#vestiq-progress-text').text('Initiating virtual try-on...');
                apiCall('/tryon', 'POST', {
                    productId: config.productId,
                    sessionToken: state.sessionToken,
                    modelCategory: $('#vestiq-model-category').val(),
                    selectedSize: $sizeSelect.val()
                }).done(function (job) {
                    if (job && job.success && job.job_id) {
                        pollJob(job.job_id);
                    } else {
                        $('#vestiq-progress-wrap').prop('hidden', true);
                        showError((job && job.message) || 'Unable to start virtual try-on.');
                    }
                }).fail(function () {
                    $('#vestiq-progress-wrap').prop('hidden', true);
                    showError('Virtual try-on request failed.');
                });
            };

            if (!state.sessionToken) {
                uploadCustomerImages().done(function (res) {
                    if (res && res.success) {
                        run();
                    }
                });
            } else {
                run();
            }
        }

        $('#vestiq-start-tryon-btn, #vestiq-retry-btn').on('click', startTryon);

        $('#vestiq-get-recs-btn').on('click', function () {
            clearError();
            apiCall('/recommendations', 'POST', {
                modelCategory: $('#vestiq-model-category').val(),
                sizePreference: $sizeSelect.val(),
                productCategory: config.garmentCategory
            }).done(function (res) {
                const $list = $('#vestiq-recs-list').empty();
                const items = (res && res.recommendations) || [];
                if (items.length === 0) {
                    $list.text('No compatible recommendations found.');
                } else {
                    items.forEach(function (item) {
                        const $card = $('<div class="vestiq-rec-card">')
                            .append($('<strong>').text(item.name))
                            .append($('<div>').text('SKU: ' + item.sku + ' · $' + item.price))
                            .append($('<a>', { href: item.url, text: 'View Product' }));
                        $list.append($card);
                    });
                }
                $('#vestiq-recs-section').prop('hidden', false);
            });
        });
    };
});
