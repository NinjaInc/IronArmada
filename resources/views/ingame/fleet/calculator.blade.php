@extends('ingame.layouts.main')

@section('content')
    <div id="fleetcalccomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-fleet-calc" style="background-image:url(/img/iron-armada/banners/fleet.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.fleet_calc.title') }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.fleet_calc.title') }}</h2>
                    </div>
                    <div class="content ia-fc-wrap">
                        {{-- Tech & Universe Speed Bar --}}
                        <div class="ia-fc-meta-bar">
                            <span>{{ __('t_ingame.fleet_calc.drive_techs') }}:
                                <strong>{{ __('t_ingame.fleet_calc.comb_short') }} {{ $context['techs']['combustion_drive'] }}</strong> /
                                <strong>{{ __('t_ingame.fleet_calc.imp_short') }} {{ $context['techs']['impulse_drive'] }}</strong> /
                                <strong>{{ __('t_ingame.fleet_calc.hyp_short') }} {{ $context['techs']['hyperspace_drive'] }}</strong>
                                &middot; {{ __('t_ingame.fleet_calc.hyp_tech_short') }} <strong>{{ $context['techs']['hyperspace_technology'] }}</strong>
                            </span>
                            <span>
                                {{ __('t_ingame.fleet_calc.universe_speeds') }}:
                                <strong>{{ $context['universe_speeds']['peaceful'] }}x</strong> {{ __('t_ingame.fleet_calc.peaceful') }} /
                                <strong>{{ $context['universe_speeds']['war'] }}x</strong> {{ __('t_ingame.fleet_calc.war') }} /
                                <strong>{{ $context['universe_speeds']['holding'] }}x</strong> {{ __('t_ingame.fleet_calc.holding') }}
                            </span>
                            <a href="{{ route('fleet.index') }}" class="btn_blue ia-fc-back-btn">&larr; {{ __('t_ingame.fleet_calc.back_to_fleet') }}</a>
                        </div>

                        {{-- 3-Tab Switcher --}}
                        <div class="ia-fc-tabs">
                            <button type="button" class="ia-fc-tab {{ $initialTab === 'flight' ? 'is-active' : '' }}" data-tab="flight">
                                {{ __('t_ingame.fleet_calc.tab_flight') }}
                            </button>
                            <button type="button" class="ia-fc-tab {{ $initialTab === 'transport' ? 'is-active' : '' }}" data-tab="transport">
                                {{ __('t_ingame.fleet_calc.tab_transport') }}
                            </button>
                            <button type="button" class="ia-fc-tab {{ $initialTab === 'consolidate' ? 'is-active' : '' }}" data-tab="consolidate">
                                {{ __('t_ingame.fleet_calc.tab_consolidate') }}
                            </button>
                        </div>

                        <div id="iaFcError" class="alert alert-danger" style="display:none;margin-bottom:10px;"></div>

                        {{-- =================================================================
                             TAB 1: FLIGHT TIME & FUEL MATRIX
                        ================================================================== --}}
                        <div id="iaFcPanelFlight" class="ia-fc-panel" style="{{ $initialTab === 'flight' ? '' : 'display:none;' }}">
                            <div class="ia-admin-card" style="margin-bottom:12px;">
                                <h3>{{ __('t_ingame.fleet_calc.flight_setup') }}</h3>
                                <div class="ia-fc-form-grid">
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.origin') }}</span>
                                        <select id="fcOrigin">
                                            @foreach ($context['planets'] as $p)
                                                <option value="{{ $p['id'] }}" {{ $p['is_current'] ? 'selected' : '' }}>
                                                    {{ $p['name'] }} [{{ $p['coords'] }}]@if ($p['is_moon']) (M)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.mission') }}</span>
                                        <select id="fcMission">
                                            <option value="1" {{ $prefill['mission'] === 1 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_attack') }}</option>
                                            <option value="3" {{ $prefill['mission'] === 3 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_transport') }}</option>
                                            <option value="4" {{ $prefill['mission'] === 4 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_deployment') }}</option>
                                            <option value="6" {{ $prefill['mission'] === 6 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_espionage') }}</option>
                                            <option value="8" {{ $prefill['mission'] === 8 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_recycle') }}</option>
                                            <option value="15" {{ $prefill['mission'] === 15 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_expedition') }}</option>
                                            <option value="5" {{ $prefill['mission'] === 5 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_acs_defend') }}</option>
                                            <option value="7" {{ $prefill['mission'] === 7 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_colonise') }}</option>
                                            <option value="9" {{ $prefill['mission'] === 9 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.mission_moon_destruction') }}</option>
                                        </select>
                                    </label>
                                    <div class="ia-fc-coords-field">
                                        <span>{{ __('t_ingame.fleet_calc.target_coords') }}</span>
                                        <div class="ia-fc-coords-inputs">
                                            <input type="number" id="fcGalaxy" class="textInput" min="1" max="{{ $context['max_galaxies'] }}" value="{{ $prefill['galaxy'] }}">
                                            <span>:</span>
                                            <input type="number" id="fcSystem" class="textInput" min="1" max="499" value="{{ $prefill['system'] }}">
                                            <span>:</span>
                                            <input type="number" id="fcPosition" class="textInput" min="1" max="16" value="{{ $prefill['position'] }}">
                                            <select id="fcTargetType">
                                                <option value="1" {{ $prefill['type'] === 1 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.type_planet') }}</option>
                                                <option value="3" {{ $prefill['type'] === 3 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.type_moon') }}</option>
                                                <option value="2" {{ $prefill['type'] === 2 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.type_debris') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.quick_target') }}</span>
                                        <select id="fcQuickTarget">
                                            <option value="">— {{ __('t_ingame.fleet_calc.custom_coords') }} —</option>
                                            @foreach ($context['planets'] as $p)
                                                <option value="{{ $p['galaxy'] }}:{{ $p['system'] }}:{{ $p['position'] }}:{{ $p['type'] }}">
                                                    {{ $p['name'] }} [{{ $p['coords'] }}]@if ($p['is_moon']) (M)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.holding_hours') }}</span>
                                        <input type="number" id="fcHolding" class="textInput" min="0" max="32" value="0">
                                    </label>
                                </div>

                                <div class="ia-fc-ships-toolbar">
                                    <strong>{{ __('t_ingame.fleet_calc.fleet_composition') }}</strong>
                                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                        <button type="button" id="fcLoadStationedBtn" class="btn_blue">{{ __('t_ingame.fleet_calc.load_stationed') }}</button>
                                        <button type="button" id="fcClearShipsBtn" class="btn_blue">{{ __('t_ingame.fleet_calc.clear_ships') }}</button>
                                        <button type="button" id="fcCalculateBtn" class="btn_blue ia-sim-run-btn">{{ __('t_ingame.fleet_calc.calculate_btn') }}</button>
                                    </div>
                                </div>

                                <div class="ia-fc-ships-grid">
                                    @foreach ($context['ships'] as $ship)
                                        <div class="ia-fc-ship-tile">
                                            <img src="/img/iron-armada/obj/{{ $ship['class_name'] }}.webp" alt="{{ $ship['title'] }}">
                                            <div class="ia-fc-ship-info">
                                                <div class="ia-fc-ship-name" title="{{ $ship['title'] }}">{{ $ship['title'] }}</div>
                                                <div class="ia-fc-ship-sub">{{ number_format($ship['speed']) }} spd &middot; {{ number_format($ship['cargo']) }} cap</div>
                                            </div>
                                            <input type="number" min="0" value="{{ $ship['machine_name'] === 'large_cargo' ? max(1, $ship['current_amount']) : 0 }}"
                                                   class="textInput ia-fc-ship-input js-fc-ship"
                                                   data-ship="{{ $ship['machine_name'] }}">
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div id="fcResultsCard" class="ia-admin-card" style="display:none;">
                                <div class="ia-fc-result-head">
                                    <h3 style="margin:0;border:0;padding:0;">{{ __('t_ingame.fleet_calc.speed_matrix_title') }}</h3>
                                    <a id="fcDispatchLink" href="{{ route('fleet.index') }}" class="btn_blue">{{ __('t_ingame.fleet_calc.open_dispatch') }}</a>
                                </div>
                                <div id="fcSummaryCards" class="ia-sim-cards" style="margin:10px 0;"></div>
                                <div style="overflow-x:auto;">
                                    <table class="members bborder ia-fc-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('t_ingame.fleet_calc.col_speed') }}</th>
                                                <th>{{ __('t_ingame.fleet_calc.col_duration') }}</th>
                                                <th>{{ __('t_ingame.fleet_calc.col_round_trip') }}</th>
                                                <th>{{ __('t_ingame.fleet_calc.col_arrival_utc') }}</th>
                                                <th>{{ __('t_ingame.fleet_calc.col_return_utc') }}</th>
                                                <th style="text-align:right;">{{ __('t_ingame.fleet_calc.col_fuel') }}</th>
                                                <th style="text-align:right;">{{ __('t_ingame.fleet_calc.col_action') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody id="fcMatrixBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        {{-- =================================================================
                             TAB 2: CARGO & TRANSPORT PLANNER
                        ================================================================== --}}
                        <div id="iaFcPanelTransport" class="ia-fc-panel" style="{{ $initialTab === 'transport' ? '' : 'display:none;' }}">
                            <div class="ia-admin-card" style="margin-bottom:12px;">
                                <h3>{{ __('t_ingame.fleet_calc.transport_setup') }}</h3>
                                <div class="ia-fc-form-grid">
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.origin') }}</span>
                                        <select id="tpOrigin">
                                            @foreach ($context['planets'] as $p)
                                                <option value="{{ $p['id'] }}" {{ $p['is_current'] ? 'selected' : '' }}>
                                                    {{ $p['name'] }} [{{ $p['coords'] }}]@if ($p['is_moon']) (M)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.quick_target') }}</span>
                                        <select id="tpQuickTarget">
                                            <option value="">— {{ __('t_ingame.fleet_calc.custom_coords') }} —</option>
                                            @foreach ($context['planets'] as $p)
                                                <option value="{{ $p['galaxy'] }}:{{ $p['system'] }}:{{ $p['position'] }}:{{ $p['type'] }}">
                                                    {{ $p['name'] }} [{{ $p['coords'] }}]@if ($p['is_moon']) (M)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <div class="ia-fc-coords-field">
                                        <span>{{ __('t_ingame.fleet_calc.target_coords') }}</span>
                                        <div class="ia-fc-coords-inputs">
                                            <input type="number" id="tpGalaxy" class="textInput" min="1" max="{{ $context['max_galaxies'] }}" value="{{ $prefill['galaxy'] }}">
                                            <span>:</span>
                                            <input type="number" id="tpSystem" class="textInput" min="1" max="499" value="{{ $prefill['system'] }}">
                                            <span>:</span>
                                            <input type="number" id="tpPosition" class="textInput" min="1" max="16" value="{{ $prefill['position'] }}">
                                            <select id="tpTargetType">
                                                <option value="1" {{ $prefill['type'] !== 3 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.type_planet') }}</option>
                                                <option value="3" {{ $prefill['type'] === 3 ? 'selected' : '' }}>{{ __('t_ingame.fleet_calc.type_moon') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.mission') }}</span>
                                        <select id="tpMission">
                                            <option value="3" selected>{{ __('t_ingame.fleet_calc.mission_transport') }}</option>
                                            <option value="4">{{ __('t_ingame.fleet_calc.mission_deployment') }}</option>
                                        </select>
                                    </label>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.col_speed') }}</span>
                                        <select id="tpSpeed">
                                            @for ($pct = 100; $pct >= $context['speed_increment']; $pct -= $context['speed_increment'])
                                                <option value="{{ $pct }}">{{ $pct }}%</option>
                                            @endfor
                                        </select>
                                    </label>
                                </div>

                                <div class="ia-fc-res-inputs">
                                    <label>
                                        <span><img src="/img/iron-armada/ui/res_metal.webp" alt="Metal"> {{ __('t_merchant.metal') }}</span>
                                        <input type="number" id="tpMetal" class="textInput" min="0" value="50000">
                                    </label>
                                    <label>
                                        <span><img src="/img/iron-armada/ui/res_crystal.webp" alt="Crystal"> {{ __('t_merchant.crystal') }}</span>
                                        <input type="number" id="tpCrystal" class="textInput" min="0" value="25000">
                                    </label>
                                    <label>
                                        <span><img src="/img/iron-armada/ui/res_deuterium.webp" alt="Deuterium"> {{ __('t_merchant.deuterium') }}</span>
                                        <input type="number" id="tpDeuterium" class="textInput" min="0" value="10000">
                                    </label>
                                </div>

                                <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;margin-top:10px;">
                                    <button type="button" id="tpLoadPlanetResBtn" class="btn_blue">{{ __('t_ingame.fleet_calc.load_planet_resources') }}</button>
                                    <button type="button" id="tpCalculateBtn" class="btn_blue ia-sim-run-btn">{{ __('t_ingame.fleet_calc.calc_transport_btn') }}</button>
                                </div>
                            </div>

                            <div id="tpResultsCard" class="ia-admin-card" style="display:none;">
                                <h3>{{ __('t_ingame.fleet_calc.transport_results_title') }}</h3>
                                <div id="tpResultsBody" class="ia-fc-transport-grid"></div>
                            </div>
                        </div>

                        {{-- =================================================================
                             TAB 3: EMPIRE RESOURCE CONSOLIDATOR
                        ================================================================== --}}
                        <div id="iaFcPanelConsolidate" class="ia-fc-panel" style="{{ $initialTab === 'consolidate' ? '' : 'display:none;' }}">
                            <div class="ia-admin-card" style="margin-bottom:12px;">
                                <h3>{{ __('t_ingame.fleet_calc.consolidate_title') }}</h3>
                                <p class="ia-admin-muted" style="margin:0 0 10px;">{{ __('t_ingame.fleet_calc.consolidate_desc') }}</p>
                                <div class="ia-fc-consolidate-bar">
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.destination') }}</span>
                                        <select id="coDest">
                                            @foreach ($context['planets'] as $p)
                                                <option value="{{ $p['id'] }}" {{ $p['id'] === $consolidation['destination']['id'] ? 'selected' : '' }}>
                                                    {{ $p['name'] }} [{{ $p['coords'] }}]@if ($p['is_moon']) (M)@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        <span>{{ __('t_ingame.fleet_calc.reserve_deut') }}</span>
                                        <input type="number" id="coReserveDeut" class="textInput" min="0" value="0">
                                    </label>
                                    <button type="button" id="coRefreshBtn" class="btn_blue ia-sim-run-btn">{{ __('t_ingame.fleet_calc.refresh_plan') }}</button>
                                </div>
                            </div>

                            <div class="ia-admin-card">
                                <div id="coTotalsBar" class="ia-sim-cards" style="margin-bottom:10px;">
                                    <div class="ia-sim-card">
                                        <div class="ia-sim-card-label">{{ __('t_ingame.fleet_calc.total_haul') }}</div>
                                        <div class="ia-sim-card-val" style="color:#f5b942;">{{ number_format($consolidation['totals']['total_resources']) }}</div>
                                        <div class="ia-sim-card-sub">M {{ number_format($consolidation['totals']['metal']) }} / C {{ number_format($consolidation['totals']['crystal']) }} / D {{ number_format($consolidation['totals']['deuterium']) }}</div>
                                    </div>
                                    <div class="ia-sim-card">
                                        <div class="ia-sim-card-label">{{ __('t_ingame.fleet_calc.lc_needed') }}</div>
                                        <div class="ia-sim-card-val">{{ number_format($consolidation['totals']['lc_needed']) }}</div>
                                        <div class="ia-sim-card-sub">{{ number_format($consolidation['lc_capacity']) }} cap/ship</div>
                                    </div>
                                    <div class="ia-sim-card">
                                        <div class="ia-sim-card-label">{{ __('t_ingame.fleet_calc.sc_needed') }}</div>
                                        <div class="ia-sim-card-val">{{ number_format($consolidation['totals']['sc_needed']) }}</div>
                                        <div class="ia-sim-card-sub">{{ number_format($consolidation['sc_capacity']) }} cap/ship</div>
                                    </div>
                                    <div class="ia-sim-card">
                                        <div class="ia-sim-card-label">{{ __('t_ingame.fleet_calc.col_fuel') }}</div>
                                        <div class="ia-sim-card-val" style="color:#7cc4ff;">{{ number_format($consolidation['totals']['fuel']) }}</div>
                                        <div class="ia-sim-card-sub">{{ __('t_merchant.deuterium') }}</div>
                                    </div>
                                </div>

                                <div style="overflow-x:auto;">
                                    <table class="members bborder ia-fc-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('t_ingame.fleet_calc.col_source') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.metal') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.crystal') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.deuterium') }}</th>
                                                <th style="text-align:right;">{{ __('t_ingame.fleet_calc.col_cargos') }}</th>
                                                <th>{{ __('t_ingame.fleet_calc.col_duration') }}</th>
                                                <th style="text-align:right;">{{ __('t_ingame.fleet_calc.col_fuel') }}</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="coTableBody">
                                            @forelse ($consolidation['rows'] as $row)
                                                <tr>
                                                    <td><strong>{{ $row['name'] }}</strong> <span class="ia-admin-muted">[{{ $row['coords'] }}]@if ($row['is_moon']) (M)@endif</span></td>
                                                    <td style="text-align:right;">{{ number_format($row['metal']) }}</td>
                                                    <td style="text-align:right;">{{ number_format($row['crystal']) }}</td>
                                                    <td style="text-align:right;">{{ number_format($row['deuterium']) }}</td>
                                                    <td style="text-align:right;">
                                                        <span class="ia-status-pill {{ $row['can_haul_all'] ? 'is-ok' : 'is-warn' }}">
                                                            LC {{ $row['lc_available'] }}/{{ $row['lc_needed'] }} &middot; SC {{ $row['sc_available'] }}/{{ $row['sc_needed'] }}
                                                        </span>
                                                    </td>
                                                    <td>{{ $row['duration_formatted'] }}</td>
                                                    <td style="text-align:right;">{{ number_format($row['fuel']) }}</td>
                                                    <td style="text-align:right;">
                                                        @if ($row['dispatch_url'])
                                                            <a href="{{ $row['dispatch_url'] }}" class="btn_blue ia-fc-launch-btn">{{ __('t_ingame.fleet_calc.launch_transport') }}</a>
                                                        @else
                                                            <span class="ia-admin-muted">{{ __('t_ingame.fleet_calc.no_cargos') }}</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="8" style="text-align:center;padding:16px;color:#8fb3d1;">
                                                        {{ __('t_ingame.fleet_calc.single_planet_note') }}
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        (function() {
            const csrf = @json(csrf_token());
            const planets = @json($context['planets']);
            const planetsById = {};
            planets.forEach(function(p) { planetsById[String(p.id)] = p; });

            const loca = {
                distance: @json(__('t_ingame.fleet_calc.distance')),
                slowest: @json(__('t_ingame.fleet_calc.slowest_ship')),
                cargoCap: @json(__('t_ingame.fleet_calc.cargo_capacity')),
                fleetSpeed: @json(__('t_ingame.fleet_calc.fleet_speed_mult')),
                lcOnly: @json(__('t_ingame.fleet_calc.option_lc_only')),
                scOnly: @json(__('t_ingame.fleet_calc.option_sc_only')),
                availMix: @json(__('t_ingame.fleet_calc.option_available_mix')),
                needed: @json(__('t_ingame.fleet_calc.needed')),
                available: @json(__('t_ingame.fleet_calc.available')),
                duration: @json(__('t_ingame.fleet_calc.col_duration')),
                fuel: @json(__('t_ingame.fleet_calc.col_fuel')),
                shortfall: @json(__('t_ingame.fleet_calc.shortfall')),
                launch: @json(__('t_ingame.fleet_calc.launch_transport')),
                launchShort: @json(__('t_ingame.fleet_calc.launch_short')),
                noCargos: @json(__('t_ingame.fleet_calc.no_cargos')),
                singlePlanet: @json(__('t_ingame.fleet_calc.single_planet_note')),
                ready: @json(__('t_ingame.fleet_calc.ready_badge')),
                insufficient: @json(__('t_ingame.fleet_calc.short_badge')),
                fuelWarning: @json(__('t_ingame.fleet_calc.fuel_exceeds_cargo')),
                totalHaul: @json(__('t_ingame.fleet_calc.total_haul')),
                lcNeeded: @json(__('t_ingame.fleet_calc.lc_needed')),
                scNeeded: @json(__('t_ingame.fleet_calc.sc_needed')),
                deuterium: @json(__('t_merchant.deuterium')),
            };

            function showError(msg) {
                const el = document.getElementById('iaFcError');
                if (!el) return;
                if (!msg) { el.style.display = 'none'; el.textContent = ''; return; }
                el.textContent = msg;
                el.style.display = 'block';
            }

            function fmt(n) { return Number(n || 0).toLocaleString(); }

            function esc(str) {
                return String(str || '').replace(/[&<>"']/g, function(c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }

            // Tab switching
            document.querySelectorAll('.ia-fc-tab').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    showError('');
                    const tab = btn.getAttribute('data-tab');
                    document.querySelectorAll('.ia-fc-tab').forEach(function(b) { b.classList.remove('is-active'); });
                    btn.classList.add('is-active');
                    document.getElementById('iaFcPanelFlight').style.display = tab === 'flight' ? '' : 'none';
                    document.getElementById('iaFcPanelTransport').style.display = tab === 'transport' ? '' : 'none';
                    document.getElementById('iaFcPanelConsolidate').style.display = tab === 'consolidate' ? '' : 'none';
                });
            });

            // Quick target dropdowns
            function bindQuickTarget(selectId, gId, sId, pId, tId) {
                const sel = document.getElementById(selectId);
                if (!sel) return;
                sel.addEventListener('change', function() {
                    if (!sel.value) return;
                    const parts = sel.value.split(':');
                    document.getElementById(gId).value = parts[0];
                    document.getElementById(sId).value = parts[1];
                    document.getElementById(pId).value = parts[2];
                    if (tId && parts[3]) document.getElementById(tId).value = parts[3];
                });
            }
            bindQuickTarget('fcQuickTarget', 'fcGalaxy', 'fcSystem', 'fcPosition', 'fcTargetType');
            bindQuickTarget('tpQuickTarget', 'tpGalaxy', 'tpSystem', 'tpPosition', 'tpTargetType');

            // Load stationed fleet into Tab 1 inputs
            document.getElementById('fcLoadStationedBtn').addEventListener('click', function() {
                const origin = planetsById[document.getElementById('fcOrigin').value];
                if (!origin) return;
                document.querySelectorAll('.js-fc-ship').forEach(function(inp) {
                    const key = inp.getAttribute('data-ship');
                    inp.value = origin.stationed[key] || 0;
                });
            });

            document.getElementById('fcClearShipsBtn').addEventListener('click', function() {
                document.querySelectorAll('.js-fc-ship').forEach(function(inp) { inp.value = 0; });
            });

            // Calculate Flight Matrix
            function runFlightCalc() {
                showError('');
                const ships = {};
                document.querySelectorAll('.js-fc-ship').forEach(function(inp) {
                    const v = parseInt(inp.value, 10) || 0;
                    if (v > 0) ships[inp.getAttribute('data-ship')] = v;
                });

                fetch(@json(route('fleet.calculator.flight')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        origin_planet_id: parseInt(document.getElementById('fcOrigin').value, 10) || 0,
                        galaxy: parseInt(document.getElementById('fcGalaxy').value, 10) || 1,
                        system: parseInt(document.getElementById('fcSystem').value, 10) || 1,
                        position: parseInt(document.getElementById('fcPosition').value, 10) || 1,
                        target_type: parseInt(document.getElementById('fcTargetType').value, 10) || 1,
                        mission_type: parseInt(document.getElementById('fcMission').value, 10) || 3,
                        holding_hours: parseInt(document.getElementById('fcHolding').value, 10) || 0,
                        ships: ships
                    })
                })
                .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
                .then(function(res) {
                    if (!res.ok || res.d.status !== 'success') {
                        showError(res.d.message || 'Calculation failed');
                        return;
                    }
                    const r = res.d.result;
                    document.getElementById('fcResultsCard').style.display = '';
                    document.getElementById('fcDispatchLink').setAttribute('href', r.dispatch_url);
                    document.getElementById('fcSummaryCards').innerHTML =
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.distance) + '</div><div class="ia-sim-card-val">' + fmt(r.distance) + '</div><div class="ia-sim-card-sub">' + esc(r.origin.coords) + ' &rarr; ' + esc(r.target_coords) + '</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.slowest) + '</div><div class="ia-sim-card-val">' + fmt(r.slowest_speed) + '</div><div class="ia-sim-card-sub">' + esc(r.slowest_ship) + '</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.cargoCap) + '</div><div class="ia-sim-card-val" style="color:#8be38b;">' + fmt(r.total_cargo_capacity) + '</div><div class="ia-sim-card-sub">' + fmt(r.total_ships) + ' ships</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.fleetSpeed) + '</div><div class="ia-sim-card-val" style="color:#f5b942;">' + esc(r.fleet_speed_multiplier) + 'x</div><div class="ia-sim-card-sub">' + esc(r.mission_label) + '</div></div>';

                    let rowsHtml = '';
                    r.rows.forEach(function(row) {
                        const fuelCls = row.fits_cargo ? '' : ' style="color:#ff9b85;font-weight:bold;" title="' + esc(loca.fuelWarning) + '"';
                        rowsHtml += '<tr>' +
                            '<td><strong>' + row.speed_percent + '%</strong></td>' +
                            '<td style="color:#f5b942;font-weight:bold;">' + esc(row.duration_formatted) + '</td>' +
                            '<td>' + esc(row.round_trip_formatted) + '</td>' +
                            '<td>' + esc(row.arrival_utc) + '</td>' +
                            '<td>' + (row.return_utc ? esc(row.return_utc) : '—') + '</td>' +
                            '<td style="text-align:right;"' + fuelCls + '>' + fmt(row.fuel) + '</td>' +
                            '<td style="text-align:right;"><a href="' + row.dispatch_url + '" class="btn_blue ia-fc-launch-btn">' + esc(loca.launchShort) + '</a></td>' +
                        '</tr>';
                    });
                    document.getElementById('fcMatrixBody').innerHTML = rowsHtml;
                })
                .catch(function() { showError('Network error'); });
            }
            document.getElementById('fcCalculateBtn').addEventListener('click', runFlightCalc);

            // Load origin planet stored resources into Tab 2
            document.getElementById('tpLoadPlanetResBtn').addEventListener('click', function() {
                const origin = planetsById[document.getElementById('tpOrigin').value];
                if (!origin) return;
                document.getElementById('tpMetal').value = origin.metal;
                document.getElementById('tpCrystal').value = origin.crystal;
                document.getElementById('tpDeuterium').value = origin.deuterium;
            });

            // Calculate Transport Plan
            document.getElementById('tpCalculateBtn').addEventListener('click', function() {
                showError('');
                fetch(@json(route('fleet.calculator.transport')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        origin_planet_id: parseInt(document.getElementById('tpOrigin').value, 10) || 0,
                        galaxy: parseInt(document.getElementById('tpGalaxy').value, 10) || 1,
                        system: parseInt(document.getElementById('tpSystem').value, 10) || 1,
                        position: parseInt(document.getElementById('tpPosition').value, 10) || 1,
                        target_type: parseInt(document.getElementById('tpTargetType').value, 10) || 1,
                        mission_type: parseInt(document.getElementById('tpMission').value, 10) || 3,
                        speed_percent: parseInt(document.getElementById('tpSpeed').value, 10) || 100,
                        metal: parseInt(document.getElementById('tpMetal').value, 10) || 0,
                        crystal: parseInt(document.getElementById('tpCrystal').value, 10) || 0,
                        deuterium: parseInt(document.getElementById('tpDeuterium').value, 10) || 0
                    })
                })
                .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
                .then(function(res) {
                    if (!res.ok || res.d.status !== 'success') {
                        showError(res.d.message || 'Calculation failed');
                        return;
                    }
                    const r = res.d.result;
                    document.getElementById('tpResultsCard').style.display = '';

                    function optionCard(title, img, badgeOk, countLine, subLine, dur, fuel, url) {
                        return '<div class="ia-fc-tp-card">' +
                            '<div class="ia-fc-tp-top"><img src="' + img + '" alt=""><div><strong>' + esc(title) + '</strong> <span class="ia-status-pill ' + (badgeOk ? 'is-ok' : 'is-warn') + '">' + esc(badgeOk ? loca.ready : loca.insufficient) + '</span><div class="ia-admin-muted">' + subLine + '</div></div></div>' +
                            '<div class="ia-fc-tp-stat">' + countLine + '</div>' +
                            '<div class="ia-fc-tp-meta">' + esc(loca.duration) + ': <strong>' + esc(dur) + '</strong> &middot; ' + esc(loca.fuel) + ': <strong>' + fmt(fuel) + '</strong></div>' +
                            (url ? '<a href="' + url + '" class="btn_blue ia-fc-launch-btn">' + esc(loca.launch) + '</a>' : '<span class="ia-admin-muted">' + esc(loca.noCargos) + '</span>') +
                        '</div>';
                    }

                    const lc = r.large_cargo;
                    const sc = r.small_cargo;
                    const mx = r.available_mix;
                    document.getElementById('tpResultsBody').innerHTML =
                        optionCard(loca.lcOnly, '/img/iron-armada/obj/transporterLarge.webp', lc.enough,
                            fmt(lc.needed) + ' LC (' + esc(loca.available) + ': ' + fmt(lc.available) + ')',
                            fmt(lc.unit_capacity) + ' cap/ship', lc.duration_formatted, lc.fuel, lc.dispatch_url) +
                        optionCard(loca.scOnly, '/img/iron-armada/obj/transporterSmall.webp', sc.enough,
                            fmt(sc.needed) + ' SC (' + esc(loca.available) + ': ' + fmt(sc.available) + ')',
                            fmt(sc.unit_capacity) + ' cap/ship', sc.duration_formatted, sc.fuel, sc.dispatch_url) +
                        optionCard(loca.availMix, '/img/iron-armada/obj/transporterLarge.webp', mx.can_cover_all,
                            fmt(mx.large_cargo) + ' LC + ' + fmt(mx.small_cargo) + ' SC',
                            mx.shortfall > 0 ? esc(loca.shortfall) + ': ' + fmt(mx.shortfall) : fmt(mx.capacity) + ' cap',
                            mx.duration_formatted, mx.fuel, mx.dispatch_url);
                })
                .catch(function() { showError('Network error'); });
            });

            // Refresh Empire Consolidation Plan
            document.getElementById('coRefreshBtn').addEventListener('click', function() {
                showError('');
                fetch(@json(route('fleet.calculator.consolidate')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        destination_planet_id: parseInt(document.getElementById('coDest').value, 10) || 0,
                        reserve_deuterium: parseInt(document.getElementById('coReserveDeut').value, 10) || 0
                    })
                })
                .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
                .then(function(res) {
                    if (!res.ok || res.d.status !== 'success') {
                        showError(res.d.message || 'Calculation failed');
                        return;
                    }
                    const c = res.d.result;
                    document.getElementById('coTotalsBar').innerHTML =
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.totalHaul) + '</div><div class="ia-sim-card-val" style="color:#f5b942;">' + fmt(c.totals.total_resources) + '</div><div class="ia-sim-card-sub">M ' + fmt(c.totals.metal) + ' / C ' + fmt(c.totals.crystal) + ' / D ' + fmt(c.totals.deuterium) + '</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.lcNeeded) + '</div><div class="ia-sim-card-val">' + fmt(c.totals.lc_needed) + '</div><div class="ia-sim-card-sub">' + fmt(c.lc_capacity) + ' cap/ship</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.scNeeded) + '</div><div class="ia-sim-card-val">' + fmt(c.totals.sc_needed) + '</div><div class="ia-sim-card-sub">' + fmt(c.sc_capacity) + ' cap/ship</div></div>' +
                        '<div class="ia-sim-card"><div class="ia-sim-card-label">' + esc(loca.fuel) + '</div><div class="ia-sim-card-val" style="color:#7cc4ff;">' + fmt(c.totals.fuel) + '</div><div class="ia-sim-card-sub">' + esc(loca.deuterium) + '</div></div>';

                    if (!c.rows.length) {
                        document.getElementById('coTableBody').innerHTML = '<tr><td colspan="8" style="text-align:center;padding:16px;color:#8fb3d1;">' + esc(loca.singlePlanet) + '</td></tr>';
                        return;
                    }

                    let html = '';
                    c.rows.forEach(function(row) {
                        html += '<tr>' +
                            '<td><strong>' + esc(row.name) + '</strong> <span class="ia-admin-muted">[' + esc(row.coords) + ']' + (row.is_moon ? ' (M)' : '') + '</span></td>' +
                            '<td style="text-align:right;">' + fmt(row.metal) + '</td>' +
                            '<td style="text-align:right;">' + fmt(row.crystal) + '</td>' +
                            '<td style="text-align:right;">' + fmt(row.deuterium) + '</td>' +
                            '<td style="text-align:right;"><span class="ia-status-pill ' + (row.can_haul_all ? 'is-ok' : 'is-warn') + '">LC ' + row.lc_available + '/' + row.lc_needed + ' &middot; SC ' + row.sc_available + '/' + row.sc_needed + '</span></td>' +
                            '<td>' + esc(row.duration_formatted) + '</td>' +
                            '<td style="text-align:right;">' + fmt(row.fuel) + '</td>' +
                            '<td style="text-align:right;">' + (row.dispatch_url ? '<a href="' + row.dispatch_url + '" class="btn_blue ia-fc-launch-btn">' + esc(loca.launch) + '</a>' : '<span class="ia-admin-muted">' + esc(loca.noCargos) + '</span>') + '</td>' +
                        '</tr>';
                    });
                    document.getElementById('coTableBody').innerHTML = html;
                })
                .catch(function() { showError('Network error'); });
            });

            @if ($prefill['has_target'] && $initialTab === 'flight')
                document.getElementById('fcCalculateBtn').click();
            @endif
        })();
    </script>
@endsection
