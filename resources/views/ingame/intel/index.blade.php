@extends('ingame.layouts.main')

@section('content')
    @php
        $summary = $board['summary'];
        $targets = $board['targets'];
        $sort = $board['sort'];
        $dir = $board['dir'];
        $filters = $board['filters'];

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

        $sortUrl = static function (string $column) use ($sort, $dir, $filters): string {
            $defaultDir = in_array($column, ['age', 'diplomacy', 'fleet', 'defense', 'coords'], true) ? 'asc' : 'desc';
            $nextDir = ($sort === $column) ? ($dir === 'asc' ? 'desc' : 'asc') : $defaultDir;

            $params = array_filter([
                'sort' => $column,
                'dir' => $nextDir,
                'search' => $filters['search'] !== '' ? $filters['search'] : null,
                'diplomacy' => $filters['diplomacy'] !== 'all' ? $filters['diplomacy'] : null,
                'activity' => $filters['activity'] !== 'all' ? $filters['activity'] : null,
                'undefended_only' => $filters['undefended_only'] ? '1' : null,
                'min_loot' => $filters['min_loot'] > 0 ? $filters['min_loot'] : null,
                'max_age_hours' => $filters['max_age_hours'] > 0 ? $filters['max_age_hours'] : null,
            ], static fn ($v): bool => $v !== null);

            return route('intel.index', $params);
        };

        $sortArrow = static function (string $column) use ($sort, $dir): string {
            if ($sort !== $column) {
                return '';
            }

            return $dir === 'asc' ? ' ▲' : ' ▼';
        };

        $hasActiveFilters = $filters['search'] !== ''
            || $filters['diplomacy'] !== 'all'
            || $filters['activity'] !== 'all'
            || $filters['undefended_only']
            || $filters['min_loot'] > 0
            || $filters['max_age_hours'] > 0;
    @endphp

    <div id="intelcomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-intel" style="background-image:url(/img/iron-armada/banners/galaxy.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.intel.title') }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.intel.title') }}</h2>
                    </div>
                    <div class="content ia-intel-wrap">
                        {{-- Meta & Launch Context Bar --}}
                        <div class="ia-intel-meta-bar">
                            <span>
                                {{ __('t_ingame.intel.launch_origin') }}:
                                <strong>{{ $summary['current_planet_name'] }} [{{ $summary['current_planet_coords'] }}]@if ($summary['current_planet_is_moon']) (M)@endif</strong>
                            </span>
                            <span>
                                {{ __('t_ingame.intel.probes_ready') }}:
                                <strong id="iaIntelProbes">{{ number_format($summary['probes_available']) }}</strong>
                                <span class="ia-intel-muted">({{ $summary['probes_per_mission'] }}/{{ __('t_ingame.intel.per_scan') }})</span>
                                &middot;
                                {{ __('t_ingame.intel.fleet_slots') }}:
                                <strong id="iaIntelSlots">{{ $summary['used_slots'] }}/{{ $summary['max_slots'] }}</strong>
                                &middot;
                                {{ __('t_ingame.intel.loot_rate') }}:
                                <strong>{{ $summary['loot_percentage'] }}%</strong>
                            </span>
                            <span class="ia-intel-meta-links">
                                <a href="{{ route('messages.index') }}" class="btn_blue ia-intel-nav-btn">{{ __('t_ingame.intel.back_to_messages') }}</a>
                                <a href="{{ route('galaxy.index') }}" class="btn_blue ia-intel-nav-btn">{{ __('t_ingame.intel.open_galaxy') }}</a>
                            </span>
                        </div>

                        {{-- Summary KPI Strip --}}
                        <div class="ia-intel-kpi-grid">
                            <div class="ia-intel-kpi">
                                <div class="ia-intel-kpi-label">{{ __('t_ingame.intel.kpi_targets') }}</div>
                                <div class="ia-intel-kpi-val">
                                    {{ number_format($summary['filtered_targets']) }}
                                    @if ($hasActiveFilters)
                                        <span class="ia-intel-kpi-sub">/ {{ number_format($summary['total_targets']) }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="ia-intel-kpi">
                                <div class="ia-intel-kpi-label">{{ __('t_ingame.intel.kpi_lootable') }}</div>
                                <div class="ia-intel-kpi-val is-amber" title="{{ number_format($summary['total_lootable']) }}">
                                    {{ $formatShort($summary['total_lootable']) }}
                                </div>
                            </div>
                            <div class="ia-intel-kpi">
                                <div class="ia-intel-kpi-label">{{ __('t_ingame.intel.kpi_war_targets') }}</div>
                                <div class="ia-intel-kpi-val {{ $summary['war_targets'] > 0 ? 'is-war' : '' }}">
                                    {{ number_format($summary['war_targets']) }}
                                </div>
                            </div>
                            <div class="ia-intel-kpi">
                                <div class="ia-intel-kpi-label">{{ __('t_ingame.intel.kpi_soft_targets') }}</div>
                                <div class="ia-intel-kpi-val is-safe">
                                    {{ number_format($summary['undefended_targets']) }}
                                    <span class="ia-intel-kpi-sub">&middot; {{ number_format($summary['cold_targets']) }} {{ __('t_ingame.intel.cold_short') }}</span>
                                </div>
                            </div>
                        </div>

                        {{-- Filter & Sort Toolbar --}}
                        <form method="GET" action="{{ route('intel.index') }}" class="ia-admin-card ia-intel-filter-form">
                            <div class="ia-intel-filter-grid">
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_search') }}</span>
                                    <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('t_ingame.intel.filter_search_placeholder') }}">
                                </label>
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_diplomacy') }}</span>
                                    <select name="diplomacy">
                                        <option value="all" {{ $filters['diplomacy'] === 'all' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_all') }}</option>
                                        <option value="war" {{ $filters['diplomacy'] === 'war' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_war') }}</option>
                                        <option value="hostile_or_neutral" {{ $filters['diplomacy'] === 'hostile_or_neutral' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_hostile_neutral') }}</option>
                                        <option value="neutral" {{ $filters['diplomacy'] === 'neutral' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_neutral') }}</option>
                                        <option value="nap" {{ $filters['diplomacy'] === 'nap' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_nap') }}</option>
                                        <option value="allied" {{ $filters['diplomacy'] === 'allied' ? 'selected' : '' }}>{{ __('t_ingame.intel.dip_allied') }}</option>
                                    </select>
                                </label>
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_activity') }}</span>
                                    <select name="activity">
                                        <option value="all" {{ $filters['activity'] === 'all' ? 'selected' : '' }}>{{ __('t_ingame.intel.act_all') }}</option>
                                        <option value="cold" {{ $filters['activity'] === 'cold' ? 'selected' : '' }}>{{ __('t_ingame.intel.act_cold') }}</option>
                                        <option value="warm" {{ $filters['activity'] === 'warm' ? 'selected' : '' }}>{{ __('t_ingame.intel.act_warm') }}</option>
                                        <option value="hot" {{ $filters['activity'] === 'hot' ? 'selected' : '' }}>{{ __('t_ingame.intel.act_hot') }}</option>
                                        <option value="inactive" {{ $filters['activity'] === 'inactive' ? 'selected' : '' }}>{{ __('t_ingame.intel.act_inactive') }}</option>
                                    </select>
                                </label>
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_max_age') }}</span>
                                    <select name="max_age_hours">
                                        <option value="0" {{ $filters['max_age_hours'] === 0 ? 'selected' : '' }}>{{ __('t_ingame.intel.age_any') }}</option>
                                        <option value="6" {{ $filters['max_age_hours'] === 6 ? 'selected' : '' }}>{{ __('t_ingame.intel.age_6h') }}</option>
                                        <option value="24" {{ $filters['max_age_hours'] === 24 ? 'selected' : '' }}>{{ __('t_ingame.intel.age_24h') }}</option>
                                        <option value="72" {{ $filters['max_age_hours'] === 72 ? 'selected' : '' }}>{{ __('t_ingame.intel.age_72h') }}</option>
                                        <option value="168" {{ $filters['max_age_hours'] === 168 ? 'selected' : '' }}>{{ __('t_ingame.intel.age_7d') }}</option>
                                    </select>
                                </label>
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_min_loot') }}</span>
                                    <input type="number" name="min_loot" min="0" step="1000" value="{{ $filters['min_loot'] > 0 ? $filters['min_loot'] : '' }}" placeholder="0">
                                </label>
                                <label>
                                    <span>{{ __('t_ingame.intel.filter_sort') }}</span>
                                    <select name="sort">
                                        <option value="loot" {{ $sort === 'loot' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_loot') }}</option>
                                        <option value="activity" {{ $sort === 'activity' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_activity') }}</option>
                                        <option value="age" {{ $sort === 'age' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_age') }}</option>
                                        <option value="diplomacy" {{ $sort === 'diplomacy' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_diplomacy') }}</option>
                                        <option value="fleet" {{ $sort === 'fleet' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_fleet') }}</option>
                                        <option value="defense" {{ $sort === 'defense' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_defense') }}</option>
                                        <option value="coords" {{ $sort === 'coords' ? 'selected' : '' }}>{{ __('t_ingame.intel.sort_coords') }}</option>
                                    </select>
                                </label>
                            </div>
                            <div class="ia-intel-filter-footer">
                                <label class="ia-intel-checkbox">
                                    <input type="checkbox" name="undefended_only" value="1" {{ $filters['undefended_only'] ? 'checked' : '' }}>
                                    <span>{{ __('t_ingame.intel.filter_undefended') }}</span>
                                </label>
                                <div class="ia-intel-filter-actions">
                                    <input type="hidden" name="dir" value="{{ $dir }}">
                                    <button type="submit" class="btn_blue">{{ __('t_ingame.intel.apply_filters') }}</button>
                                    @if ($hasActiveFilters || $sort !== 'loot')
                                        <a href="{{ route('intel.index') }}" class="ia-intel-reset-link">{{ __('t_ingame.intel.reset_filters') }}</a>
                                    @endif
                                </div>
                            </div>
                        </form>

                        {{-- Live Re-spy Toast Banner --}}
                        <div id="iaIntelToast" class="ia-intel-toast" style="display:none;" role="status" aria-live="polite"></div>

                        {{-- Board Table or Empty State --}}
                        @if ($summary['total_targets'] === 0)
                            <div class="ia-admin-card ia-intel-empty">
                                <h3>{{ __('t_ingame.intel.empty_title') }}</h3>
                                <p>{{ __('t_ingame.intel.empty_desc') }}</p>
                                <a href="{{ route('galaxy.index') }}" class="btn_blue">{{ __('t_ingame.intel.open_galaxy') }}</a>
                            </div>
                        @elseif (count($targets) === 0)
                            <div class="ia-admin-card ia-intel-empty">
                                <h3>{{ __('t_ingame.intel.no_match_title') }}</h3>
                                <p>{{ __('t_ingame.intel.no_match_desc') }}</p>
                                <a href="{{ route('intel.index') }}" class="btn_blue">{{ __('t_ingame.intel.reset_filters') }}</a>
                            </div>
                        @else
                            <div class="ia-intel-table-wrap">
                                <table class="ia-admin-table ia-intel-table">
                                    <thead>
                                        <tr>
                                            <th>
                                                <a href="{{ $sortUrl('coords') }}">{{ __('t_ingame.intel.col_target') }}{{ $sortArrow('coords') }}</a>
                                            </th>
                                            <th>
                                                <a href="{{ $sortUrl('diplomacy') }}">{{ __('t_ingame.intel.col_commander') }}{{ $sortArrow('diplomacy') }}</a>
                                            </th>
                                            <th>
                                                <a href="{{ $sortUrl('activity') }}">{{ __('t_ingame.intel.col_activity') }}{{ $sortArrow('activity') }}</a>
                                                /
                                                <a href="{{ $sortUrl('age') }}">{{ __('t_ingame.intel.col_age') }}{{ $sortArrow('age') }}</a>
                                            </th>
                                            <th class="ia-intel-num">
                                                <a href="{{ $sortUrl('loot') }}">{{ __('t_ingame.intel.col_loot') }} ({{ $summary['loot_percentage'] }}%){{ $sortArrow('loot') }}</a>
                                            </th>
                                            <th class="ia-intel-num">
                                                <a href="{{ $sortUrl('fleet') }}">{{ __('t_ingame.intel.col_fleet') }}{{ $sortArrow('fleet') }}</a>
                                                /
                                                <a href="{{ $sortUrl('defense') }}">{{ __('t_ingame.intel.col_defense') }}{{ $sortArrow('defense') }}</a>
                                            </th>
                                            <th>{{ __('t_ingame.intel.col_actions') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($targets as $row)
                                            @php
                                                $rowDipClass = match ($row['diplomacy_status']) {
                                                    'war' => 'ia-intel-row-war',
                                                    'allied', 'own_alliance' => 'ia-intel-row-allied',
                                                    'nap' => 'ia-intel-row-nap',
                                                    default => '',
                                                };
                                                $badgeCss = match ($row['diplomacy_status']) {
                                                    'war' => 'is-war',
                                                    'allied', 'own_alliance' => 'is-allied',
                                                    'nap' => 'is-nap',
                                                    default => '',
                                                };
                                                $statusAbbr = match ($row['player_status']) {
                                                    'vacation' => 'v',
                                                    'longinactive' => 'I',
                                                    'inactive' => 'i',
                                                    default => null,
                                                };
                                            @endphp
                                            <tr class="{{ $rowDipClass }}">
                                                <td>
                                                    <div class="ia-intel-target-name">
                                                        <strong>{{ $row['planet_name'] }}</strong>
                                                        @if ($row['is_moon'])
                                                            <span class="ia-intel-moon-pill">{{ __('t_ingame.intel.moon_short') }}</span>
                                                        @endif
                                                    </div>
                                                    <div class="ia-intel-subline">
                                                        <a href="{{ $row['galaxy_url'] }}" class="ia-intel-coords">[{{ $row['coords'] }}]</a>
                                                        @if ($row['scans_count'] > 1)
                                                            <span class="ia-intel-scans-pill" title="{{ __('t_ingame.intel.scans_tracked_hint') }}">{{ $row['scans_count'] }}x</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="ia-intel-commander">
                                                        @if ($row['profile_url'])
                                                            <a href="{{ $row['profile_url'] }}" class="ia-intel-player-link">{{ $row['player_name'] }}</a>
                                                        @else
                                                            <span>{{ $row['player_name'] }}</span>
                                                        @endif
                                                        @if ($statusAbbr !== null)
                                                            <span class="ia-intel-status-pill is-{{ $row['player_status'] }}">({{ $statusAbbr }})</span>
                                                        @endif
                                                    </div>
                                                    <div class="ia-intel-subline">
                                                        @if ($row['alliance_tag'])
                                                            <span class="ia-intel-ally-tag">[{{ $row['alliance_tag'] }}]</span>
                                                        @endif
                                                        @if ($row['diplomacy_badge'])
                                                            <span class="ia-dip-badge {{ $badgeCss }}">{{ $row['diplomacy_badge'] }}</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td>
                                                    <div>
                                                        <span class="ia-intel-act-pill is-{{ $row['activity_bucket'] }}">
                                                            {{ $row['activity_label'] }}
                                                        </span>
                                                    </div>
                                                    <div class="ia-intel-subline ia-intel-age" title="{{ $row['scanned_at_utc'] }}">
                                                        {{ $row['age_formatted'] }} {{ __('t_ingame.intel.ago') }}
                                                    </div>
                                                </td>
                                                <td class="ia-intel-num">
                                                    <div class="ia-intel-loot-total" title="{{ number_format($row['loot_total']) }}">
                                                        {{ $formatShort($row['loot_total']) }}
                                                    </div>
                                                    <div class="ia-intel-res-split" title="{{ __('t_ingame.intel.res_breakdown_title', ['m' => number_format($row['metal']), 'c' => number_format($row['crystal']), 'd' => number_format($row['deuterium'])]) }}">
                                                        <span class="ia-res-m">{{ $formatShort($row['metal']) }}</span>
                                                        /
                                                        <span class="ia-res-c">{{ $formatShort($row['crystal']) }}</span>
                                                        /
                                                        <span class="ia-res-d">{{ $formatShort($row['deuterium']) }}</span>
                                                    </div>
                                                </td>
                                                <td class="ia-intel-num">
                                                    @if ($row['is_undefended'])
                                                        <span class="ia-intel-clear-pill">{{ __('t_ingame.intel.undefended_badge') }}</span>
                                                    @else
                                                        <div class="ia-intel-mil-line">
                                                            <span class="ia-intel-muted">{{ __('t_ingame.intel.fleet_abbr') }}:</span>
                                                            @if ($row['fleet_value'] === null)
                                                                <span class="ia-intel-unscanned">?</span>
                                                            @else
                                                                <span class="{{ $row['fleet_value'] === 0 ? 'ia-intel-zero' : 'ia-intel-threat' }}" title="{{ number_format($row['fleet_value']) }}">{{ $formatShort($row['fleet_value']) }}</span>
                                                            @endif
                                                        </div>
                                                        <div class="ia-intel-mil-line">
                                                            <span class="ia-intel-muted">{{ __('t_ingame.intel.defense_abbr') }}:</span>
                                                            @if ($row['defense_value'] === null)
                                                                <span class="ia-intel-unscanned">?</span>
                                                            @else
                                                                <span class="{{ $row['defense_value'] === 0 ? 'ia-intel-zero' : 'ia-intel-threat' }}" title="{{ number_format($row['defense_value']) }}">{{ $formatShort($row['defense_value']) }}</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </td>
                                                <td>
                                                    <div class="ia-intel-actions">
                                                        <button type="button"
                                                                class="ia-intel-act-btn is-spy js-intel-respy"
                                                                data-galaxy="{{ $row['galaxy'] }}"
                                                                data-system="{{ $row['system'] }}"
                                                                data-position="{{ $row['position'] }}"
                                                                data-type="{{ $row['planet_type'] }}"
                                                                data-coords="{{ $row['coords'] }}">
                                                            {{ __('t_ingame.intel.btn_respy') }}
                                                        </button>
                                                        <a href="{{ $row['raid_lc_url'] }}"
                                                           class="ia-intel-act-btn is-raid"
                                                           title="{{ __('t_ingame.intel.btn_raid_lc_title', ['count' => max(1, $row['large_cargos_needed'])]) }}">
                                                            {{ max(1, $row['large_cargos_needed']) }} {{ __('t_ingame.intel.lc_short') }}
                                                        </a>
                                                        <a href="{{ $row['raid_sc_url'] }}"
                                                           class="ia-intel-act-btn is-raid"
                                                           title="{{ __('t_ingame.intel.btn_raid_sc_title', ['count' => max(1, $row['small_cargos_needed'])]) }}">
                                                            {{ max(1, $row['small_cargos_needed']) }} {{ __('t_ingame.intel.sc_short') }}
                                                        </a>
                                                        <a href="{{ $row['simulate_url'] }}" class="ia-intel-act-btn">
                                                            {{ __('t_ingame.intel.btn_simulate') }}
                                                        </a>
                                                        <a href="{{ $row['flight_calc_url'] }}" class="ia-intel-act-btn">
                                                            {{ __('t_ingame.intel.btn_calc') }}
                                                        </a>
                                                        <a href="{{ $row['share_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-muted" title="{{ __('t_ingame.intel.btn_report_title') }}">
                                                            {{ __('t_ingame.intel.btn_report') }}
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        (function () {
            const spyUrl = @json(route('fleet.dispatch.sendminifleet'));
            let csrfToken = @json(csrf_token());
            let probesAvailable = {{ (int)$summary['probes_available'] }};
            const probesPerMission = {{ (int)$summary['probes_per_mission'] }};
            let usedSlots = {{ (int)$summary['used_slots'] }};
            const maxSlots = {{ (int)$summary['max_slots'] }};

            const labels = {
                sending: @json(__('t_ingame.intel.respy_sending')),
                sent: @json(__('t_ingame.intel.respy_sent')),
                retry: @json(__('t_ingame.intel.btn_respy')),
                networkError: @json(__('t_ingame.intel.respy_error')),
                sentPrefix: @json(__('t_ingame.intel.respy_toast_sent')),
            };

            const toastEl = document.getElementById('iaIntelToast');
            const probesEl = document.getElementById('iaIntelProbes');
            const slotsEl = document.getElementById('iaIntelSlots');

            function showToast(msg, ok) {
                if (!toastEl) return;
                toastEl.textContent = msg;
                toastEl.className = 'ia-intel-toast ' + (ok ? 'is-ok' : 'is-err');
                toastEl.style.display = 'block';
            }

            document.querySelectorAll('.js-intel-respy').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled) return;
                    const coords = btn.dataset.coords || '';
                    btn.disabled = true;
                    btn.textContent = labels.sending;

                    const body = new URLSearchParams({
                        _token: csrfToken,
                        mission: '6',
                        galaxy: btn.dataset.galaxy || '1',
                        system: btn.dataset.system || '1',
                        position: btn.dataset.position || '1',
                        type: btn.dataset.type || '1',
                        shipCount: String(probesPerMission),
                        speed: '10',
                    });

                    fetch(spyUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: body.toString(),
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            if (data && data.newAjaxToken) {
                                csrfToken = data.newAjaxToken;
                            }
                            const resp = data && data.response ? data.response : null;
                            if (resp && resp.success) {
                                btn.textContent = labels.sent;
                                btn.classList.add('is-done');
                                probesAvailable = Math.max(0, probesAvailable - probesPerMission);
                                usedSlots = Math.min(maxSlots, usedSlots + 1);
                                if (probesEl) probesEl.textContent = probesAvailable.toLocaleString();
                                if (slotsEl) slotsEl.textContent = usedSlots + '/' + maxSlots;
                                showToast(labels.sentPrefix + ' [' + coords + ']: ' + (resp.message || labels.sent), true);
                            } else {
                                btn.disabled = false;
                                btn.textContent = labels.retry;
                                showToast('[' + coords + '] ' + (resp && resp.message ? resp.message : labels.networkError), false);
                            }
                        })
                        .catch(function () {
                            btn.disabled = false;
                            btn.textContent = labels.retry;
                            showToast('[' + coords + '] ' + labels.networkError, false);
                        });
                });
            });
        })();
    </script>
@endsection
