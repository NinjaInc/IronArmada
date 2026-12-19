@extends('ingame.layouts.main')

@section('content')
    <div id="halloffamecomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-hof-header" style="background-image:url(/img/iron-armada/banners/hall_of_fame.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.hall_of_fame.report_title') }} {{ $coords }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ $attacker_name }} vs {{ $defender_name }} — {{ $coords }}</h2>
                    </div>
                    <div class="content" style="padding:14px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
                            <a href="{{ route('halloffame.index') }}" class="btn_blue">&larr; {{ __('t_ingame.hall_of_fame.back') }}</a>
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <label style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.hall_of_fame.share_link') }}:</label>
                                <input type="text" readonly value="{{ $share_url }}" onclick="this.select();"
                                       class="textInput" style="width:280px;font-size:11px;">
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:14px;">
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.hall_of_fame.col_destruction') }}</div>
                                <div style="color:#f5b942;font-size:16px;font-weight:bold;">{{ number_format($total_loss) }}</div>
                                <div style="font-size:11px;color:#9ab;">{{ $round_count }} {{ __('t_ingame.hall_of_fame.rounds') }} &middot; {{ $created_at }}</div>
                            </div>
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.hall_of_fame.col_loot') }}</div>
                                <div style="font-size:15px;font-weight:bold;">{{ number_format($loot_total) }}</div>
                                <div style="font-size:11px;color:#9ab;">M: {{ number_format($loot_metal) }} / C: {{ number_format($loot_crystal) }} / D: {{ number_format($loot_deuterium) }}</div>
                            </div>
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.hall_of_fame.col_debris') }}</div>
                                <div style="font-size:15px;font-weight:bold;">{{ number_format($debris_total) }}</div>
                                <div style="font-size:11px;color:#9ab;">M: {{ number_format($debris_metal) }} / C: {{ number_format($debris_crystal) }}@if($debris_deuterium > 0) / D: {{ number_format($debris_deuterium) }}@endif</div>
                            </div>
                        </div>

                        @if ($moon_created)
                            <div class="alert alert-success" style="margin-bottom:12px;">
                                {{ __('t_ingame.hall_of_fame.moon_formed_banner', ['chance' => $moon_chance]) }}
                            </div>
                        @endif

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
                            <div class="bborder" style="padding:10px;">
                                <h3 style="margin-bottom:6px;color:#f5b942;">
                                    {{ __('t_ingame.hall_of_fame.attacker') }}:
                                    @if (!empty($attacker_id))
                                        <a class="txt_link" href="{{ route('profile.show', ['userId' => $attacker_id]) }}">{{ $attacker_name }}</a>
                                    @else
                                        {{ $attacker_name }}
                                    @endif
                                </h3>
                                <p style="font-size:11px;color:#9ab;margin-bottom:8px;">{{ __('t_ingame.hall_of_fame.losses') }}: <strong>{{ number_format($attacker_loss) }}</strong></p>
                                @if (empty($attacker_units_start))
                                    <p style="font-size:11px;color:#8fb3d1;">—</p>
                                @else
                                    <table class="members" style="width:100%;">
                                        <thead><tr><th>{{ __('t_ingame.hall_of_fame.unit') }}</th><th>{{ __('t_ingame.hall_of_fame.deployed') }}</th></tr></thead>
                                        <tbody>
                                            @foreach ($attacker_units_start as $unit)
                                                <tr><td>{{ $unit['name'] }}</td><td>{{ number_format($unit['amount']) }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </div>
                            <div class="bborder" style="padding:10px;">
                                <h3 style="margin-bottom:6px;color:#9ad1ff;">
                                    {{ __('t_ingame.hall_of_fame.defender') }}:
                                    @if (!empty($defender_id))
                                        <a class="txt_link" href="{{ route('profile.show', ['userId' => $defender_id]) }}">{{ $defender_name }}</a>
                                    @else
                                        {{ $defender_name }}
                                    @endif
                                </h3>
                                <p style="font-size:11px;color:#9ab;margin-bottom:8px;">{{ __('t_ingame.hall_of_fame.losses') }}: <strong>{{ number_format($defender_loss) }}</strong></p>
                                @if (empty($defender_units_start))
                                    <p style="font-size:11px;color:#8fb3d1;">—</p>
                                @else
                                    <table class="members" style="width:100%;">
                                        <thead><tr><th>{{ __('t_ingame.hall_of_fame.unit') }}</th><th>{{ __('t_ingame.hall_of_fame.deployed') }}</th></tr></thead>
                                        <tbody>
                                            @foreach ($defender_units_start as $unit)
                                                <tr><td>{{ $unit['name'] }}</td><td>{{ number_format($unit['amount']) }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
