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
                        <div style="display:flex;justify-content:flex-end;gap:8px;margin-bottom:10px;flex-wrap:wrap;">
                            <a href="{{ route('fleet.calculator.index', ['tab' => 'consolidate']) }}" class="btn_blue" style="padding:4px 10px;font-size:11px;text-decoration:none;">
                                {{ __('t_ingame.fleet_calc.consolidate_btn') }}
                            </a>
                            <a href="{{ route('fleet.calculator.index') }}" class="btn_blue" style="padding:4px 10px;font-size:11px;text-decoration:none;">
                                {{ __('t_ingame.fleet_calc.short_btn') }}
                            </a>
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
                            <table class="members bborder" style="width:100%;font-size:11px;">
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
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($worlds as $world)
                                        <tr>
                                            <td style="white-space:nowrap;">
                                                <a class="txt_link" href="{{ route('overview.index', ['cp' => $world['id']]) }}">
                                                    <strong>{{ $world['name'] }}</strong>
                                                </a>
                                                @if ($world['is_moon'])
                                                    <span style="color:#9ad1ff;">({{ __('t_ingame.empire.moon_tag') }})</span>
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
