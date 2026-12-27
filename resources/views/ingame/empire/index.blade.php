@extends('ingame.layouts.main')

@section('content')
    <div id="empirecomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-empire-header" style="background-image:url(/img/iron-armada/banners/empire.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.empire.title') }} ({{ $totals['planets'] }}/{{ $max_planets }})</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.empire.title') }}</h2>
                    </div>
                    <div class="content" style="padding:12px;">
                        @php
                            $formatShort = static function (int $value): string {
                                if ($value >= 1000000000) {
                                    return number_format($value / 1000000000, 2) . 'B';
                                }
                                if ($value >= 1000000) {
                                    return number_format($value / 1000000, 2) . 'M';
                                }
                                if ($value >= 1000) {
                                    return number_format($value / 1000, 1) . 'K';
                                }

                                return number_format($value);
                            };
                        @endphp
                        <div class="ia-empire-hub-bar">
                            <div class="ia-empire-hub-info">
                                <span class="ia-empire-current-pill">{{ __('t_ingame.empire.consolidate_hub_label') }}</span>
                                <strong>{{ $current_world['name'] }}</strong>
                                <span class="ia-empire-hub-coords">[{{ $current_world['coords'] }}]@if (!empty($current_world['is_moon'])) ({{ __('t_ingame.empire.moon_tag') }})@endif</span>
                                @if (($consolidation_totals['total_resources'] ?? 0) > 0)
                                    <span class="ia-empire-hub-meta">
                                        {{ __('t_ingame.empire.consolidate_hub_meta', [
                                            'total' => $formatShort((int)$consolidation_totals['total_resources']),
                                            'lc' => number_format((int)$consolidation_totals['lc_needed']),
                                            'fuel' => $formatShort((int)$consolidation_totals['fuel']),
                                        ]) }}
                                    </span>
                                @endif
                            </div>
                            <div class="ia-empire-hub-links">
                                <a href="{{ route('fleet.calculator.index', ['tab' => 'consolidate']) }}" class="btn_blue" style="padding:4px 10px;font-size:11px;text-decoration:none;">
                                    {{ __('t_ingame.fleet_calc.consolidate_btn') }}
                                </a>
                                <a href="{{ route('fleet.calculator.index') }}" class="btn_blue" style="padding:4px 10px;font-size:11px;text-decoration:none;">
                                    {{ __('t_ingame.fleet_calc.short_btn') }}
                                </a>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-bottom:14px;">
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.empire.total_stored') }}</div>
                                <div style="font-size:12px;margin-top:4px;">
                                    M: <strong>{{ number_format($totals['metal']) }}</strong><br>
                                    C: <strong>{{ number_format($totals['crystal']) }}</strong><br>
                                    D: <strong>{{ number_format($totals['deuterium']) }}</strong>
                                </div>
                            </div>
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.empire.hourly_production') }}</div>
                                <div style="font-size:12px;margin-top:4px;color:#8be38b;">
                                    +{{ number_format($totals['metal_per_hour']) }} M/h<br>
                                    +{{ number_format($totals['crystal_per_hour']) }} C/h<br>
                                    +{{ number_format($totals['deuterium_per_hour']) }} D/h
                                </div>
                            </div>
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.empire.daily_production') }}</div>
                                <div style="font-size:12px;margin-top:4px;color:#f5b942;">
                                    +{{ number_format($totals['metal_per_hour'] * 24) }} M/d<br>
                                    +{{ number_format($totals['crystal_per_hour'] * 24) }} C/d<br>
                                    +{{ number_format($totals['deuterium_per_hour'] * 24) }} D/d
                                </div>
                            </div>
                            <div class="box_highlight" style="padding:10px;">
                                <div style="color:#8fb3d1;font-size:11px;">{{ __('t_ingame.empire.forces_summary') }}</div>
                                <div style="font-size:12px;margin-top:4px;">
                                    {{ __('t_ingame.empire.colonies') }}: <strong>{{ $totals['planets'] }}/{{ $max_planets }}</strong> ({{ $totals['moons'] }} {{ __('t_ingame.empire.moons') }})<br>
                                    {{ __('t_ingame.empire.ships') }}: <strong>{{ number_format($totals['ships']) }}</strong><br>
                                    {{ __('t_ingame.empire.defense') }}: <strong>{{ number_format($totals['defense']) }}</strong>
                                </div>
                            </div>
                        </div>

                        <div style="overflow-x:auto;">
                            <table class="members bborder ia-empire-table" style="width:100%;font-size:11px;">
                                <thead>
                                    <tr>
                                        <th>{{ __('t_ingame.empire.col_world') }}</th>
                                        <th>{{ __('t_ingame.empire.col_fields') }}</th>
                                        <th>{{ __('t_ingame.fleet.metal') }}</th>
                                        <th>{{ __('t_ingame.fleet.crystal') }}</th>
                                        <th>{{ __('t_ingame.fleet.deuterium') }}</th>
                                        <th>{{ __('t_ingame.empire.col_energy') }}</th>
                                        <th>{{ __('t_ingame.empire.col_mines') }}</th>
                                        <th>{{ __('t_ingame.empire.col_facilities') }}</th>
                                        <th>{{ __('t_ingame.empire.col_forces') }}</th>
                                        <th>{{ __('t_ingame.empire.col_transport') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($worlds as $world)
                                        <tr class="{{ !empty($world['is_current']) ? 'ia-empire-row-current' : '' }}" data-empire-world-id="{{ $world['id'] }}">
                                            <td style="white-space:nowrap;">
                                                <a class="txt_link" href="{{ route('overview.index', ['cp' => $world['id']]) }}">
                                                    <strong>{{ $world['name'] }}</strong>
                                                </a>
                                                @if ($world['is_moon'])
                                                    <span style="color:#9ad1ff;">({{ __('t_ingame.empire.moon_tag') }})</span>
                                                @endif
                                                @if (!empty($world['is_current']))
                                                    <span class="ia-empire-current-pill">{{ __('t_ingame.empire.current_tag') }}</span>
                                                @endif
                                                <div style="color:#8fb3d1;font-size:10px;">[{{ $world['coords'] }}]</div>
                                            </td>
                                            <td>{{ $world['fields_used'] }}/{{ $world['fields_max'] }}</td>
                                            <td>
                                                {{ number_format($world['metal']) }}
                                                @if (!$world['is_moon'])
                                                    <div style="color:#8be38b;font-size:10px;">+{{ number_format($world['metal_per_hour']) }}/h</div>
                                                @endif
                                            </td>
                                            <td>
                                                {{ number_format($world['crystal']) }}
                                                @if (!$world['is_moon'])
                                                    <div style="color:#8be38b;font-size:10px;">+{{ number_format($world['crystal_per_hour']) }}/h</div>
                                                @endif
                                            </td>
                                            <td>
                                                {{ number_format($world['deuterium']) }}
                                                @if (!$world['is_moon'])
                                                    <div style="color:#8be38b;font-size:10px;">+{{ number_format($world['deuterium_per_hour']) }}/h</div>
                                                @endif
                                            </td>
                                            <td style="color:{{ $world['energy_balance'] < 0 ? '#ff6b6b' : '#8be38b' }};">
                                                {{ number_format($world['energy_balance']) }}
                                                <div style="color:#8fb3d1;font-size:10px;">/{{ number_format($world['energy_max']) }}</div>
                                            </td>
                                            <td style="white-space:nowrap;">
                                                @if ($world['is_moon'])
                                                    —
                                                @else
                                                    M{{ $world['metal_mine'] }} / C{{ $world['crystal_mine'] }} / D{{ $world['deut_synth'] }}
                                                    <div style="color:#8fb3d1;font-size:10px;">S{{ $world['solar_plant'] }} / F{{ $world['fusion_plant'] }}</div>
                                                @endif
                                            </td>
                                            <td style="white-space:nowrap;">
                                                R{{ $world['robot_factory'] }} / SY{{ $world['shipyard'] }}
                                                @if (!$world['is_moon'])
                                                    <div style="color:#8fb3d1;font-size:10px;">Lab{{ $world['research_lab'] }} / N{{ $world['nanite_factory'] }}</div>
                                                @endif
                                            </td>
                                            <td style="white-space:nowrap;">
                                                {{ number_format($world['ships']) }} {{ __('t_ingame.empire.ships_short') }}
                                                <div style="color:#8fb3d1;font-size:10px;">{{ number_format($world['defense']) }} {{ __('t_ingame.empire.defense_short') }}</div>
                                            </td>
                                            <td class="ia-empire-transport-cell">
                                                <div class="ia-empire-actions">
                                                    @if (!empty($world['is_current']))
                                                        <a href="{{ $world['send_transport_url'] }}" class="ia-empire-act-btn is-send">
                                                            {{ __('t_ingame.empire.btn_open_fleet') }}
                                                        </a>
                                                    @else
                                                        @if (!empty($world['consolidate_url']))
                                                            <a href="{{ $world['consolidate_url'] }}"
                                                               class="ia-empire-act-btn is-consolidate"
                                                               title="{{ __('t_ingame.empire.btn_consolidate_title', [
                                                                   'origin' => $world['name'],
                                                                   'dest' => $current_world['name'],
                                                                   'time' => $world['consolidate_duration'],
                                                                   'fuel' => number_format($world['consolidate_fuel']),
                                                               ]) }}">
                                                                {{ __('t_ingame.empire.btn_consolidate_current') }}
                                                            </a>
                                                        @elseif (($world['consolidate_total_resources'] ?? 0) > 0)
                                                            <span class="ia-empire-no-cargo">
                                                                {{ __('t_ingame.empire.cargo_none_stationed', ['lc' => number_format($world['consolidate_lc_needed'])]) }}
                                                            </span>
                                                        @else
                                                            <span class="ia-empire-no-cargo">{{ __('t_ingame.empire.cargo_empty_world') }}</span>
                                                        @endif
                                                        <a href="{{ $world['send_transport_url'] }}"
                                                           class="ia-empire-act-btn is-send"
                                                           title="{{ __('t_ingame.empire.btn_send_transports_title', [
                                                               'origin' => $current_world['name'],
                                                               'dest' => $world['name'],
                                                           ]) }}">
                                                            {{ __('t_ingame.empire.btn_send_transports') }}
                                                        </a>
                                                    @endif
                                                </div>
                                                <div class="ia-empire-cargo-meta">
                                                    <span>{{ number_format($world['lc_available']) }} {{ __('t_ingame.empire.lc_short') }} / {{ number_format($world['sc_available']) }} {{ __('t_ingame.empire.sc_short') }}</span>
                                                    @if (empty($world['is_current']) && !empty($world['consolidate_url']))
                                                        @if (!empty($world['consolidate_can_haul_all']))
                                                            <span class="ia-empire-cargo-pill is-ok">{{ __('t_ingame.empire.cargo_hauls_all', ['time' => $world['consolidate_duration']]) }}</span>
                                                        @else
                                                            <span class="ia-empire-cargo-pill is-warn">{{ __('t_ingame.empire.cargo_partial', ['lc' => number_format($world['consolidate_lc_needed'])]) }}</span>
                                                        @endif
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
