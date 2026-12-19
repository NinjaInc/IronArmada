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
                                <a class="btn_blue" href="{{ route('fleet.index', [
                                    'galaxy' => $prefill['galaxy'],
                                    'system' => $prefill['system'],
                                    'position' => $prefill['position'],
                                    'type' => $prefill['planet_type'],
                                    'mission' => 1,
                                ]) }}">{{ __('t_ingame.simulator.launch_attack') }}</a>
                            </div>
                        @endif

                        <div class="ia-sim-toolbar">
                            <div class="ia-sim-toolbar-group">
                                <button type="button" id="iaSimLoadPlanetBtn" class="btn_blue">{{ __('t_ingame.simulator.load_planet_fleet') }}</button>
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
                            </div>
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
            'moonChance' => __('t_ingame.simulator.moon_chance'),
            'lootOnly' => __('t_ingame.simulator.profit_loot_only'),
            'withDebris' => __('t_ingame.simulator.profit_with_debris'),
            'attackerShort' => __('t_ingame.simulator.attacker'),
            'defenderShort' => __('t_ingame.simulator.defender'),
            'scShort' => __('t_ingame.messages.spy_small_cargo_short'),
            'lcShort' => __('t_ingame.messages.spy_large_cargo_short'),
            'genericError' => __('t_ingame.simulator.error_generic'),
            'none' => '—',
        ];
    @endphp

    <script type="text/javascript">
        (function () {
            const planetShips = @json($attacker_defaults['planet_ships']);
            const runUrl = @json(route('simulator.run'));
            const csrfToken = @json(csrf_token());
            const loca = @json($simLoca);

            function fmt(n) {
                return Number(n || 0).toLocaleString();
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

            document.getElementById('iaSimLoadPlanetBtn').addEventListener('click', function () {
                document.querySelectorAll('[data-sim-atk-ship]').forEach(function (input) {
                    const key = input.getAttribute('data-sim-atk-ship');
                    input.value = planetShips[key] ? planetShips[key] : 0;
                });
            });

            document.getElementById('iaSimClearBtn').addEventListener('click', function () {
                document.querySelectorAll('[data-sim-atk-ship], [data-sim-def-ship], [data-sim-def-defense]').forEach(function (input) {
                    input.value = 0;
                });
                document.getElementById('sim_def_metal').value = 0;
                document.getElementById('sim_def_crystal').value = 0;
                document.getElementById('sim_def_deuterium').value = 0;
                document.getElementById('iaSimResults').style.display = 'none';
                document.getElementById('iaSimError').style.display = 'none';
            });

            document.getElementById('iaSimRunBtn').addEventListener('click', function () {
                const btn = this;
                const errBox = document.getElementById('iaSimError');
                errBox.style.display = 'none';

                const attackerUnits = {};
                document.querySelectorAll('[data-sim-atk-ship]').forEach(function (el) {
                    const v = parseInt(el.value, 10) || 0;
                    if (v > 0) attackerUnits[el.getAttribute('data-sim-atk-ship')] = v;
                });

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
            });

            function renderResults(r) {
                const wrap = document.getElementById('iaSimResults');
                wrap.style.display = 'block';

                document.getElementById('iaSimOutcomeBar').innerHTML =
                    '<span class="ia-sim-pill is-win">' + esc(loca.attackerWins) + ': <strong>' + r.outcomes.attacker_win_pct + '%</strong></span>' +
                    '<span class="ia-sim-pill is-draw">' + esc(loca.draws) + ': <strong>' + r.outcomes.draw_pct + '%</strong></span>' +
                    '<span class="ia-sim-pill is-loss">' + esc(loca.defenderWins) + ': <strong>' + r.outcomes.defender_win_pct + '%</strong></span>' +
                    '<span class="ia-sim-meta">' + esc(loca.avgRounds) + ': <strong>' + r.avg_rounds + '</strong> &middot; ' +
                    esc(loca.supremacy) + ': <strong>1:' + r.supremacy_ratio + '</strong> (' + r.iterations + 'x ' + esc(r.engine) + ')</span>';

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
