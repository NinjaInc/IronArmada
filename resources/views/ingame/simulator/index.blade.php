@extends('ingame.layouts.main')

@section('content')
    <div id="simulatorcomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-simulator-header" style="background-image:url(/img/iron-armada/banners/simulator.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.simulator.title') }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.simulator.title') }}</h2>
                    </div>
                    <div class="content ia-sim-wrap">
                        @if (!empty($prefill['target_label']))
                            <div class="ia-sim-prefill-bar">
                                <span>
                                    {{ __('t_ingame.simulator.loaded_from_spy') }}:
                                    <strong>{{ $prefill['target_label'] }}</strong>
                                </span>
                                <a id="iaSimPrefillLaunchBtn" class="btn_blue" href="{{ route('fleet.index', [
                                    'galaxy' => $prefill['galaxy'],
                                    'system' => $prefill['system'],
                                    'position' => $prefill['position'],
                                    'type' => $prefill['planet_type'],
                                    'mission' => 1,
                                ]) }}">{{ __('t_ingame.simulator.launch_attack') }}</a>
                            </div>
                        @endif

                        @php
                            $attackerShipTitles = [];
                            $attackerShipIds = [];
                            foreach ($attacker_ships_catalog as $s) {
                                $attackerShipTitles[$s['machine_name']] = $s['title'];
                                $attackerShipIds[$s['machine_name']] = (int)$s['id'];
                            }
                            $stationedShipCount = (int)($current_planet_summary['total_ships'] ?? 0);
                        @endphp

                        <div class="ia-sim-toolbar">
                            <div class="ia-sim-toolbar-group">
                                <button type="button"
                                        id="iaSimLoadPlanetBtn"
                                        class="btn_blue"
                                        data-planet-ships="{{ $stationedShipCount }}">
                                    {{ $stationedShipCount > 0
                                        ? __('t_ingame.simulator.load_planet_count', ['count' => number_format($stationedShipCount)])
                                        : __('t_ingame.simulator.load_planet_fleet') }}
                                </button>
                                @if ($stationedShipCount > 0)
                                    <button type="button" id="iaSimLoadPlanetRunBtn" class="btn_blue">
                                        {{ __('t_ingame.simulator.load_planet_and_run') }}
                                    </button>
                                @endif
                                <button type="button" id="iaSimClearBtn" class="btn_blue">{{ __('t_ingame.simulator.clear_all') }}</button>
                            </div>
                            <div class="ia-sim-toolbar-group">
                                <label for="iaSimIterations">{{ __('t_ingame.simulator.iterations') }}:</label>
                                <select id="iaSimIterations" class="w70">
                                    <option value="1">1</option>
                                    <option value="3" selected>3</option>
                                    <option value="5">5</option>
                                    <option value="10">10</option>
                                </select>
                                <button type="button" id="iaSimRunBtn" class="btn_blue ia-sim-run-btn">{{ __('t_ingame.simulator.run_button') }}</button>
                                <a id="iaSimDispatchFleetBtn"
                                   href="#"
                                   class="ia-sim-dispatch-btn is-disabled"
                                   aria-disabled="true"
                                   title="{{ __('t_ingame.simulator.dispatch_this_fleet_empty') }}">
                                    {{ __('t_ingame.simulator.dispatch_this_fleet') }}
                                </a>
                            </div>
                        </div>

                        {{-- Reusable Attacker Fleet Preset Profiles --}}
                        <div id="iaSimPresetsBar" class="ia-sim-presets-bar">
                            <div class="ia-sim-presets-head">
                                <div class="ia-sim-presets-title-wrap">
                                    <strong>{{ __('t_ingame.simulator.presets_title') }}</strong>
                                    <span id="iaSimPresetCount" class="ia-sim-presets-count">{{ count($fleet_presets) }}/{{ $max_presets }}</span>
                                </div>
                                <div class="ia-sim-presets-save-row">
                                    <label for="iaSimPresetNameInput" class="ia-sim-preset-label-sr">{{ __('t_ingame.simulator.preset_name_label') }}</label>
                                    <input type="text"
                                           id="iaSimPresetNameInput"
                                           class="textInput ia-sim-preset-name-input"
                                           maxlength="{{ \OGame\Services\SimulatorFleetPresetService::MAX_NAME_LENGTH }}"
                                           placeholder="{{ __('t_ingame.simulator.preset_name_placeholder') }}">
                                    <button type="button" id="iaSimSavePresetBtn" class="ia-sim-preset-save-btn">
                                        {{ __('t_ingame.simulator.preset_save_btn') }}
                                    </button>
                                </div>
                            </div>
                            <div id="iaSimPresetsList" class="ia-sim-presets-list">
                                @forelse ($fleet_presets as $preset)
                                    @php
                                        $unitParts = [];
                                        foreach ($preset['units'] as $machineName => $qty) {
                                            $unitParts[] = ($attackerShipTitles[$machineName] ?? $machineName) . ': ' . number_format($qty);
                                        }
                                        $presetTooltip = implode(', ', $unitParts);
                                    @endphp
                                    <div class="ia-sim-preset-chip" data-preset-id="{{ $preset['id'] }}">
                                        <button type="button"
                                                class="ia-sim-preset-load-btn js-sim-preset-load"
                                                data-preset-id="{{ $preset['id'] }}"
                                                title="{{ $presetTooltip }}">
                                            <span>{{ $preset['name'] }}</span>
                                            <span class="ia-sim-preset-ship-count">{{ number_format($preset['total_ships']) }}</span>
                                        </button>
                                        <button type="button"
                                                class="ia-sim-preset-run-btn js-sim-preset-run"
                                                data-preset-id="{{ $preset['id'] }}"
                                                title="{{ __('t_ingame.simulator.preset_run_title') }}">
                                            {{ __('t_ingame.simulator.preset_run_btn') }}
                                        </button>
                                        <button type="button"
                                                class="ia-sim-preset-del-btn js-sim-preset-delete"
                                                data-preset-id="{{ $preset['id'] }}"
                                                aria-label="{{ __('t_ingame.simulator.preset_delete_aria', ['name' => $preset['name']]) }}">
                                            &times;
                                        </button>
                                    </div>
                                @empty
                                    <span class="ia-sim-presets-empty">{{ __('t_ingame.simulator.preset_empty_hint') }}</span>
                                @endforelse
                            </div>
                            <div id="iaSimPresetStatus" class="ia-sim-preset-status" role="status" aria-live="polite" hidden></div>
                        </div>

                        <div id="iaSimError" class="alert alert-danger" style="display:none;margin:8px 0;"></div>

                        <div id="iaSimResults" class="ia-sim-results" style="display:none;">
                            <div class="ia-sim-outcome-bar" id="iaSimOutcomeBar"></div>
                            <div class="ia-sim-cards" id="iaSimCards"></div>
                            <div class="ia-sim-breakdown-grid">
                                <div>
                                    <h4>{{ __('t_ingame.simulator.attacker_survivors') }}</h4>
                                    <table class="members bborder ia-sim-table" id="iaSimAtkBreakdown">
                                        <thead><tr><th>{{ __('t_ingame.simulator.col_unit') }}</th><th>{{ __('t_ingame.simulator.col_start') }}</th><th>{{ __('t_ingame.simulator.col_survived') }}</th><th>{{ __('t_ingame.simulator.col_lost') }}</th></tr></thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                                <div>
                                    <h4>{{ __('t_ingame.simulator.defender_survivors') }}</h4>
                                    <table class="members bborder ia-sim-table" id="iaSimDefBreakdown">
                                        <thead><tr><th>{{ __('t_ingame.simulator.col_unit') }}</th><th>{{ __('t_ingame.simulator.col_start') }}</th><th>{{ __('t_ingame.simulator.col_survived') }}</th><th>{{ __('t_ingame.simulator.col_lost') }}</th></tr></thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>
                            <div id="iaSimRoundsWrap" style="margin-top:10px;display:none;">
                                <h4>{{ __('t_ingame.simulator.sample_rounds') }}</h4>
                                <table class="members bborder ia-sim-table" id="iaSimRoundsTable">
                                    <thead>
                                        <tr>
                                            <th>{{ __('t_ingame.simulator.col_round') }}</th>
                                            <th>{{ __('t_ingame.simulator.col_atk_shots') }}</th>
                                            <th>{{ __('t_ingame.simulator.col_atk_damage') }}</th>
                                            <th>{{ __('t_ingame.simulator.col_def_shots') }}</th>
                                            <th>{{ __('t_ingame.simulator.col_def_damage') }}</th>
                                            <th>{{ __('t_ingame.simulator.col_remaining') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>

                        {{-- Multi-Wave Raid Follow-Up Planner --}}
                        <div id="iaSimWavesWrap" class="ia-waves-panel ia-sim-waves-panel" style="{{ $prefill_wave_plan !== null ? '' : 'display:none;' }}">
                            <div class="ia-waves-head">
                                <div class="ia-waves-title">
                                    <strong>{{ __('t_ingame.intel.waves_title') }}</strong>
                                    <span id="iaSimWavesSubtitle" class="ia-intel-muted"></span>
                                </div>
                                <div class="ia-waves-controls">
                                    <span class="ia-waves-summary" id="iaSimWavesSummary"></span>
                                    <div class="ia-waves-count-group" id="iaSimWavesCountGroup">
                                        @foreach ([3, 4, 5, 6] as $optWaves)
                                            <button type="button"
                                                    class="ia-waves-count-btn js-sim-waves-count {{ $optWaves === 3 ? 'is-active' : '' }}"
                                                    data-count="{{ $optWaves }}">
                                                {{ $optWaves }}W
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div id="iaSimWavesNote" class="ia-sim-waves-note" style="display:none;"></div>
                            <table class="ia-waves-table" id="iaSimWavesTable">
                                <thead>
                                    <tr>
                                        <th>{{ __('t_ingame.intel.waves_col_wave') }}</th>
                                        <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_loot') }}</th>
                                        <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_remaining') }}</th>
                                        <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_cargos') }}</th>
                                        <th>{{ __('t_ingame.intel.waves_col_dispatch') }}</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>

                        <div class="ia-sim-sides">
                            <div class="ia-sim-panel">
                                <h3>{{ __('t_ingame.simulator.attacker') }}</h3>
                                <div class="ia-sim-tech-grid">
                                    <label>{{ __('t_ingame.simulator.weapons') }} <input type="number" min="0" max="50" id="sim_atk_weapon" value="{{ $attacker_defaults['weapon'] }}" class="textInput ia-sim-num"></label>
                                    <label>{{ __('t_ingame.simulator.shielding') }} <input type="number" min="0" max="50" id="sim_atk_shield" value="{{ $attacker_defaults['shield'] }}" class="textInput ia-sim-num"></label>
                                    <label>{{ __('t_ingame.simulator.armour') }} <input type="number" min="0" max="50" id="sim_atk_armor" value="{{ $attacker_defaults['armor'] }}" class="textInput ia-sim-num"></label>
                                    <label>{{ __('t_ingame.simulator.hyperspace') }} <input type="number" min="0" max="50" id="sim_atk_hyperspace" value="{{ $attacker_defaults['hyperspace'] }}" class="textInput ia-sim-num"></label>
                                    <label class="ia-sim-span2">
                                        {{ __('t_ingame.simulator.class') }}
                                        <select id="sim_atk_class">
                                            <option value="">{{ __('t_ingame.simulator.class_none') }}</option>
                                            @foreach ($character_classes as $class)
                                                <option value="{{ $class->value }}" {{ $attacker_defaults['class'] === $class->value ? 'selected' : '' }}>{{ $class->getName() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>

                                <h4>{{ __('t_ingame.simulator.ships') }}</h4>
                                <table class="members bborder ia-sim-input-table">
                                    <tbody>
                                        @foreach ($attacker_ships_catalog as $ship)
                                            <tr>
                                                <td>{{ $ship['title'] }}</td>
                                                <td style="text-align:right;">
                                                    <input type="number" min="0" max="500000" value="0"
                                                           data-sim-atk-ship="{{ $ship['machine_name'] }}"
                                                           data-ship-id="{{ $ship['id'] }}"
                                                           class="textInput ia-sim-unit-input">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="ia-sim-panel">
                                <h3>{{ __('t_ingame.simulator.defender') }}</h3>
                                <div class="ia-sim-tech-grid">
                                    <label>{{ __('t_ingame.simulator.weapons') }} <input type="number" min="0" max="50" id="sim_def_weapon" value="{{ $prefill['defender_weapon'] }}" class="textInput ia-sim-num"></label>
                                    <label>{{ __('t_ingame.simulator.shielding') }} <input type="number" min="0" max="50" id="sim_def_shield" value="{{ $prefill['defender_shield'] }}" class="textInput ia-sim-num"></label>
                                    <label>{{ __('t_ingame.simulator.armour') }} <input type="number" min="0" max="50" id="sim_def_armor" value="{{ $prefill['defender_armor'] }}" class="textInput ia-sim-num"></label>
                                    <label class="ia-sim-checkbox-label">
                                        <input type="checkbox" id="sim_def_moon" {{ $prefill['defender_is_moon'] ? 'checked' : '' }}>
                                        {{ __('t_ingame.simulator.target_is_moon') }}
                                    </label>
                                    <label class="ia-sim-span2">
                                        {{ __('t_ingame.simulator.class') }}
                                        <select id="sim_def_class">
                                            <option value="">{{ __('t_ingame.simulator.class_none') }}</option>
                                            @foreach ($character_classes as $class)
                                                <option value="{{ $class->value }}" {{ $prefill['defender_class'] === $class->value ? 'selected' : '' }}>{{ $class->getName() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>

                                <h4>{{ __('t_ingame.simulator.target_coords') }}</h4>
                                <div class="ia-sim-res-grid">
                                    <label>{{ __('t_ingame.simulator.coord_galaxy') }} <input type="number" min="1" max="9" id="sim_def_galaxy" value="{{ $prefill['galaxy'] ?? '' }}" placeholder="1" class="textInput"></label>
                                    <label>{{ __('t_ingame.simulator.coord_system') }} <input type="number" min="1" max="499" id="sim_def_system" value="{{ $prefill['system'] ?? '' }}" placeholder="1" class="textInput"></label>
                                    <label>{{ __('t_ingame.simulator.coord_position') }} <input type="number" min="1" max="15" id="sim_def_position" value="{{ $prefill['position'] ?? '' }}" placeholder="1" class="textInput"></label>
                                </div>

                                <h4>{{ __('t_ingame.simulator.target_resources') }}</h4>
                                <div class="ia-sim-res-grid">
                                    <label>{{ __('t_ingame.fleet.metal') }} <input type="number" min="0" id="sim_def_metal" value="{{ $prefill['defender_metal'] }}" class="textInput"></label>
                                    <label>{{ __('t_ingame.fleet.crystal') }} <input type="number" min="0" id="sim_def_crystal" value="{{ $prefill['defender_crystal'] }}" class="textInput"></label>
                                    <label>{{ __('t_ingame.fleet.deuterium') }} <input type="number" min="0" id="sim_def_deuterium" value="{{ $prefill['defender_deuterium'] }}" class="textInput"></label>
                                </div>

                                <h4>{{ __('t_ingame.simulator.ships') }}</h4>
                                <table class="members bborder ia-sim-input-table">
                                    <tbody>
                                        @foreach ($defender_ships_catalog as $ship)
                                            @php $prefillVal = (int)($prefill['defender_ships'][$ship['machine_name']] ?? 0); @endphp
                                            <tr>
                                                <td>{{ $ship['title'] }}</td>
                                                <td style="text-align:right;">
                                                    <input type="number" min="0" max="500000" value="{{ $prefillVal }}"
                                                           data-sim-def-ship="{{ $ship['machine_name'] }}"
                                                           class="textInput ia-sim-unit-input">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>

                                <h4>{{ __('t_ingame.simulator.defenses') }}</h4>
                                <table class="members bborder ia-sim-input-table">
                                    <tbody>
                                        @foreach ($defender_defenses_catalog as $defense)
                                            @php $prefillVal = (int)($prefill['defender_defenses'][$defense['machine_name']] ?? 0); @endphp
                                            <tr>
                                                <td>{{ $defense['title'] }}</td>
                                                <td style="text-align:right;">
                                                    <input type="number" min="0" max="500000" value="{{ $prefillVal }}"
                                                           data-sim-def-defense="{{ $defense['machine_name'] }}"
                                                           class="textInput ia-sim-unit-input">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @php
        $simLoca = [
            'running' => __('t_ingame.simulator.running'),
            'runButton' => __('t_ingame.simulator.run_button'),
            'attackerWins' => __('t_ingame.simulator.outcome_attacker'),
            'draws' => __('t_ingame.simulator.outcome_draw'),
            'defenderWins' => __('t_ingame.simulator.outcome_defender'),
            'avgRounds' => __('t_ingame.simulator.avg_rounds'),
            'supremacy' => __('t_ingame.simulator.supremacy_ratio'),
            'expectedLoot' => __('t_ingame.simulator.expected_loot'),
            'debrisField' => __('t_ingame.simulator.debris_field'),
            'losses' => __('t_ingame.simulator.losses'),
            'netProfit' => __('t_ingame.simulator.net_profit'),
            'recyclers' => __('t_ingame.simulator.recyclers_needed'),
            'dispatchRecyclers' => __('t_ingame.simulator.dispatch_recyclers'),
            'dispatchRecyclersOne' => __('t_ingame.simulator.dispatch_recyclers_one'),
            'recyclersEnterCoords' => __('t_ingame.simulator.recyclers_enter_coords'),
            'moonChance' => __('t_ingame.simulator.moon_chance'),
            'lootOnly' => __('t_ingame.simulator.profit_loot_only'),
            'withDebris' => __('t_ingame.simulator.profit_with_debris'),
            'attackerShort' => __('t_ingame.simulator.attacker'),
            'defenderShort' => __('t_ingame.simulator.defender'),
            'scShort' => __('t_ingame.messages.spy_small_cargo_short'),
            'lcShort' => __('t_ingame.messages.spy_large_cargo_short'),
            'genericError' => __('t_ingame.simulator.error_generic'),
            'none' => '—',
            'wavesPerWave' => __('t_ingame.intel.waves_per_wave'),
            'wavesTotalHaul' => __('t_ingame.intel.waves_total_haul'),
            'wavePrefix' => __('t_ingame.intel.wave_prefix'),
            'waveSimBadge' => __('t_ingame.intel.wave_sim_badge'),
            'waveUnderCapNote' => __('t_ingame.intel.wave_under_cap_note'),
            'wavesEnterCoords' => __('t_ingame.intel.waves_enter_coords'),
            'lcShortIntel' => __('t_ingame.intel.lc_short'),
            'scShortIntel' => __('t_ingame.intel.sc_short'),
            'dispatchLabel' => __('t_ingame.fleet_calc.launch_short'),
            'loadPlanetEmpty' => __('t_ingame.simulator.load_planet_empty'),
            'loadedPlanetFleet' => __('t_ingame.simulator.loaded_planet_fleet'),
            'presetSaveBtn' => __('t_ingame.simulator.preset_save_btn'),
            'presetSavingBtn' => __('t_ingame.simulator.preset_saving_btn'),
            'presetRunBtn' => __('t_ingame.simulator.preset_run_btn'),
            'presetRunTitle' => __('t_ingame.simulator.preset_run_title'),
            'presetDeleteAria' => __('t_ingame.simulator.preset_delete_aria'),
            'presetEmptyHint' => __('t_ingame.simulator.preset_empty_hint'),
            'presetLoaded' => __('t_ingame.simulator.preset_loaded'),
            'presetErrorName' => __('t_ingame.simulator.preset_error_name'),
            'presetErrorUnits' => __('t_ingame.simulator.preset_error_units'),
            'dispatchThisFleet' => __('t_ingame.simulator.dispatch_this_fleet'),
            'dispatchThisFleetCount' => __('t_ingame.simulator.dispatch_this_fleet_count'),
            'dispatchThisFleetTitleCoords' => __('t_ingame.simulator.dispatch_this_fleet_title_coords'),
            'dispatchThisFleetTitleShipsOnly' => __('t_ingame.simulator.dispatch_this_fleet_title_ships_only'),
            'dispatchThisFleetEmpty' => __('t_ingame.simulator.dispatch_this_fleet_empty'),
        ];
    @endphp

    <script type="text/javascript">
        (function () {
            const planetShips = @json($attacker_defaults['planet_ships']);
            const currentPlanetSummary = @json($current_planet_summary);
            const attackerShipTitles = @json($attackerShipTitles);
            const attackerShipIds = @json($attackerShipIds);
            const runUrl = @json(route('simulator.run'));
            const presetSaveUrl = @json(route('simulator.presets.save'));
            const presetDeleteTemplate = @json(route('simulator.presets.delete', ['presetId' => '__PRESET_ID__']));
            const fleetBaseUrl = @json(route('fleet.index'));
            let csrfToken = @json(csrf_token());
            const loca = @json($simLoca);
            let fleetPresets = @json($fleet_presets);
            const maxPresets = {{ (int)$max_presets }};
            let activePresetId = null;
            let currentWavePlan = @json($prefill_wave_plan);
            let currentWaveCount = 3;
            let lastSimResult = null;

            function fmt(n) {
                return Number(n || 0).toLocaleString();
            }

            function fmtShort(val) {
                const n = Number(val || 0);
                if (n >= 1000000000) return (n / 1000000000).toFixed(2) + 'B';
                if (n >= 1000000) return (n / 1000000).toFixed(2) + 'M';
                if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
                return n.toLocaleString();
            }

            function signedFmt(n) {
                const v = Number(n || 0);
                return (v >= 0 ? '+' : '') + v.toLocaleString();
            }

            function esc(str) {
                const el = document.createElement('span');
                el.textContent = String(str ?? '');
                return el.innerHTML;
            }

            function getManualTargetCoords() {
                const g = parseInt((document.getElementById('sim_def_galaxy') || {}).value || '0', 10) || 0;
                const s = parseInt((document.getElementById('sim_def_system') || {}).value || '0', 10) || 0;
                const p = parseInt((document.getElementById('sim_def_position') || {}).value || '0', 10) || 0;
                const isMoon = !!(document.getElementById('sim_def_moon') || {}).checked;
                if (g > 0 && s > 0 && p > 0) {
                    return { galaxy: g, system: s, position: p, type: isMoon ? 3 : 1 };
                }
                return null;
            }

            function buildDispatchUrl(coords, shipParam, count) {
                const params = new URLSearchParams({
                    galaxy: String(coords.galaxy),
                    system: String(coords.system),
                    position: String(coords.position),
                    type: String(coords.type),
                    mission: '1',
                });
                params.set(shipParam, String(Math.max(1, count)));
                return fleetBaseUrl + '?' + params.toString();
            }

            function renderWavePlan(plan) {
                currentWavePlan = plan;
                const wrap = document.getElementById('iaSimWavesWrap');
                if (!wrap) return;

                if (!plan || !plan.waves || plan.waves.length === 0 || (plan.initial_resources && plan.initial_resources.total <= 0)) {
                    wrap.style.display = 'none';
                    return;
                }

                wrap.style.display = 'block';
                const coords = getManualTargetCoords();
                const visibleWaves = plan.waves.slice(0, Math.min(currentWaveCount, plan.waves.length));

                let cumTotal = 0;
                let cumPct = 0;
                let totalLc = 0;
                let totalSc = 0;
                visibleWaves.forEach(function (w) {
                    cumTotal = w.cumulative_total;
                    cumPct = w.cumulative_pct;
                    totalLc += Number(w.large_cargos || 0);
                    totalSc += Number(w.small_cargos || 0);
                });

                const subEl = document.getElementById('iaSimWavesSubtitle');
                if (subEl) {
                    const coordSuffix = coords ? ' [' + coords.galaxy + ':' + coords.system + ':' + coords.position + ']' : '';
                    subEl.textContent = ' — ' + plan.loot_percentage + '% / ' + loca.wavesPerWave + coordSuffix;
                }

                const sumEl = document.getElementById('iaSimWavesSummary');
                if (sumEl) {
                    sumEl.innerHTML = esc(loca.wavesTotalHaul) + ': <strong>' + fmtShort(cumTotal) + '</strong> (' + cumPct + '%) &middot; ' +
                        fmt(totalLc) + ' ' + esc(loca.lcShortIntel) + ' / ' + fmt(totalSc) + ' ' + esc(loca.scShortIntel);
                }

                const noteEl = document.getElementById('iaSimWavesNote');
                if (noteEl) {
                    if (plan.wave1_under_capacity) {
                        noteEl.textContent = loca.waveUnderCapNote;
                        noteEl.style.display = 'block';
                    } else {
                        noteEl.style.display = 'none';
                    }
                }

                document.querySelectorAll('.js-sim-waves-count').forEach(function (b) {
                    const c = parseInt(b.dataset.count || '3', 10);
                    b.classList.toggle('is-active', c === currentWaveCount);
                    b.style.display = (c <= plan.waves.length || c === 3) ? '' : 'none';
                });

                const tbody = document.querySelector('#iaSimWavesTable tbody');
                if (!tbody) return;
                tbody.innerHTML = visibleWaves.map(function (w) {
                    const lcUrl = w.raid_lc_url || (coords && w.total > 0 ? buildDispatchUrl(coords, 'am203', w.large_cargos) : null);
                    const scUrl = w.raid_sc_url || (coords && w.total > 0 ? buildDispatchUrl(coords, 'am202', w.small_cargos) : null);
                    const simPill = w.is_simulated ? ' <span class="ia-waves-sim-pill">' + esc(loca.waveSimBadge) + '</span>' : '';
                    let dispatchHtml = '<span class="ia-intel-muted">' + esc(loca.wavesEnterCoords) + '</span>';
                    if (lcUrl && scUrl) {
                        dispatchHtml = '<div class="ia-waves-dispatch-btns">' +
                            '<a href="' + esc(lcUrl) + '" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-raid">' +
                                fmt(w.large_cargos) + ' ' + esc(loca.lcShortIntel) + ' &rarr; ' + esc(loca.dispatchLabel) +
                            '</a>' +
                            '<a href="' + esc(scUrl) + '" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-raid">' +
                                fmt(w.small_cargos) + ' ' + esc(loca.scShortIntel) + ' &rarr; ' + esc(loca.dispatchLabel) +
                            '</a>' +
                        '</div>';
                    }

                    return '<tr>' +
                        '<td><strong>' + esc(loca.wavePrefix) + ' ' + w.wave + '</strong> <span class="ia-waves-pct-pill">' + w.share_of_initial_pct + '%</span>' + simPill + '</td>' +
                        '<td class="ia-intel-num"><span class="ia-waves-loot-val" title="' + fmt(w.total) + '">' + fmtShort(w.total) + '</span> ' +
                            '<span class="ia-intel-res-split">(<span class="ia-res-m">' + fmtShort(w.metal) + '</span>/<span class="ia-res-c">' + fmtShort(w.crystal) + '</span>/<span class="ia-res-d">' + fmtShort(w.deuterium) + '</span>)</span></td>' +
                        '<td class="ia-intel-num ia-intel-muted" title="' + fmt(w.remaining_total) + '">' + fmtShort(w.remaining_total) + '</td>' +
                        '<td class="ia-intel-num"><strong>' + fmt(w.large_cargos) + '</strong> ' + esc(loca.lcShortIntel) + ' <span class="ia-intel-muted">/</span> <strong>' + fmt(w.small_cargos) + '</strong> ' + esc(loca.scShortIntel) + '</td>' +
                        '<td>' + dispatchHtml + '</td>' +
                    '</tr>';
                }).join('');
            }

            document.querySelectorAll('.js-sim-waves-count').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    currentWaveCount = parseInt(btn.dataset.count || '3', 10);
                    if (currentWavePlan) {
                        renderWavePlan(currentWavePlan);
                    }
                });
            });

            function buildRecycleDispatchUrl(coords, recyclersNeeded) {
                const params = new URLSearchParams({
                    galaxy: String(coords.galaxy),
                    system: String(coords.system),
                    position: String(coords.position),
                    type: '2',
                    mission: '8',
                    am209: String(Math.max(1, recyclersNeeded)),
                });
                return fleetBaseUrl + '?' + params.toString();
            }

            function renderRecycleActionHtml(debris) {
                if (!debris || Number(debris.total || 0) <= 0 || Number(debris.recyclers_needed || 0) <= 0) {
                    return '';
                }
                const count = Number(debris.recyclers_needed);
                const coords = getManualTargetCoords();
                const recycleUrl = coords
                    ? buildRecycleDispatchUrl(coords, count)
                    : (debris.recycle_dispatch_url || null);

                if (!recycleUrl) {
                    return '<div class="ia-sim-recycle-wrap"><span class="ia-sim-recycle-hint">' + esc(loca.recyclersEnterCoords) + '</span></div>';
                }

                const btnText = count === 1
                    ? loca.dispatchRecyclersOne
                    : loca.dispatchRecyclers.replace(':count', fmt(count));

                return '<div class="ia-sim-recycle-wrap">' +
                    '<a href="' + esc(recycleUrl) + '" target="_blank" rel="noopener noreferrer" class="ia-sim-recycle-btn">' +
                        esc(btnText) + ' &rarr;' +
                    '</a>' +
                '</div>';
            }

            ['sim_def_galaxy', 'sim_def_system', 'sim_def_position', 'sim_def_moon'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) {
                    const onCoordChange = function () {
                        if (currentWavePlan) {
                            renderWavePlan(currentWavePlan);
                        }
                        const recycleSlot = document.getElementById('iaSimDebrisRecycleSlot');
                        if (recycleSlot && lastSimResult && lastSimResult.debris) {
                            recycleSlot.innerHTML = renderRecycleActionHtml(lastSimResult.debris);
                        }
                        syncLaunchDispatchButtons();
                    };
                    el.addEventListener('change', onCoordChange);
                    el.addEventListener('input', onCoordChange);
                }
            });

            if (currentWavePlan) {
                renderWavePlan(currentWavePlan);
            }

            const presetNameInput = document.getElementById('iaSimPresetNameInput');
            const presetSaveBtn = document.getElementById('iaSimSavePresetBtn');
            const presetsListEl = document.getElementById('iaSimPresetsList');
            const presetCountEl = document.getElementById('iaSimPresetCount');
            const presetStatusEl = document.getElementById('iaSimPresetStatus');
            const runBtnEl = document.getElementById('iaSimRunBtn');
            const dispatchFleetBtn = document.getElementById('iaSimDispatchFleetBtn');
            const prefillLaunchBtn = document.getElementById('iaSimPrefillLaunchBtn');
            const prefillLaunchBaseHref = prefillLaunchBtn ? prefillLaunchBtn.getAttribute('href') : null;
            const loadPlanetBtn = document.getElementById('iaSimLoadPlanetBtn');
            const loadPlanetRunBtn = document.getElementById('iaSimLoadPlanetRunBtn');

            function interpolate(template, vars) {
                let out = String(template || '');
                Object.keys(vars).forEach(function (key) {
                    out = out.split(':' + key).join(String(vars[key]));
                });
                return out;
            }

            function setPresetStatus(msg, ok) {
                if (!presetStatusEl) return;
                if (!msg) {
                    presetStatusEl.hidden = true;
                    presetStatusEl.textContent = '';
                    presetStatusEl.className = 'ia-sim-preset-status';
                    return;
                }
                presetStatusEl.hidden = false;
                presetStatusEl.textContent = msg;
                presetStatusEl.className = 'ia-sim-preset-status ' + (ok ? 'is-ok' : 'is-err');
            }

            function readAttackerUnits() {
                const units = {};
                document.querySelectorAll('[data-sim-atk-ship]').forEach(function (el) {
                    const v = parseInt(el.value, 10) || 0;
                    if (v > 0) units[el.getAttribute('data-sim-atk-ship')] = v;
                });
                return units;
            }

            function buildLaunchFleetUrl() {
                const units = readAttackerUnits();
                const keys = Object.keys(units);
                let totalShips = 0;
                const params = new URLSearchParams();
                const coords = getManualTargetCoords();

                if (coords) {
                    params.set('galaxy', String(coords.galaxy));
                    params.set('system', String(coords.system));
                    params.set('position', String(coords.position));
                    params.set('type', String(coords.type));
                    params.set('mission', '1');
                }

                keys.forEach(function (machineName) {
                    const shipId = attackerShipIds[machineName];
                    const amount = units[machineName];
                    if (shipId && amount > 0) {
                        params.set('am' + shipId, String(amount));
                        totalShips += amount;
                    }
                });

                return {
                    url: totalShips > 0 ? (fleetBaseUrl + '?' + params.toString()) : null,
                    totalShips: totalShips,
                    coords: coords,
                };
            }

            function syncLaunchDispatchButtons() {
                const info = buildLaunchFleetUrl();
                const coordStr = info.coords
                    ? (info.coords.galaxy + ':' + info.coords.system + ':' + info.coords.position)
                    : '';

                if (dispatchFleetBtn) {
                    if (info.url && info.totalShips > 0) {
                        dispatchFleetBtn.setAttribute('href', info.url);
                        dispatchFleetBtn.classList.remove('is-disabled');
                        dispatchFleetBtn.removeAttribute('aria-disabled');
                        dispatchFleetBtn.textContent = interpolate(loca.dispatchThisFleetCount, {
                            count: fmt(info.totalShips),
                        });
                        dispatchFleetBtn.title = info.coords
                            ? interpolate(loca.dispatchThisFleetTitleCoords, {
                                count: fmt(info.totalShips),
                                coords: coordStr,
                            })
                            : interpolate(loca.dispatchThisFleetTitleShipsOnly, {
                                count: fmt(info.totalShips),
                            });
                    } else {
                        dispatchFleetBtn.setAttribute('href', '#');
                        dispatchFleetBtn.classList.add('is-disabled');
                        dispatchFleetBtn.setAttribute('aria-disabled', 'true');
                        dispatchFleetBtn.textContent = loca.dispatchThisFleet;
                        dispatchFleetBtn.title = loca.dispatchThisFleetEmpty;
                    }
                }

                if (prefillLaunchBtn) {
                    if (info.url && info.totalShips > 0) {
                        prefillLaunchBtn.setAttribute('href', info.url);
                    } else if (prefillLaunchBaseHref) {
                        prefillLaunchBtn.setAttribute('href', prefillLaunchBaseHref);
                    }
                }

                const outcomeDispatchBtn = document.getElementById('iaSimResultsDispatchBtn');
                if (outcomeDispatchBtn && info.url && info.totalShips > 0) {
                    outcomeDispatchBtn.setAttribute('href', info.url);
                }
            }

            if (dispatchFleetBtn) {
                dispatchFleetBtn.addEventListener('click', function (ev) {
                    if (dispatchFleetBtn.classList.contains('is-disabled')) {
                        ev.preventDefault();
                        setPresetStatus(loca.dispatchThisFleetEmpty, false);
                    }
                });
            }

            document.querySelectorAll('[data-sim-atk-ship]').forEach(function (input) {
                input.addEventListener('input', syncLaunchDispatchButtons);
                input.addEventListener('change', syncLaunchDispatchButtons);
            });

            function applyAttackerUnits(unitsMap) {
                const map = unitsMap || {};
                document.querySelectorAll('[data-sim-atk-ship]').forEach(function (input) {
                    const key = input.getAttribute('data-sim-atk-ship');
                    input.value = map[key] ? map[key] : 0;
                });
                syncLaunchDispatchButtons();
            }

            syncLaunchDispatchButtons();

            function formatPresetTooltip(units) {
                return Object.keys(units || {}).map(function (key) {
                    return (attackerShipTitles[key] || key) + ': ' + fmt(units[key]);
                }).join(', ');
            }

            function renderPresetsList() {
                if (presetCountEl) {
                    presetCountEl.textContent = fleetPresets.length + '/' + maxPresets;
                }
                if (!presetsListEl) return;

                if (!fleetPresets || fleetPresets.length === 0) {
                    presetsListEl.innerHTML = '<span class="ia-sim-presets-empty">' + esc(loca.presetEmptyHint) + '</span>';
                    return;
                }

                presetsListEl.innerHTML = fleetPresets.map(function (preset) {
                    const activeCls = preset.id === activePresetId ? ' is-active' : '';
                    const tip = formatPresetTooltip(preset.units);
                    const delAria = interpolate(loca.presetDeleteAria, { name: preset.name });
                    return '<div class="ia-sim-preset-chip' + activeCls + '" data-preset-id="' + esc(preset.id) + '">' +
                        '<button type="button" class="ia-sim-preset-load-btn js-sim-preset-load" data-preset-id="' + esc(preset.id) + '" title="' + esc(tip) + '">' +
                            '<span>' + esc(preset.name) + '</span>' +
                            '<span class="ia-sim-preset-ship-count">' + fmt(preset.total_ships) + '</span>' +
                        '</button>' +
                        '<button type="button" class="ia-sim-preset-run-btn js-sim-preset-run" data-preset-id="' + esc(preset.id) + '" title="' + esc(loca.presetRunTitle) + '">' +
                            esc(loca.presetRunBtn) +
                        '</button>' +
                        '<button type="button" class="ia-sim-preset-del-btn js-sim-preset-delete" data-preset-id="' + esc(preset.id) + '" aria-label="' + esc(delAria) + '">' +
                            '&times;' +
                        '</button>' +
                    '</div>';
                }).join('');
            }

            function findPresetById(id) {
                for (let i = 0; i < fleetPresets.length; i++) {
                    if (fleetPresets[i].id === id) {
                        return fleetPresets[i];
                    }
                }
                return null;
            }

            function loadPreset(presetId, autoRun) {
                const preset = findPresetById(presetId);
                if (!preset) return;
                activePresetId = preset.id;
                applyAttackerUnits(preset.units);
                if (presetNameInput) {
                    presetNameInput.value = preset.name;
                }
                renderPresetsList();
                setPresetStatus(
                    interpolate(loca.presetLoaded, { name: preset.name, count: fmt(preset.total_ships) }),
                    true
                );
                if (autoRun) {
                    runSimulation();
                }
            }

            let savingPreset = false;
            function saveCurrentPreset() {
                if (savingPreset || !presetNameInput || !presetSaveBtn) return;
                const name = presetNameInput.value.trim();
                if (!name) {
                    setPresetStatus(loca.presetErrorName, false);
                    presetNameInput.focus();
                    return;
                }

                const units = readAttackerUnits();
                if (Object.keys(units).length === 0) {
                    setPresetStatus(loca.presetErrorUnits, false);
                    return;
                }

                savingPreset = true;
                presetSaveBtn.disabled = true;
                presetSaveBtn.textContent = loca.presetSavingBtn;

                fetch(presetSaveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        name: name,
                        units: units,
                    }),
                })
                    .then(function (resp) { return resp.json().then(function (data) { return { ok: resp.ok, data: data }; }); })
                    .then(function (res) {
                        if (res.data && res.data.newAjaxToken) {
                            csrfToken = res.data.newAjaxToken;
                        }
                        if (!res.ok || res.data.status !== 'success') {
                            setPresetStatus((res.data && res.data.message) ? res.data.message : loca.genericError, false);
                            return;
                        }
                        fleetPresets = res.data.presets || [];
                        activePresetId = res.data.preset ? res.data.preset.id : null;
                        renderPresetsList();
                        setPresetStatus(res.data.message || loca.presetSaveBtn, true);
                    })
                    .catch(function () {
                        setPresetStatus(loca.genericError, false);
                    })
                    .finally(function () {
                        savingPreset = false;
                        presetSaveBtn.disabled = false;
                        presetSaveBtn.textContent = loca.presetSaveBtn;
                    });
            }

            function deletePreset(presetId) {
                if (!presetId) return;
                const url = presetDeleteTemplate.replace('__PRESET_ID__', encodeURIComponent(presetId));

                fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                })
                    .then(function (resp) { return resp.json().then(function (data) { return { ok: resp.ok, data: data }; }); })
                    .then(function (res) {
                        if (res.data && res.data.newAjaxToken) {
                            csrfToken = res.data.newAjaxToken;
                        }
                        if (!res.ok || res.data.status !== 'success') {
                            setPresetStatus((res.data && res.data.message) ? res.data.message : loca.genericError, false);
                            return;
                        }
                        fleetPresets = res.data.presets || [];
                        if (activePresetId === presetId) {
                            activePresetId = null;
                        }
                        renderPresetsList();
                        setPresetStatus(res.data.message || '', true);
                    })
                    .catch(function () {
                        setPresetStatus(loca.genericError, false);
                    });
            }

            if (presetSaveBtn) {
                presetSaveBtn.addEventListener('click', saveCurrentPreset);
            }
            if (presetNameInput) {
                presetNameInput.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        if (ev.isComposing || ev.keyCode === 229) {
                            return;
                        }
                        saveCurrentPreset();
                    }
                });
            }
            if (presetsListEl) {
                presetsListEl.addEventListener('click', function (ev) {
                    const loadBtn = ev.target.closest('.js-sim-preset-load');
                    if (loadBtn) {
                        loadPreset(loadBtn.dataset.presetId || '', false);
                        return;
                    }
                    const runPresetBtn = ev.target.closest('.js-sim-preset-run');
                    if (runPresetBtn) {
                        loadPreset(runPresetBtn.dataset.presetId || '', true);
                        return;
                    }
                    const delBtn = ev.target.closest('.js-sim-preset-delete');
                    if (delBtn) {
                        deletePreset(delBtn.dataset.presetId || '');
                    }
                });
            }

            function loadStationedPlanetFleet(autoRun) {
                const total = Number((currentPlanetSummary && currentPlanetSummary.total_ships) || 0);
                activePresetId = null;
                applyAttackerUnits(planetShips);
                renderPresetsList();

                if (total <= 0) {
                    setPresetStatus(
                        interpolate(loca.loadPlanetEmpty, {
                            planet: (currentPlanetSummary && currentPlanetSummary.name) || '',
                            coords: (currentPlanetSummary && currentPlanetSummary.coords) || '',
                        }),
                        false
                    );
                    return;
                }

                setPresetStatus(
                    interpolate(loca.loadedPlanetFleet, {
                        count: fmt(total),
                        planet: (currentPlanetSummary && currentPlanetSummary.name) || '',
                        coords: (currentPlanetSummary && currentPlanetSummary.coords) || '',
                    }),
                    true
                );

                if (autoRun) {
                    runSimulation();
                }
            }

            if (loadPlanetBtn) {
                loadPlanetBtn.addEventListener('click', function () {
                    loadStationedPlanetFleet(false);
                });
            }
            if (loadPlanetRunBtn) {
                loadPlanetRunBtn.addEventListener('click', function () {
                    loadStationedPlanetFleet(true);
                });
            }

            document.getElementById('iaSimClearBtn').addEventListener('click', function () {
                document.querySelectorAll('[data-sim-atk-ship], [data-sim-def-ship], [data-sim-def-defense]').forEach(function (input) {
                    input.value = 0;
                });
                document.getElementById('sim_def_metal').value = 0;
                document.getElementById('sim_def_crystal').value = 0;
                document.getElementById('sim_def_deuterium').value = 0;
                document.getElementById('iaSimResults').style.display = 'none';
                document.getElementById('iaSimError').style.display = 'none';
                activePresetId = null;
                renderPresetsList();
                setPresetStatus('', true);
                lastSimResult = null;
                renderWavePlan(null);
                syncLaunchDispatchButtons();
            });

            function runSimulation() {
                if (!runBtnEl || runBtnEl.disabled) return;
                const btn = runBtnEl;
                const errBox = document.getElementById('iaSimError');
                errBox.style.display = 'none';

                const attackerUnits = readAttackerUnits();

                const defenderShips = {};
                document.querySelectorAll('[data-sim-def-ship]').forEach(function (el) {
                    const v = parseInt(el.value, 10) || 0;
                    if (v > 0) defenderShips[el.getAttribute('data-sim-def-ship')] = v;
                });

                const defenderDefenses = {};
                document.querySelectorAll('[data-sim-def-defense]').forEach(function (el) {
                    const v = parseInt(el.value, 10) || 0;
                    if (v > 0) defenderDefenses[el.getAttribute('data-sim-def-defense')] = v;
                });

                const coords = getManualTargetCoords();
                const payload = {
                    iterations: parseInt(document.getElementById('iaSimIterations').value, 10) || 3,
                    attacker_weapon: parseInt(document.getElementById('sim_atk_weapon').value, 10) || 0,
                    attacker_shield: parseInt(document.getElementById('sim_atk_shield').value, 10) || 0,
                    attacker_armor: parseInt(document.getElementById('sim_atk_armor').value, 10) || 0,
                    attacker_hyperspace: parseInt(document.getElementById('sim_atk_hyperspace').value, 10) || 0,
                    attacker_class: document.getElementById('sim_atk_class').value || null,
                    defender_weapon: parseInt(document.getElementById('sim_def_weapon').value, 10) || 0,
                    defender_shield: parseInt(document.getElementById('sim_def_shield').value, 10) || 0,
                    defender_armor: parseInt(document.getElementById('sim_def_armor').value, 10) || 0,
                    defender_class: document.getElementById('sim_def_class').value || null,
                    defender_is_moon: document.getElementById('sim_def_moon').checked,
                    defender_metal: parseInt(document.getElementById('sim_def_metal').value, 10) || 0,
                    defender_crystal: parseInt(document.getElementById('sim_def_crystal').value, 10) || 0,
                    defender_deuterium: parseInt(document.getElementById('sim_def_deuterium').value, 10) || 0,
                    target_galaxy: coords ? coords.galaxy : 0,
                    target_system: coords ? coords.system : 0,
                    target_position: coords ? coords.position : 0,
                    attacker_units: attackerUnits,
                    defender_ships: defenderShips,
                    defender_defenses: defenderDefenses,
                };

                btn.disabled = true;
                btn.textContent = loca.running;

                fetch(runUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(payload),
                })
                .then(function (resp) { return resp.json().then(function (data) { return { ok: resp.ok, data: data }; }); })
                .then(function (res) {
                    if (!res.ok || res.data.status !== 'success') {
                        errBox.textContent = (res.data && res.data.message) ? res.data.message : loca.genericError;
                        errBox.style.display = 'block';
                        return;
                    }
                    renderResults(res.data.result);
                })
                .catch(function () {
                    errBox.textContent = loca.genericError;
                    errBox.style.display = 'block';
                })
                .finally(function () {
                    btn.disabled = false;
                    btn.textContent = loca.runButton;
                });
            }

            if (runBtnEl) {
                runBtnEl.addEventListener('click', runSimulation);
            }

            function renderResults(r) {
                lastSimResult = r;
                const wrap = document.getElementById('iaSimResults');
                wrap.style.display = 'block';

                const liveLaunch = buildLaunchFleetUrl();
                const launchUrl = liveLaunch.url || r.launch_dispatch_url || null;
                const launchHtml = launchUrl
                    ? '<a id="iaSimResultsDispatchBtn" href="' + esc(launchUrl) + '" class="ia-sim-outcome-dispatch-btn">' +
                        esc(loca.dispatchThisFleet) + ' &rarr;' +
                      '</a>'
                    : '';

                document.getElementById('iaSimOutcomeBar').innerHTML =
                    '<span class="ia-sim-pill is-win">' + esc(loca.attackerWins) + ': <strong>' + r.outcomes.attacker_win_pct + '%</strong></span>' +
                    '<span class="ia-sim-pill is-draw">' + esc(loca.draws) + ': <strong>' + r.outcomes.draw_pct + '%</strong></span>' +
                    '<span class="ia-sim-pill is-loss">' + esc(loca.defenderWins) + ': <strong>' + r.outcomes.defender_win_pct + '%</strong></span>' +
                    '<span class="ia-sim-meta">' + esc(loca.avgRounds) + ': <strong>' + r.avg_rounds + '</strong> &middot; ' +
                    esc(loca.supremacy) + ': <strong>1:' + r.supremacy_ratio + '</strong> (' + r.iterations + 'x ' + esc(r.engine) + ')</span>' +
                    launchHtml;

                const profitNoDebrisCls = r.profit.without_debris >= 0 ? 'is-pos' : 'is-neg';
                const profitWithDebrisCls = r.profit.with_debris >= 0 ? 'is-pos' : 'is-neg';

                document.getElementById('iaSimCards').innerHTML =
                    '<div class="ia-sim-card">' +
                        '<div class="ia-sim-card-label">' + esc(loca.expectedLoot) + '</div>' +
                        '<div class="ia-sim-card-val">' + fmt(r.loot.total) + '</div>' +
                        '<div class="ia-sim-card-sub">M: ' + fmt(r.loot.metal) + ' / C: ' + fmt(r.loot.crystal) + ' / D: ' + fmt(r.loot.deuterium) + '</div>' +
                        '<div class="ia-sim-card-sub">' + esc(loca.scShort) + ': ' + fmt(r.loot.small_cargos_needed) + ' &middot; ' + esc(loca.lcShort) + ': ' + fmt(r.loot.large_cargos_needed) + '</div>' +
                    '</div>' +
                    '<div class="ia-sim-card">' +
                        '<div class="ia-sim-card-label">' + esc(loca.debrisField) + '</div>' +
                        '<div class="ia-sim-card-val">' + fmt(r.debris.total) + '</div>' +
                        '<div class="ia-sim-card-sub">M: ' + fmt(r.debris.metal) + ' / C: ' + fmt(r.debris.crystal) + (r.debris.deuterium > 0 ? ' / D: ' + fmt(r.debris.deuterium) : '') + '</div>' +
                        '<div class="ia-sim-card-sub">' + esc(loca.recyclers) + ': <strong>' + fmt(r.debris.recyclers_needed) + '</strong> &middot; ' + esc(loca.moonChance) + ': <strong>' + r.moon_chance + '%</strong></div>' +
                        '<div id="iaSimDebrisRecycleSlot">' + renderRecycleActionHtml(r.debris) + '</div>' +
                    '</div>' +
                    '<div class="ia-sim-card">' +
                        '<div class="ia-sim-card-label">' + esc(loca.losses) + '</div>' +
                        '<div class="ia-sim-card-val">' + esc(loca.attackerShort) + ': ' + fmt(r.attacker_loss.total) + '</div>' +
                        '<div class="ia-sim-card-sub">' + esc(loca.defenderShort) + ': ' + fmt(r.defender_loss.total) + '</div>' +
                    '</div>' +
                    '<div class="ia-sim-card">' +
                        '<div class="ia-sim-card-label">' + esc(loca.netProfit) + '</div>' +
                        '<div class="ia-sim-card-val ' + profitWithDebrisCls + '">' + signedFmt(r.profit.with_debris) + '</div>' +
                        '<div class="ia-sim-card-sub">' + esc(loca.withDebris) + '</div>' +
                        '<div class="ia-sim-card-sub ' + profitNoDebrisCls + '">' + esc(loca.lootOnly) + ': ' + signedFmt(r.profit.without_debris) + '</div>' +
                    '</div>';

                fillBreakdown('#iaSimAtkBreakdown tbody', r.attacker_breakdown);
                fillBreakdown('#iaSimDefBreakdown tbody', r.defender_breakdown);

                const roundsWrap = document.getElementById('iaSimRoundsWrap');
                const roundsBody = document.querySelector('#iaSimRoundsTable tbody');
                if (r.sample_rounds && r.sample_rounds.length > 0) {
                    roundsWrap.style.display = 'block';
                    roundsBody.innerHTML = r.sample_rounds.map(function (rd) {
                        return '<tr>' +
                            '<td>' + rd.round + '</td>' +
                            '<td>' + fmt(rd.attacker_shots) + '</td>' +
                            '<td>' + fmt(rd.attacker_damage) + ' (' + fmt(rd.defender_absorbed) + ')</td>' +
                            '<td>' + fmt(rd.defender_shots) + '</td>' +
                            '<td>' + fmt(rd.defender_damage) + ' (' + fmt(rd.attacker_absorbed) + ')</td>' +
                            '<td>' + fmt(rd.attacker_ships) + ' vs ' + fmt(rd.defender_units) + '</td>' +
                        '</tr>';
                    }).join('');
                } else {
                    roundsWrap.style.display = 'none';
                }

                if (r.raid_waves) {
                    renderWavePlan(r.raid_waves);
                }
            }

            function fillBreakdown(selector, rows) {
                const tbody = document.querySelector(selector);
                if (!rows || rows.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#8fb3d1;">' + esc(loca.none) + '</td></tr>';
                    return;
                }
                tbody.innerHTML = rows.map(function (row) {
                    return '<tr>' +
                        '<td>' + esc(row.title) + '</td>' +
                        '<td style="text-align:right;">' + fmt(row.start) + '</td>' +
                        '<td style="text-align:right;color:#8be38b;">' + fmt(row.survived) + '</td>' +
                        '<td style="text-align:right;color:#ff9b85;">' + fmt(row.lost) + '</td>' +
                    '</tr>';
                }).join('');
            }
        })();
    </script>
@endsection
