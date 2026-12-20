<div id="merchant" class="ia-merchant-trade-box">
    @if ($activeMerchant && isset($activeMerchant['trade_rates']['receive']))
        <form id="TraderForm" action="javascript:void(0);" onsubmit="trySubmit();">
            <table id="merchanttable" class="ia-merchant-trade-table" cellpadding="0" cellspacing="0">
                <thead>
                    <tr>
                        <th colspan="2" style="text-align:left;">{{ __('t_merchant.resource_market') }}</th>
                        <th>{{ __('t_merchant.trade') }}</th>
                        <th></th>
                        <th class="freeStorage">{{ __('t_merchant.free_storage_capacity') }}</th>
                        <th class="tradingRate">{{ __('t_merchant.exchange_rate') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $resources = ['metal' => 1, 'crystal' => 2, 'deuterium' => 3];
                        $rowIndex = 0;
                    @endphp

                    @foreach($resources as $resourceKey => $resourceId)
                        @php
                            $isSelling = ($resourceKey === $merchantType);
                            $rowClass = ($rowIndex % 2 === 0) ? 'alt' : '';
                            $rowIndex++;

                            $currentAmount = match($resourceKey) {
                                'metal' => $planet->metal()->get(),
                                'crystal' => $planet->crystal()->get(),
                                'deuterium' => $planet->deuterium()->get(),
                                default => 0
                            };
                            $storageCapacity = match($resourceKey) {
                                'metal' => $planet->metalStorage()->get(),
                                'crystal' => $planet->crystalStorage()->get(),
                                'deuterium' => $planet->deuteriumStorage()->get(),
                                default => 0
                            };
                            $freeStorageAmount = max(0, $storageCapacity - $currentAmount);
                        @endphp

                        <tr class="{{ $rowClass }} {{ $isSelling ? 'toSell' : '' }}">
                            <td class="resIcon noCenter">
                                <img src="/img/iron-armada/ui/res_{{ $resourceKey }}.webp" alt="{{ __('t_merchant.' . $resourceKey) }}" class="ia-trade-res-icon">
                            </td>
                            <td class="noCenter"><strong>{{ __('t_merchant.' . $resourceKey) }}</strong></td>

                            @if($isSelling)
                                <td id="toSell">
                                    <span id="{{ $resourceId }}_value_label">{{ number_format($currentAmount, 0, '.', ',') }}</span>
                                </td>
                                <td>&nbsp;</td>
                                <td><span class="ia-status-pill is-warn">{{ __('t_merchant.being_sold') }}</span></td>
                                <td class="rate">
                                    @php
                                        $baseRate = match($merchantType) {
                                            'metal' => 3.00,
                                            'crystal' => 2.00,
                                            'deuterium' => 1.00,
                                            default => 1.00
                                        };
                                    @endphp
                                    <span class="tooltipHTML tooltipRight" data-tooltip-title="{{ __('t_merchant.get_new_exchange_rate') }}">
                                        {{ number_format($baseRate, 2, '.', '') }}
                                    </span>
                                </td>
                                <input type="hidden" name="{{ $resourceId }}_value" id="{{ $resourceId }}_value" value="0">
                            @else
                                <td>
                                    <input type="text" pattern="[0-9,.]*" tabindex="{{ $resourceId }}" class="textinput ia-trade-input" size="11"
                                           name="{{ $resourceId }}_value" id="{{ $resourceId }}_value" value="0"
                                           onkeyup="checkValue({{ $resourceId }})" onchange="checkValue({{ $resourceId }})">
                                </td>
                                <td>
                                    <button type="button" onclick="setMaxValue({{ $resourceId }}); return false;"
                                            class="btn_blue ia-trade-max-btn tooltip js_hideTipOnMobile"
                                            data-tooltip-title="{{ __('t_merchant.exchange_maximum_amount') }}">
                                        MAX
                                    </button>
                                </td>
                                <td><span id="{{ $resourceId }}_storage">{{ number_format($freeStorageAmount, 0, '.', ',') }}</span></td>
                                <td class="rate tooltipHTML tooltipRight" data-tooltip-title="{{ __('t_merchant.get_new_exchange_rate') }}">
                                    <span class="undermark">{{ number_format((float)($activeMerchant['trade_rates']['receive'][$resourceKey]['rate'] ?? 1), 2, '.', '') }}</span>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="ia-trade-notice">{{ __('t_merchant.trader_delivery_notice') }}</p>

            <div class="ia-trade-actions">
                <input type="button" tabindex="3" name="tradebutton" class="btn_blue"
                       value="{{ __('t_merchant.trade_resources') }}" onclick="trySubmit();">
                <div class="ia-trade-newrate">
                    <button type="button" tabindex="4" name="tradebuttonRate"
                            class="btn_blue buttonTraderNewRate" data-merchant-type="{{ $merchantType }}">
                        {{ __('t_merchant.new_exchange_rate') }}
                    </button>
                    <span class="ia-admin-muted">{{ __('t_merchant.costs') }} 3,500 {{ __('t_merchant.dark_matter') }}</span>
                </div>
            </div>
        </form>

        <script type="text/javascript">
            var freeStorage = {
                @foreach(['metal' => 1, 'crystal' => 2, 'deuterium' => 3] as $resourceKey => $resourceId)
                    @php
                        $currentAmount = match($resourceKey) {
                            'metal' => $planet->metal()->get(),
                            'crystal' => $planet->crystal()->get(),
                            'deuterium' => $planet->deuterium()->get(),
                            default => 0
                        };
                        $storageCapacity = match($resourceKey) {
                            'metal' => $planet->metalStorage()->get(),
                            'crystal' => $planet->crystalStorage()->get(),
                            'deuterium' => $planet->deuteriumStorage()->get(),
                            default => 0
                        };
                        $freeStorageAmount = max(0, floor($storageCapacity - $currentAmount));
                    @endphp
                    "{{ $resourceId }}": {{ (int)$freeStorageAmount }},
                @endforeach
            };

            var baseFactor = {
                1: 3.00,
                2: 2.00,
                3: 1.00
            };

            var tradeFactor = {
                @foreach(['metal' => 1, 'crystal' => 2, 'deuterium' => 3] as $resourceKey => $resourceId)
                    @if($resourceKey === $merchantType)
                        "{{ $resourceId }}": 1.0,
                    @else
                        "{{ $resourceId }}": {{ (float)($activeMerchant['trade_rates']['receive'][$resourceKey]['rate'] ?? 1.0) }},
                    @endif
                @endforeach
            };

            var offer_id = "{{ $merchantType }}";
            @php
                $offerAmount = match($merchantType) {
                    'metal' => $planet->metal()->get(),
                    'crystal' => $planet->crystal()->get(),
                    'deuterium' => $planet->deuterium()->get(),
                    default => 0
                };
            @endphp
            var offer_amount = Math.floor({{ $offerAmount }});
            var token = "{{ csrf_token() }}";
            var merchantType = "{{ $merchantType }}";
            var currentPlanetId = {{ $planet->getPlanetId() }};

            $(function() {
                $('.buttonTraderNewRate').off('click').on('click', callTrader);
                initTooltips();

                var merchantTitle = @json(__('t_merchant.trader_buying') . ' ' . ucfirst($merchantType) . '.');
                if (typeof $('.overlayDiv.traderlayer').dialog === 'function') {
                    $('.overlayDiv.traderlayer').dialog('option', 'title', merchantTitle);
                }

                // Detect planet switches and reload full Resource Market page cleanly (never raw ?overlay=1).
                var planetCheckInterval = setInterval(function() {
                    if (!$('#TraderForm').length) {
                        clearInterval(planetCheckInterval);
                        return;
                    }
                    var planetLink = document.querySelector('.smallplanet.active a');
                    if (planetLink && planetLink.href) {
                        var match = planetLink.href.match(/[?&]cp=(\d+)/);
                        if (match && parseInt(match[1], 10) !== currentPlanetId) {
                            clearInterval(planetCheckInterval);
                            window.location.href = '{{ route('merchant.resource-market') }}';
                        }
                    }
                }, 1000);
            });

            function checkValue(resourceId) {
                var input = document.getElementById(resourceId + '_value');
                formatNumber(input, $(input).val());

                var value = parseInt($(input).val().replace(/[,\.]/g, '')) || 0;
                var giveResourceId = {{ $resources[$merchantType] }};
                var giveRate = baseFactor[giveResourceId];
                var receiveRate = tradeFactor[resourceId];

                var committed = 0;
                for (var rid in tradeFactor) {
                    var ridInt = parseInt(rid, 10);
                    if (ridInt === giveResourceId || ridInt === parseInt(resourceId, 10)) { continue; }
                    var otherVal = parseInt($('#' + rid + '_value').val().replace(/[,\.]/g, '')) || 0;
                    if (otherVal > 0) {
                        committed += Math.ceil(otherVal * (giveRate / tradeFactor[rid]));
                    }
                }
                var remainingBudget = Math.max(0, offer_amount - committed);
                var neededAmount = Math.ceil(value * (giveRate / receiveRate));

                if (neededAmount > remainingBudget) {
                    value = Math.floor(remainingBudget * (receiveRate / giveRate));
                    formatNumber(input, value);
                }

                var maxStorage = freeStorage[resourceId];
                if (value > maxStorage) {
                    value = maxStorage;
                    formatNumber(input, value);
                }

                var totalNeeded = 0;
                @foreach(['metal' => 1, 'crystal' => 2, 'deuterium' => 3] as $resourceKey => $resourceId)
                    @if($resourceKey !== $merchantType)
                        var val{{ $resourceId }} = parseInt($('#{{ $resourceId }}_value').val().replace(/[,\.]/g, '')) || 0;
                        if (val{{ $resourceId }} > 0) {
                            totalNeeded += Math.ceil(val{{ $resourceId }} * (giveRate / tradeFactor[{{ $resourceId }}]));
                        }
                    @endif
                @endforeach

                $('#' + giveResourceId + '_value_label').text(number_format(totalNeeded, 0));
            }

            function setMaxValue(resourceId) {
                var giveResourceId = {{ $resources[$merchantType] }};
                var giveRate = baseFactor[giveResourceId];
                var receiveRate = tradeFactor[resourceId];
                var maxFromStorage = Math.floor(freeStorage[resourceId]);

                var committed = 0;
                for (var rid in tradeFactor) {
                    var ridInt = parseInt(rid, 10);
                    if (ridInt === giveResourceId || ridInt === parseInt(resourceId, 10)) { continue; }
                    var otherVal = parseInt($('#' + rid + '_value').val().replace(/[,\.]/g, '')) || 0;
                    if (otherVal > 0) {
                        committed += Math.ceil(otherVal * (giveRate / tradeFactor[rid]));
                    }
                }
                var remainingBudget = Math.max(0, offer_amount - committed);
                var maxFromAvailable = Math.floor(remainingBudget * (receiveRate / giveRate));

                var wouldNeed = Math.ceil(maxFromAvailable * (giveRate / receiveRate));
                while (wouldNeed > remainingBudget && maxFromAvailable > 0) {
                    maxFromAvailable--;
                    wouldNeed = Math.ceil(maxFromAvailable * (giveRate / receiveRate));
                }

                var maxValue = Math.floor(Math.min(maxFromAvailable, maxFromStorage));
                $('#' + resourceId + '_value').val(maxValue);
                checkValue(resourceId);
            }

            function trySubmit() {
                var giveResourceId = {{ $resources[$merchantType] }};
                var giveRate = baseFactor[giveResourceId];
                var receiveResources = {};
                var totalGiveAmount = 0;

                @foreach(['metal' => 1, 'crystal' => 2, 'deuterium' => 3] as $resourceKey => $resourceId)
                    @if($resourceKey !== $merchantType)
                        var value{{ $resourceId }} = parseInt($('#{{ $resourceId }}_value').val().replace(/[,\.]/g, '')) || 0;
                        if (value{{ $resourceId }} > 0) {
                            receiveResources['{{ $resourceKey }}'] = value{{ $resourceId }};
                            totalGiveAmount += Math.ceil(value{{ $resourceId }} * (giveRate / tradeFactor[{{ $resourceId }}]));
                        }
                    @endif
                @endforeach

                if (Object.keys(receiveResources).length === 0 || totalGiveAmount === 0) {
                    errorBoxNotify(LocalizationStrings.error, @json(__('t_merchant.please_select_resource')));
                    return false;
                }

                if (totalGiveAmount > offer_amount + 1) {
                    errorBoxNotify(LocalizationStrings.error, @json(__('t_merchant.not_enough_resources')));
                    return false;
                }

                if (totalGiveAmount > offer_amount) {
                    totalGiveAmount = offer_amount;
                }

                $.post('{{ route('merchant.trade') }}', {
                    _token: token,
                    give_resource: merchantType,
                    receive_resources: receiveResources,
                    give_amount: totalGiveAmount,
                }, function(response) {
                    if (response.success) {
                        fadeBox(response.message || @json(__('t_merchant.trade_completed_success')), false);
                        setTimeout(function() {
                            location.reload();
                        }, 1000);
                    } else {
                        errorBoxNotify(LocalizationStrings.error, response.message || @json(__('t_merchant.trade_failed')));
                    }
                }).fail(function(xhr) {
                    var response = xhr.responseJSON;
                    errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_retry')));
                });
            }

            function callTrader() {
                errorBoxDecision(
                    @json(__('t_ingame.shared.caution')),
                    @json(__('t_merchant.new_rate_confirmation')),
                    LocalizationStrings.yes,
                    LocalizationStrings.no,
                    function() {
                        $.post('{{ route('merchant.call') }}', {
                            _token: token,
                            type: merchantType
                        }, function(response) {
                            if (response.success) {
                                fadeBox(@json(__('t_merchant.merchant_called_success')), false);
                                setTimeout(function() {
                                    location.reload();
                                }, 1000);
                            } else {
                                errorBoxNotify(LocalizationStrings.error, response.message || @json(__('t_merchant.failed_to_call')));
                            }
                        }).fail(function(xhr) {
                            var response = xhr.responseJSON;
                            errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_retry')));
                        });
                    }
                );
            }
        </script>
    @else
        <div style="text-align:center;padding:24px;">
            <p style="color:#8fb3d1;margin:0 0 8px;">{{ __('t_merchant.no_merchant_available') }}</p>
            <p style="color:#9ab3c9;font-size:12px;margin:0 0 12px;">{{ __('t_merchant.please_call_merchant') }}</p>
            <a href="{{ route('merchant.resource-market') }}" class="btn_blue">{{ __('t_merchant.resource_market') }}</a>
        </div>
    @endif
</div>
