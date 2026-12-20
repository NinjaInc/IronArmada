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
                        <a class="ia-merchant-back-btn" href="{{ route('merchant.resource-market') }}">&larr; {{ __('t_merchant.back') }}</a>
                    </div>
                </div>

                <div class="div_trader ia-merchant-panel">
                    <div class="header">
                        <h2>{{ __('t_merchant.trader_buying') }} {{ __('t_merchant.' . $merchantType) }}</h2>
                    </div>
                    <div class="content" style="padding:14px;">
                        @include('ingame.merchant.overlay', [
                            'merchantType' => $merchantType,
                            'planet' => $planet,
                            'activeMerchant' => $activeMerchant,
                        ])
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
