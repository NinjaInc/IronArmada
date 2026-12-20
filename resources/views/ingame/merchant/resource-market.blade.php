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
                        <h2>{{ __('t_merchant.resource_market') }}</h2>
                        <a class="ia-merchant-back-btn" href="{{ route('merchant.index') }}">&larr; {{ __('t_merchant.back') }}</a>
                    </div>
                    @if($activeMerchant)
                        <div id="slot01" class="slot ia-merchant-header-slot">
                            <a href="{{ route('merchant.market', ['type' => $activeMerchant['type']]) }}?overlay=1"
                               class="overlay tooltipHTML js_hideTipOnMobile btn_blue"
                               data-overlay-class="traderlayer"
                               data-tooltip-title="{{ __('t_merchant.trade_tooltip') }}">
                                {{ __('t_merchant.trade') }}
                            </a>
                        </div>
                    @endif
                </div>

                <!-- Trader Resources Start -->
                <div id="div_traderResources" class="div_trader ia-merchant-panel">
                    <div id="boxHeader" class="header">
                        <h2>{{ __('t_merchant.resource_market') }}</h2>
                    </div>

                    <div class="content ia-rm-content">
                        <div class="ia-rm-intro">
                            <h3>{{ __('t_merchant.exchange_your_resources') }}</h3>
                            <p>{{ __('t_merchant.exchange_resources_desc') }}</p>
                        </div>

                        <div class="ia-rm-grid">
                            <div class="ia-rm-step-card">
                                <div class="ia-rm-step-title">{{ __('t_merchant.step_one_exchange') }}</div>
                                <div class="ia-rm-res-grid">
                                    <a role="button" href="javascript:void(0);"
                                       class="ia-rm-res-tile tooltipHTML js_selectResource {{ $activeMerchant && $activeMerchant['type'] === 'metal' ? 'active oldTraderActive' : '' }}"
                                       data-resource-id="1"
                                       data-resource-type="metal"
                                       data-tooltip-title="{{ __('t_merchant.sell_metal_tooltip') }}">
                                        <img src="/img/iron-armada/ui/res_metal.webp" alt="{{ __('t_merchant.metal') }}">
                                        <span>{{ __('t_merchant.metal') }}</span>
                                    </a>
                                    <a role="button" href="javascript:void(0);"
                                       class="ia-rm-res-tile tooltipHTML js_selectResource {{ $activeMerchant && $activeMerchant['type'] === 'crystal' ? 'active oldTraderActive' : '' }}"
                                       data-resource-id="2"
                                       data-resource-type="crystal"
                                       data-tooltip-title="{{ __('t_merchant.sell_crystal_tooltip') }}">
                                        <img src="/img/iron-armada/ui/res_crystal.webp" alt="{{ __('t_merchant.crystal') }}">
                                        <span>{{ __('t_merchant.crystal') }}</span>
                                    </a>
                                    <a role="button" href="javascript:void(0);"
                                       class="ia-rm-res-tile tooltipHTML js_selectResource {{ $activeMerchant && $activeMerchant['type'] === 'deuterium' ? 'active oldTraderActive' : '' }}"
                                       data-resource-id="3"
                                       data-resource-type="deuterium"
                                       data-tooltip-title="{{ __('t_merchant.sell_deuterium_tooltip') }}">
                                        <img src="/img/iron-armada/ui/res_deuterium.webp" alt="{{ __('t_merchant.deuterium') }}">
                                        <span>{{ __('t_merchant.deuterium') }}</span>
                                    </a>
                                </div>
                            </div>

                            <div class="ia-rm-step-card">
                                <div class="ia-rm-step-title">{{ __('t_merchant.step_two_call') }}</div>
                                <div class="ia-rm-action-box">
                                    <div id="js_alreadyPaidSection" class="{{ $activeMerchant ? '' : 'hidden' }}">
                                        <p class="ia-rm-cost-line">
                                            <strong>{{ __('t_merchant.costs') }}</strong>
                                            <span style="color:#8be38b;">{{ __('t_merchant.already_paid') }}</span>
                                        </p>
                                        <div class="ia-rm-btn-row">
                                            <a id="js_tradeBtn"
                                               class="overlay tooltipHTML js_hideTipOnMobile btn_blue"
                                               data-overlay-class="traderlayer"
                                               href="{{ $activeMerchant ? route('merchant.market', ['type' => $activeMerchant['type']]) . '?overlay=1' : '#' }}"
                                               data-tooltip-title="{{ __('t_merchant.trade_tooltip') }}">
                                                {{ __('t_merchant.trade') }}
                                            </a>
                                        </div>
                                    </div>

                                    <div id="js_callMerchantSection" class="getNewTraderDiv {{ $activeMerchant ? 'hidden' : '' }}">
                                        <p class="ia-rm-cost-line">
                                            {{ __('t_merchant.costs') }}
                                            <strong style="color:#f5b942;">{{ number_format($merchantCost) }} {{ __('t_merchant.dark_matter') }}</strong>
                                            <span class="ia-admin-muted">({{ __('t_merchant.per_call') }})</span>
                                        </p>
                                        <div class="ia-rm-btn-row">
                                            <button type="button" class="btn_blue ia-rm-call-btn" id="js_callMerchantBtn" disabled="disabled">
                                                {{ __('t_merchant.call_merchant') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="boxFooter" class="footer"></div>
                </div>
                <!-- Trader Resources End -->
            </div>
        </div>
    </div>

    <script type="text/javascript">
        $(document).ready(function() {
            var selectedResource = {!! $activeMerchant ? json_encode($activeMerchant['type']) : 'null' !!};
            var activeMerchantType = {!! $activeMerchant ? json_encode($activeMerchant['type']) : 'null' !!};
            var currentDarkMatter = {{ (int)$darkMatter }};
            var merchantCost = {{ (int)$merchantCost }};

            function updateCallButtonState() {
                var callBtn = $('#js_callMerchantBtn');
                if (selectedResource && currentDarkMatter >= merchantCost) {
                    callBtn.prop('disabled', false).removeAttr('disabled').css('cursor', 'pointer');
                } else {
                    callBtn.prop('disabled', true).attr('disabled', 'disabled').css('cursor', 'not-allowed');
                }
            }

            $(document).on('click', '#js_tradeBtn', function() {
                if (activeMerchantType) {
                    setTimeout(function() {
                        $('.js_selectResource').removeClass('active');
                        $('.js_selectResource[data-resource-type="' + activeMerchantType + '"]').addClass('oldTraderActive');
                    }, 50);
                }
            });

            $('.js_selectResource').click(function(e) {
                e.preventDefault();
                selectedResource = $(this).data('resource-type');

                if (activeMerchantType && selectedResource !== activeMerchantType) {
                    $('.js_selectResource').removeClass('active');
                    $('.js_selectResource[data-resource-type="' + activeMerchantType + '"]').addClass('oldTraderActive');
                    $(this).addClass('active');

                    $('#js_alreadyPaidSection').addClass('hidden');
                    $('#js_callMerchantSection').removeClass('hidden');
                    updateCallButtonState();
                } else if (activeMerchantType && selectedResource === activeMerchantType) {
                    $('.js_selectResource').removeClass('oldTraderActive active');
                    $(this).addClass('active');

                    $('#js_callMerchantSection').addClass('hidden');
                    $('#js_alreadyPaidSection').removeClass('hidden');
                } else {
                    $('.js_selectResource').removeClass('active');
                    $(this).addClass('active');

                    $('#js_callMerchantSection').removeClass('hidden');
                    $('#js_alreadyPaidSection').addClass('hidden');
                    updateCallButtonState();
                }
            });

            $('#js_callMerchantBtn').click(function(e) {
                e.preventDefault();

                if ($(this).prop('disabled') || !selectedResource) {
                    return false;
                }

                if (currentDarkMatter < merchantCost) {
                    errorBoxNotify(LocalizationStrings.error, @json(__('t_merchant.insufficient_dm_call', ['cost' => number_format($merchantCost)])));
                    return false;
                }

                var button = $(this);
                var originalText = button.text();
                button.prop('disabled', true).text(@json(__('t_merchant.calling_merchant')));

                $.ajax({
                    url: '{{ route('merchant.call') }}',
                    type: 'POST',
                    data: {
                        type: selectedResource,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        if (response.success) {
                            if (typeof response.darkMatter === 'number') {
                                currentDarkMatter = response.darkMatter;
                                $('#resources_darkmatter').text(currentDarkMatter.toLocaleString());
                            }

                            var tradeUrl = '{{ route('merchant.market', ['type' => '__TYPE__']) }}'.replace('__TYPE__', selectedResource) + '?overlay=1';
                            activeMerchantType = selectedResource;

                            $('.js_selectResource').removeClass('oldTraderActive active');
                            $('.js_selectResource[data-resource-type="' + selectedResource + '"]').addClass('active');

                            $('#js_callMerchantSection').addClass('hidden');
                            $('#js_tradeBtn').attr('href', tradeUrl);
                            $('#js_alreadyPaidSection').removeClass('hidden');

                            if ($('#slot01').length === 0) {
                                var headerTradeLink = '<div id="slot01" class="slot ia-merchant-header-slot"><a href="' + tradeUrl + '" class="overlay tooltipHTML js_hideTipOnMobile btn_blue" data-overlay-class="traderlayer" data-tooltip-title="{{ __('t_merchant.trade_tooltip') }}">{{ __('t_merchant.trade') }}</a></div>';
                                $('#planet').append(headerTradeLink);
                            } else {
                                $('#slot01 a').attr('href', tradeUrl);
                            }

                            button.text(originalText);

                            var $tempLink = $('<a class="overlay" data-overlay-class="traderlayer" href="' + tradeUrl + '"></a>');
                            $tempLink.appendTo('body');
                            $tempLink.click();
                            $tempLink.remove();

                            setTimeout(function() {
                                $('.js_selectResource').removeClass('active');
                                $('.js_selectResource[data-resource-type="' + selectedResource + '"]').addClass('oldTraderActive');
                            }, 50);
                        } else {
                            errorBoxNotify(LocalizationStrings.error, response.message || @json(__('t_merchant.failed_to_call')));
                            button.prop('disabled', false).text(originalText);
                        }
                    },
                    error: function(xhr) {
                        var response = xhr.responseJSON;
                        errorBoxNotify(LocalizationStrings.error, response && response.message ? response.message : @json(__('t_merchant.error_retry')));
                        button.prop('disabled', false).text(originalText);
                    }
                });
            });
        });
    </script>

@endsection
