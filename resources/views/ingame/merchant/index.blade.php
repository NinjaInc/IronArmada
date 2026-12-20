@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>
    <div id="traderOverviewcomponent" class="maincontent ia-merchant-page">
        <div id="traderOverview">
            <div id="inhalt">
                <div id="planet" class="detail ia-merchant-banner">
                    <div id="header_text" style="display: block;">
                        <h2>{{ __('t_ingame.layout.merchant') }}</h2>
                    </div>
                </div>

                <div class="div_trader ia-merchant-panel">
                    <div class="header">
                        <h2>{{ __('t_ingame.layout.merchant') }}</h2>
                    </div>
                    <div class="content ia-merchant-hub-body">
                        @php
                            $tileAuctions = resolve(\OGame\Services\AuctionService::class);
                            $tileEnabled = $tileAuctions->isEnabled();
                            $tileAuction = $tileEnabled ? $tileAuctions->current() : null;
                        @endphp

                        <div class="ia-merchant-hub-grid">
                            {{-- 1. Resource Market --}}
                            <a href="{{ route('merchant.resource-market') }}" id="js_traderResources" class="ia-merchant-card">
                                <div class="ia-merchant-card-art" style="background-image:url('/img/iron-armada/banners/merchant.jpg');">
                                    @if (!empty($activeMerchant))
                                        <span class="ia-merchant-card-badge is-active">{{ __('t_merchant.trade') }}: {{ __('t_merchant.' . $activeMerchant['type']) }}</span>
                                    @else
                                        <span class="ia-merchant-card-badge">{{ number_format($merchantCost) }} DM</span>
                                    @endif
                                </div>
                                <div class="ia-merchant-card-body">
                                    <h3>{{ __('t_merchant.resource_market') }}</h3>
                                    <p>{{ __('t_merchant.exchange_resources_desc') }}</p>
                                </div>
                            </a>

                            {{-- 2. Armada Salvage Auctioneer --}}
                            <a href="{{ route('merchant.auction.index') }}" id="js_traderAuctioneer" class="ia-merchant-card">
                                <div class="ia-merchant-card-art" style="background-image:url('/img/iron-armada/auction/auction.jpg');">
                                    @if ($tileEnabled)
                                        <span class="ia-auction-badge ia-merchant-card-badge {{ $tileAuction !== null ? 'is-active' : '' }}" id="ia-auction-badge">
                                            @if ($tileAuction === null)
                                                {{ __('t_merchant.auction.badge_closed') }}
                                            @elseif ((int)$tileAuction->current_bid > 0)
                                                {{ number_format((int)$tileAuction->current_bid, 0, '.', ',') }}
                                            @else
                                                {{ __('t_merchant.auction.badge_current') }}
                                            @endif
                                        </span>
                                    @endif
                                </div>
                                <div class="ia-merchant-card-body">
                                    <h3>{{ __('t_merchant.auctioneer') }}</h3>
                                    <p>{{ __('t_merchant.auctioneer_desc') }}</p>
                                </div>
                            </a>

                            {{-- 3. Scrap Merchant --}}
                            <a href="{{ route('merchant.scrap') }}" id="js_traderScrap" class="ia-merchant-card">
                                <div class="ia-merchant-card-art" style="background-image:url('/img/iron-armada/ui/scrap_merchant.webp');">
                                    <span class="ia-merchant-card-badge">{{ $scrapOfferPercentage ?? 35 }}% {{ __('t_merchant.offer') }}</span>
                                </div>
                                <div class="ia-merchant-card-body">
                                    <h3>{{ __('t_merchant.scrap_merchant') }}</h3>
                                    <p>{{ __('t_merchant.scrap_merchant_desc') }}</p>
                                </div>
                            </a>

                            {{-- 4. Import / Export --}}
                            <a href="{{ route('merchant.import-export.index') }}" id="js_traderImportExport" class="ia-merchant-card">
                                <div class="ia-merchant-card-art" style="background-image:url('/img/iron-armada/ui/import_export_crate.webp');">
                                    <span class="ia-merchant-card-badge">{{ __('t_merchant.ie_container') }}</span>
                                </div>
                                <div class="ia-merchant-card-body">
                                    <h3>{{ __('t_merchant.import_export') }}</h3>
                                    <p>{{ __('t_merchant.import_export_desc') }}</p>
                                </div>
                            </a>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>

@endsection
