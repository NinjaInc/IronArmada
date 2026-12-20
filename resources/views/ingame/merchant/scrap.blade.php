@extends('ingame.layouts.main')

@section('content')

<div id="eventboxContent" style="display: none">
    <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
</div>
<div id="traderOverviewcomponent" class="maincontent ia-merchant-page">
    <div id="traderOverview">
        <div id="inhalt">
            <div id="planet" class="detail ia-merchant-banner">
                <div id="header_text" style="display: block;">
                    <h2>{{ __('t_merchant.scrap_merchant') }}</h2>
                    <a class="ia-merchant-back-btn" href="{{ route('merchant.index') }}">&larr; {{ __('t_merchant.back') }}</a>
                </div>
            </div>

            <!-- Trader Scrap Start -->
            <div id="div_traderScrap" class="div_trader ia-merchant-panel">
                <div class="header">
                    <h2>{{ __('t_merchant.scrap_merchant') }}</h2>
                </div>
                <div class="content ia-scrap-content">
                    <p class="ia-scrap-intro">
                        {{ __('t_merchant.scrap_merchant_desc') }}
                        <span class="ia-admin-muted" style="margin-left:6px;">({{ __('t_merchant.scrap_rules') }})</span>
                    </p>

                    <div class="ia-scrap-grid">
                        {{-- Left: Offer & Bargain Panel --}}
                        <div class="ia-scrap-offer-card">
                            <div class="ia-scrap-section-head">{{ __('t_merchant.offer') }}</div>
                            <div class="ia-scrap-visual-row">
                                <img src="/img/iron-armada/ui/scrap_merchant.webp" alt="{{ __('t_merchant.scrap_merchant') }}" class="ia-scrap-portrait">
                                <div id="js_scrapOffer" class="ia-scrap-meter tooltip js_hideTipOnMobile" data-tooltip-title="{{ __('t_merchant.offer') }}">
                                    @php
                                        $maxHeight = 140;
                                        $maxPercentage = 75;
                                        $initialHeight = ($offerPercentage / $maxPercentage) * $maxHeight;
                                    @endphp
                                    <div class="js_scrap_offer_amount ia-scrap-meter-fill" style="height: {{ $initialHeight }}px;">
                                        <span>{{ $offerPercentage }}%</span>
                                    </div>
                                </div>
                            </div>

                            <p class="ia-scrap-quote">"{{ __('t_merchant.scrap_merchant_quote') }}"</p>

                            <div class="ia-scrap-payouts">
                                <div class="ia-scrap-payout-row">
                                    <span class="ia-scrap-payout-label">
                                        <img src="/img/iron-armada/ui/res_metal.webp" alt="{{ __('t_merchant.metal') }}">
                                        {{ __('t_merchant.metal') }}
                                    </span>
                                    <strong id="js_scrapAmountMetal">0</strong>
                                </div>
                                <div class="ia-scrap-payout-row">
                                    <span class="ia-scrap-payout-label">
                                        <img src="/img/iron-armada/ui/res_crystal.webp" alt="{{ __('t_merchant.crystal') }}">
                                        {{ __('t_merchant.crystal') }}
                                    </span>
                                    <strong id="js_scrapAmountCrystal">0</strong>
                                </div>
                                <div class="ia-scrap-payout-row">
                                    <span class="ia-scrap-payout-label">
                                        <img src="/img/iron-armada/ui/res_deuterium.webp" alt="{{ __('t_merchant.deuterium') }}">
                                        {{ __('t_merchant.deuterium') }}
                                    </span>
                                    <strong id="js_scrapAmountDeuterium">0</strong>
                                </div>
                            </div>

                            <div class="ia-scrap-bargain-wrap">
                                <button type="button" id="js_scrapBargain" class="btn_blue ia-scrap-bargain-btn">{{ __('t_merchant.bargain') }}</button>
                                <div class="ia-scrap-bargain-cost">
                                    {{ __('t_merchant.costs') }} <strong class="js_bargainCost">{{ number_format($bargainCost) }}</strong> {{ __('t_merchant.dark_matter') }}
                                </div>
                            </div>
                        </div>

                        {{-- Right: Units to Scrap --}}
                        <div class="ia-scrap-units-card">
                            <div class="ia-scrap-section-head">{{ __('t_merchant.objects_to_be_scrapped') }}</div>

                            <form id="breakerForm">
                                <div class="ia-scrap-tabs">
                                    <button type="button" class="ia-scrap-tab selected" id="js_tabShips">{{ __('t_merchant.ships') }}</button>
                                    <button type="button" class="ia-scrap-tab" id="js_tabDefense">{{ __('t_merchant.defensive_structures') }}</button>
                                </div>

                                {{-- Ships Grid --}}
                                <div id="js_scrapShipsPanel" class="ia-scrap-unit-grid">
                                    @php $tabindex = 0; @endphp
                                    @foreach($ships as $shipId => $shipData)
                                        @php $tabindex++; @endphp
                                        <div class="ia-scrap-unit {{ $shipData['amount'] > 0 ? 'on' : 'off' }}" id="button{{ $shipId }}">
                                            <a href="javascript:void(0);" class="ia-scrap-unit-art tooltip js_hideTipOnMobile js_maxShips" ref="#ship_{{ $shipId }}" data-tooltip-title="{{ $shipData['name'] }}">
                                                <img src="/img/iron-armada/obj/{{ $shipData['class_name'] }}.webp" alt="{{ $shipData['name'] }}">
                                                <span class="ia-scrap-unit-count amount">{{ number_format($shipData['amount']) }}</span>
                                            </a>
                                            <div class="ia-scrap-unit-name" title="{{ $shipData['name'] }}">{{ $shipData['name'] }}</div>
                                            <div class="ia-scrap-unit-controls">
                                                <input class="ship_amount textInput ia-scrap-input" tabindex="{{ $tabindex }}" name="am{{ $shipId }}" id="ship_{{ $shipId }}"
                                                       value="" type="text" pattern="[0-9,.]*" placeholder="0" {!! $shipData['amount'] == 0 ? 'readonly="readonly" disabled="disabled"' : '' !!}
                                                       data-item-id="{{ $shipId }}"
                                                       data-metal="{{ $shipData['cost']['metal'] }}" data-crystal="{{ $shipData['cost']['crystal'] }}" data-deuterium="{{ $shipData['cost']['deuterium'] }}">
                                                <button type="button" class="ia-scrap-max-btn tooltip js_maxShips" ref="#ship_{{ $shipId }}" data-tooltip-title="{{ __('t_merchant.select_all') }}" {{ $shipData['amount'] == 0 ? 'disabled' : '' }}>Max</button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                {{-- Defense Grid --}}
                                <div id="js_scrapDefensePanel" class="ia-scrap-unit-grid" style="display:none;">
                                    @if(count($defense) > 0)
                                        @foreach($defense as $defenseId => $defenseData)
                                            @php $tabindex++; @endphp
                                            <div class="ia-scrap-unit {{ $defenseData['amount'] > 0 ? 'on' : 'off' }}" id="button{{ $defenseId }}">
                                                <a href="javascript:void(0);" class="ia-scrap-unit-art tooltip js_hideTipOnMobile js_maxShips" ref="#ship_{{ $defenseId }}" data-tooltip-title="{{ $defenseData['name'] }}">
                                                    <img src="/img/iron-armada/obj/{{ $defenseData['class_name'] }}.webp" alt="{{ $defenseData['name'] }}">
                                                    <span class="ia-scrap-unit-count amount">{{ number_format($defenseData['amount']) }}</span>
                                                </a>
                                                <div class="ia-scrap-unit-name" title="{{ $defenseData['name'] }}">{{ $defenseData['name'] }}</div>
                                                <div class="ia-scrap-unit-controls">
                                                    <input class="ship_amount textInput ia-scrap-input" tabindex="{{ $tabindex }}" name="am{{ $defenseId }}" id="ship_{{ $defenseId }}"
                                                           value="" type="text" pattern="[0-9,.]*" placeholder="0" {!! $defenseData['amount'] == 0 ? 'readonly="readonly" disabled="disabled"' : '' !!}
                                                           data-item-id="{{ $defenseId }}"
                                                           data-metal="{{ $defenseData['cost']['metal'] }}" data-crystal="{{ $defenseData['cost']['crystal'] }}" data-deuterium="{{ $defenseData['cost']['deuterium'] }}">
                                                    <button type="button" class="ia-scrap-max-btn tooltip js_maxShips" ref="#ship_{{ $defenseId }}" data-tooltip-title="{{ __('t_merchant.select_all') }}" {{ $defenseData['amount'] == 0 ? 'disabled' : '' }}>Max</button>
                                                </div>
                                            </div>
                                        @endforeach
                                    @else
                                        <p class="ia-admin-muted" style="grid-column:1/-1;text-align:center;padding:20px;">{{ __('t_merchant.no_defensive_structures') }}</p>
                                    @endif
                                </div>

                                <div class="ia-scrap-actions-bar">
                                    <div class="ia-scrap-bulk-btns">
                                        <button type="button" class="btn_blue sendAll">{{ __('t_merchant.select_all') }}</button>
                                        <button type="button" class="btn_blue sendNone">{{ __('t_merchant.reset_choice') }}</button>
                                    </div>
                                    <button id="js_scrapScrapIT" class="btn_blue ia-scrap-submit-btn disabled" type="submit" disabled="disabled">{{ __('t_merchant.scrap') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="footer"></div>
            </div>
            <!-- Trader Scrap End -->

        </div>
    </div>
</div>

<script type="text/javascript">
    var offerPercentage = {{ (int)$offerPercentage }};
    var bargainCount = {{ (int)$bargainCount }};
    var bargainCost = {{ (int)$bargainCost }};
    var maxPercentage = 75;
    var darkMatter = {{ (int)$darkMatter }};
    var storageCapacity = {
        metal: {{ (int)$storageCapacity['metal'] }},
        crystal: {{ (int)$storageCapacity['crystal'] }},
        deuterium: {{ (int)$storageCapacity['deuterium'] }}
    };
    var currentResources = {
        metal: {{ (int)$currentResources['metal'] }},
        crystal: {{ (int)$currentResources['crystal'] }},
        deuterium: {{ (int)$currentResources['deuterium'] }}
    };

    var itemNames = {
        @foreach($ships as $shipId => $shipData)
            {{ $shipId }}: @json($shipData['name']),
        @endforeach
        @foreach($defense as $defenseId => $defenseData)
            {{ $defenseId }}: @json($defenseData['name']),
        @endforeach
    };

    $(document).ready(function() {
        function updateBargainButton() {
            if (offerPercentage >= maxPercentage || darkMatter < bargainCost) {
                $('#js_scrapBargain').addClass('disabled');
            } else {
                $('#js_scrapBargain').removeClass('disabled');
            }
        }

        updateBargainButton();

        $('#js_tabShips').click(function() {
            $(this).addClass('selected');
            $('#js_tabDefense').removeClass('selected');
            $('#js_scrapShipsPanel').show();
            $('#js_scrapDefensePanel').hide();
        });

        $('#js_tabDefense').click(function() {
            $(this).addClass('selected');
            $('#js_tabShips').removeClass('selected');
            $('#js_scrapDefensePanel').show();
            $('#js_scrapShipsPanel').hide();
        });

        $('.js_maxShips').click(function(e) {
            e.preventDefault();
            var ref = $(this).attr('ref');
            var $input = $(ref);
            var amount = parseInt($input.closest('.ia-scrap-unit').find('.amount').text().replace(/,/g, ''), 10) || 0;
            if (amount > 0) {
                $input.val(amount.toLocaleString());
                updateScrapOffer();
                setTimeout(function() {
                    validateStorageCapacity($input);
                }, 100);
            }
        });

        $('.sendAll').click(function(e) {
            e.preventDefault();
            var $visiblePanel = $('#js_scrapShipsPanel').is(':visible') ? $('#js_scrapShipsPanel') : $('#js_scrapDefensePanel');
            var $inputsToValidate = [];

            $visiblePanel.find('.ia-scrap-unit.on input.ship_amount').each(function() {
                var amount = parseInt($(this).closest('.ia-scrap-unit').find('.amount').text().replace(/,/g, ''), 10) || 0;
                if (amount > 0) {
                    $(this).val(amount.toLocaleString());
                    $inputsToValidate.push($(this));
                }
            });
            updateScrapOffer();

            setTimeout(function() {
                $inputsToValidate.forEach(function($input) {
                    validateStorageCapacity($input);
                });
            }, 100);
        });

        $('.sendNone').click(function(e) {
            e.preventDefault();
            var $visiblePanel = $('#js_scrapShipsPanel').is(':visible') ? $('#js_scrapShipsPanel') : $('#js_scrapDefensePanel');
            $visiblePanel.find('.ship_amount').val('');
            updateScrapOffer();
        });

        $('.ship_amount').on('input', function() {
            updateScrapOffer();
        });

        $('.ship_amount').on('change', function() {
            validateStorageCapacity($(this));
        });

        function updateScrapOffer() {
            var totalMetal = 0, totalCrystal = 0, totalDeuterium = 0;
            var hasSelection = false;

            $('.ship_amount[id]').each(function() {
                var val = parseInt($(this).val().replace(/[,.]/g, ''), 10) || 0;
                if (val > 0) {
                    hasSelection = true;
                    totalMetal += val * (parseInt($(this).data('metal'), 10) || 0);
                    totalCrystal += val * (parseInt($(this).data('crystal'), 10) || 0);
                    totalDeuterium += val * (parseInt($(this).data('deuterium'), 10) || 0);
                }
            });

            var returnMetal = Math.floor(totalMetal * (offerPercentage / 100));
            var returnCrystal = Math.floor(totalCrystal * (offerPercentage / 100));
            var returnDeuterium = Math.floor(totalDeuterium * (offerPercentage / 100));

            var freeMetalStorage = Math.max(0, storageCapacity.metal - currentResources.metal);
            var freeCrystalStorage = Math.max(0, storageCapacity.crystal - currentResources.crystal);
            var freeDeuteriumStorage = Math.max(0, storageCapacity.deuterium - currentResources.deuterium);

            returnMetal = Math.min(returnMetal, freeMetalStorage);
            returnCrystal = Math.min(returnCrystal, freeCrystalStorage);
            returnDeuterium = Math.min(returnDeuterium, freeDeuteriumStorage);

            $('#js_scrapAmountMetal').text(returnMetal.toLocaleString());
            $('#js_scrapAmountCrystal').text(returnCrystal.toLocaleString());
            $('#js_scrapAmountDeuterium').text(returnDeuterium.toLocaleString());

            if (hasSelection) {
                $('#js_scrapScrapIT').removeClass('disabled').prop('disabled', false);
            } else {
                $('#js_scrapScrapIT').addClass('disabled').prop('disabled', true);
            }
        }

        function validateStorageCapacity(targetInput) {
            var freeMetalStorage = Math.max(0, storageCapacity.metal - currentResources.metal);
            var freeCrystalStorage = Math.max(0, storageCapacity.crystal - currentResources.crystal);
            var freeDeuteriumStorage = Math.max(0, storageCapacity.deuterium - currentResources.deuterium);

            $('.ship_amount[id]').each(function() {
                if (targetInput && this === targetInput[0]) {
                    return;
                }
                var $input = $(this);
                var val = parseInt($input.val().replace(/[,.]/g, ''), 10) || 0;
                if (val <= 0) {
                    return;
                }
                var metalPerUnit = Math.floor((parseInt($input.data('metal'), 10) || 0) * (offerPercentage / 100));
                var crystalPerUnit = Math.floor((parseInt($input.data('crystal'), 10) || 0) * (offerPercentage / 100));
                var deuteriumPerUnit = Math.floor((parseInt($input.data('deuterium'), 10) || 0) * (offerPercentage / 100));

                freeMetalStorage -= metalPerUnit * val;
                freeCrystalStorage -= crystalPerUnit * val;
                freeDeuteriumStorage -= deuteriumPerUnit * val;
            });

            if (targetInput) {
                var val = parseInt(targetInput.val().replace(/[,.]/g, ''), 10) || 0;
                if (val > 0) {
                    var itemId = targetInput.attr('data-item-id');
                    var metalPerUnit = Math.floor((parseInt(targetInput.data('metal'), 10) || 0) * (offerPercentage / 100));
                    var crystalPerUnit = Math.floor((parseInt(targetInput.data('crystal'), 10) || 0) * (offerPercentage / 100));
                    var deuteriumPerUnit = Math.floor((parseInt(targetInput.data('deuterium'), 10) || 0) * (offerPercentage / 100));

                    var maxByMetal = metalPerUnit > 0 ? Math.max(0, Math.floor(freeMetalStorage / metalPerUnit)) : Number.MAX_SAFE_INTEGER;
                    var maxByCrystal = crystalPerUnit > 0 ? Math.max(0, Math.floor(freeCrystalStorage / crystalPerUnit)) : Number.MAX_SAFE_INTEGER;
                    var maxByDeuterium = deuteriumPerUnit > 0 ? Math.max(0, Math.floor(freeDeuteriumStorage / deuteriumPerUnit)) : Number.MAX_SAFE_INTEGER;

                    var maxAmount = Math.max(0, Math.min(val, maxByMetal, maxByCrystal, maxByDeuterium));

                    if (maxAmount < val) {
                        var itemName = itemNames[itemId] || @json(__('t_merchant.unknown_item'));
                        targetInput.val(maxAmount.toLocaleString());

                        var storageInsufficientTpl = @json(__('t_merchant.error.scrap.storage_insufficient'));
                        var message = storageInsufficientTpl.replace(':item', itemName).replace(':amount', maxAmount === 0 ? '0' : maxAmount.toLocaleString());
                        fadeBox(message, true);
                        updateScrapOffer();
                    }
                }
            }
        }

        $('#js_scrapBargain').click(function(e) {
            e.preventDefault();

            if (offerPercentage >= maxPercentage) {
                errorBoxNotify(LocalizationStrings.error, @json(__('t_merchant.offer_at_maximum')), 'OK');
                return;
            }

            if (darkMatter < bargainCost) {
                errorBoxDecision(
                    LocalizationStrings.error,
                    @json(__('t_merchant.not_enough_dark_matter')),
                    @json(__('t_merchant.yes')),
                    @json(__('t_merchant.no')),
                    function() {}
                );
                return;
            }

            $.post('{{ route('merchant.scrap.bargain') }}', {
                _token: '{{ csrf_token() }}'
            }, function(response) {
                if (response.success) {
                    offerPercentage = response.newPercentage;
                    bargainCount = response.bargainCount;
                    bargainCost = response.newCost;
                    darkMatter = response.darkMatter;

                    $('.js_scrap_offer_amount span').text(offerPercentage + '%');
                    var barHeight = (offerPercentage / maxPercentage) * 140;
                    $('.js_scrap_offer_amount').css('height', barHeight + 'px');
                    $('.js_bargainCost').text(bargainCost.toLocaleString());
                    $('#resources_darkmatter').text(darkMatter.toLocaleString());

                    updateScrapOffer();
                    updateBargainButton();
                    fadeBox(@json(__('t_merchant.negotiation_successful')), false);
                } else {
                    errorBoxNotify(LocalizationStrings.error, response.message);
                }
            }).fail(function(xhr) {
                var response = xhr.responseJSON;
                errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_occurred')));
            });
        });

        $('#breakerForm').submit(function(e) {
            e.preventDefault();

            var items = {};
            var hasItems = false;

            $('.ship_amount[id]').each(function() {
                var val = parseInt($(this).val().replace(/[,.]/g, ''), 10) || 0;
                if (val > 0) {
                    var id = $(this).attr('name').replace('am', '');
                    items[id] = val;
                    hasItems = true;
                }
            });

            if (!hasItems) {
                errorBoxNotify(LocalizationStrings.error, @json(__('t_merchant.select_items_to_scrap')));
                return;
            }

            $.post('{{ route('merchant.scrap.execute') }}', {
                _token: '{{ csrf_token() }}',
                items: items
            }, function() {
                showScrapConfirmation(items);
            }).fail(function(xhr) {
                var response = xhr.responseJSON;
                if (response && response.needsConfirmation && response.warnings) {
                    if (response.adjustedItems) {
                        Object.keys(response.adjustedItems).forEach(function(itemId) {
                            var input = $('input[data-item-id="' + itemId + '"]');
                            if (input.length) {
                                input.val(response.adjustedItems[itemId]);
                            }
                        });
                    }
                    response.warnings.forEach(function(warning) {
                        fadeBox(warning.message, true);
                    });
                    updateScrapOffer();
                } else {
                    errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_occurred')));
                }
            });
        });

        function showScrapConfirmation(items) {
            var itemListHtml = '<div style="text-align: left; margin-left: 30px">';
            $.each(items, function(id, amount) {
                var itemName = itemNames[id] || @json(__('t_merchant.unknown_item'));
                itemListHtml += amount + 'x ' + itemName + '<br>';
            });
            itemListHtml += '</div>';

            var confirmMessage = @json(__('t_merchant.scrap_confirmation')) + '<br><br>' + itemListHtml;

            errorBoxDecision(
                @json(__('t_merchant.scrap_merchant')),
                confirmMessage,
                @json(__('t_merchant.yes')),
                @json(__('t_merchant.no')),
                function() {
                    $.post('{{ route('merchant.scrap.execute') }}', {
                        _token: '{{ csrf_token() }}',
                        items: items,
                        confirmed: true
                    }, function(response) {
                        if (response.success) {
                            fadeBox(response.message, false);
                            setTimeout(function() {
                                window.location.reload();
                            }, 1500);
                        } else {
                            errorBoxNotify(LocalizationStrings.error, response.message);
                        }
                    }).fail(function(xhr) {
                        var response = xhr.responseJSON;
                        errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_occurred')));
                    });
                }
            );
        }

        initTooltips();
    });
</script>

@endsection
