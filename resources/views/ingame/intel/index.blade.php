@extends('ingame.layouts.main')

@section('content')
    @php
        $scope = $board['scope'];
        $isAllianceScope = $scope === \OGame\Services\EspionageIntelService::SCOPE_ALLIANCE;
        $viewerAlliance = $board['viewer_alliance'];
        $filteredTargetAlliance = $board['filtered_target_alliance'] ?? null;
        $tabCounts = $board['tab_counts'];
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

        $sortUrl = static function (string $column) use ($scope, $sort, $dir, $filters): string {
            $defaultDir = in_array($column, ['age', 'diplomacy', 'fleet', 'defense', 'coords'], true) ? 'asc' : 'desc';
            $nextDir = ($sort === $column) ? ($dir === 'asc' ? 'desc' : 'asc') : $defaultDir;

            $params = array_filter([
                'scope' => $scope !== 'personal' ? $scope : null,
                'sort' => $column,
                'dir' => $nextDir,
                'search' => $filters['search'] !== '' ? $filters['search'] : null,
                'diplomacy' => $filters['diplomacy'] !== 'all' ? $filters['diplomacy'] : null,
                'activity' => $filters['activity'] !== 'all' ? $filters['activity'] : null,
                'undefended_only' => $filters['undefended_only'] ? '1' : null,
                'stale_only' => $filters['stale_only'] ? '1' : null,
                'min_loot' => $filters['min_loot'] > 0 ? $filters['min_loot'] : null,
                'max_age_hours' => $filters['max_age_hours'] > 0 ? $filters['max_age_hours'] : null,
                'target_alliance' => ($filters['target_alliance'] ?? 0) > 0 ? $filters['target_alliance'] : null,
            ], static fn ($v): bool => $v !== null);

            return route('intel.index', $params);
        };

        $tabUrl = static function (string $targetScope) use ($filters): string {
            $params = array_filter([
                'scope' => $targetScope !== 'personal' ? $targetScope : null,
                'diplomacy' => $filters['diplomacy'] === 'war' ? 'war' : null,
                'target_alliance' => ($filters['target_alliance'] ?? 0) > 0 ? $filters['target_alliance'] : null,
            ], static fn ($v): bool => $v !== null);

            return route('intel.index', $params);
        };

        $sortArrow = static function (string $column) use ($sort, $dir): string {
            if ($sort !== $column) {
                return '';
            }

            return $dir === 'asc' ? ' ▲' : ' ▼';
        };

        $resetUrl = $isAllianceScope
            ? route('intel.index', ['scope' => 'alliance'])
            : route('intel.index');

        $clearTargetAllianceUrl = route('intel.index', array_filter([
            'scope' => $isAllianceScope ? 'alliance' : null,
            'diplomacy' => $filters['diplomacy'] !== 'all' ? $filters['diplomacy'] : null,
        ], static fn ($v): bool => $v !== null));

        $stalePresetUrl = $filters['stale_only']
            ? route('intel.index', array_filter([
                'scope' => $isAllianceScope ? 'alliance' : null,
                'diplomacy' => $filters['diplomacy'] !== 'all' ? $filters['diplomacy'] : null,
                'target_alliance' => ($filters['target_alliance'] ?? 0) > 0 ? $filters['target_alliance'] : null,
            ], static fn ($v): bool => $v !== null))
            : route('intel.index', array_filter([
                'scope' => $isAllianceScope ? 'alliance' : null,
                'diplomacy' => $filters['diplomacy'] !== 'all' ? $filters['diplomacy'] : null,
                'target_alliance' => ($filters['target_alliance'] ?? 0) > 0 ? $filters['target_alliance'] : null,
                'stale_only' => '1',
                'sort' => 'age',
                'dir' => 'desc',
            ], static fn ($v): bool => $v !== null));

        $hasActiveFilters = $filters['search'] !== ''
            || $filters['diplomacy'] !== 'all'
            || $filters['activity'] !== 'all'
            || $filters['undefended_only']
            || $filters['stale_only']
            || $filters['min_loot'] > 0
            || $filters['max_age_hours'] > 0
            || ($filters['target_alliance'] ?? 0) > 0;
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
                        {{-- Board Scope Tabs: Personal vs Alliance Shared Intel --}}
                        <div class="ia-intel-tabs">
                            <a href="{{ $tabUrl('personal') }}"
                               class="ia-intel-tab {{ !$isAllianceScope ? 'is-active' : '' }}">
                                {{ __('t_ingame.intel.tab_personal') }}
                                <span class="ia-intel-tab-count">{{ number_format($tabCounts['personal']) }}</span>
                            </a>
                            <a href="{{ $tabUrl('alliance') }}"
                               class="ia-intel-tab {{ $isAllianceScope ? 'is-active' : '' }}">
                                {{ __('t_ingame.intel.tab_alliance') }}
                                @if ($viewerAlliance !== null)
                                    <span class="ia-intel-tab-tag">[{{ $viewerAlliance['tag'] }}]</span>
                                @endif
                                <span id="iaIntelAllianceCount" class="ia-intel-tab-count">{{ number_format($tabCounts['alliance']) }}</span>
                                @if (($tabCounts['alliance_refreshable'] ?? 0) > 0)
                                    <span id="iaIntelTabRefreshBadge"
                                          class="ia-intel-tab-fresh-pill"
                                          title="{{ __('t_ingame.intel.tab_refreshable_title', ['count' => $tabCounts['alliance_refreshable']]) }}">
                                        +{{ number_format($tabCounts['alliance_refreshable']) }}
                                    </span>
                                @endif
                            </a>
                        </div>

                        {{-- Meta & Launch Context Bar --}}
                        <div class="ia-intel-meta-bar">
                            <span>
                                {{ __('t_ingame.intel.launch_origin') }}:
                                <strong>{{ $summary['current_planet_name'] }} [{{ $summary['current_planet_coords'] }}]@if ($summary['current_planet_is_moon']) (M)@endif</strong>
                            </span>
                            <span>
                                {{ __('t_ingame.intel.probes_ready') }}:
                                <strong id="iaIntelProbes">{{ number_format($summary['probes_available']) }}</strong>
                                <span class="ia-intel-muted">(<span id="iaIntelProbesPerScan">{{ $summary['probes_per_mission'] }}</span>/{{ __('t_ingame.intel.per_scan') }})</span>
                                &middot;
                                {{ __('t_ingame.intel.fleet_slots') }}:
                                <strong id="iaIntelSlots">{{ $summary['used_slots'] }}/{{ $summary['max_slots'] }}</strong>
                                &middot;
                                {{ __('t_ingame.intel.loot_rate') }}:
                                <strong>{{ $summary['loot_percentage'] }}%</strong>
                            </span>
                            <span class="ia-intel-meta-links">
                                <a href="{{ route('wars.index') }}" class="btn_blue ia-intel-nav-btn {{ $summary['war_targets'] > 0 || $filters['diplomacy'] === 'war' ? 'ia-war-intel-header-btn' : '' }}">{{ __('t_ingame.intel.open_war_room') }}</a>
                                <a href="{{ route('messages.index') }}" class="btn_blue ia-intel-nav-btn">{{ __('t_ingame.intel.back_to_messages') }}</a>
                                <a href="{{ route('galaxy.index') }}" class="btn_blue ia-intel-nav-btn">{{ __('t_ingame.intel.open_galaxy') }}</a>
                            </span>
                        </div>

                        {{-- Inline Quick-Spy Probe Preference Bar --}}
                        <div class="ia-intel-probe-pref-bar">
                            <span class="ia-intel-probe-pref-label">{{ __('t_ingame.intel.quick_spy_probes_label') }}:</span>
                            <div class="ia-intel-probe-presets">
                                @foreach ([1, 3, 5, 10] as $presetProbes)
                                    <button type="button"
                                            class="ia-intel-probe-preset js-intel-probe-preset {{ (int)$summary['probes_per_mission'] === $presetProbes ? 'is-active' : '' }}"
                                            data-probes="{{ $presetProbes }}">
                                        {{ $presetProbes }}
                                    </button>
                                @endforeach
                            </div>
                            <input type="number"
                                   id="iaIntelProbeCountInput"
                                   class="ia-intel-probe-input"
                                   min="1"
                                   max="{{ \OGame\Services\EspionageIntelService::MAX_PROBE_COUNT }}"
                                   value="{{ (int)$summary['probes_per_mission'] }}"
                                   aria-label="{{ __('t_ingame.intel.quick_spy_probes_label') }}">
                            <button type="button" id="iaIntelSaveProbesBtn" class="ia-intel-act-btn is-spy">
                                {{ __('t_ingame.intel.save_probes_btn') }}
                            </button>
                            <span class="ia-intel-muted ia-intel-probe-hint">{{ __('t_ingame.intel.quick_spy_probes_hint') }}</span>
                        </div>

                        @if ($isAllianceScope && $viewerAlliance === null)
                            <div class="ia-admin-card ia-intel-empty">
                                <h3>{{ __('t_ingame.intel.no_alliance_title') }}</h3>
                                <p>{{ __('t_ingame.intel.no_alliance_desc') }}</p>
                                <a href="{{ route('alliance.index') }}" class="btn_blue">{{ __('t_ingame.intel.open_alliance') }}</a>
                            </div>
                        @else
                            @if ($isAllianceScope && $viewerAlliance !== null)
                                <div class="ia-intel-alliance-banner">
                                    <strong>[{{ $viewerAlliance['tag'] }}] {{ $viewerAlliance['name'] }}</strong>
                                    &mdash; {{ __('t_ingame.intel.alliance_banner_desc') }}
                                </div>
                                @if (($summary['visible_refreshable_shared_targets'] ?? 0) > 0)
                                    <div id="iaIntelRefreshBanner" class="ia-intel-refresh-banner">
                                        <div class="ia-intel-refresh-info">
                                            <span class="ia-intel-refresh-badge-label">{{ __('t_ingame.intel.refresh_banner_label') }}</span>
                                            <span>{{ __('t_ingame.intel.refresh_banner_desc', ['count' => $summary['visible_refreshable_shared_targets']]) }}</span>
                                        </div>
                                        <button type="button"
                                                id="iaIntelRefreshAllBtn"
                                                class="ia-intel-act-btn is-refresh"
                                                data-refresh-count="{{ (int)$summary['visible_refreshable_shared_targets'] }}">
                                            {{ __('t_ingame.intel.refresh_all_btn', ['count' => $summary['visible_refreshable_shared_targets']]) }}
                                        </button>
                                    </div>
                                @endif
                            @endif

                            @if ($filteredTargetAlliance !== null)
                                <div class="ia-intel-war-opponent-banner">
                                    <span>
                                        {{ __('t_ingame.intel.filtering_opponent') }}:
                                        <strong>[{{ $filteredTargetAlliance['tag'] }}] {{ $filteredTargetAlliance['name'] }}</strong>
                                    </span>
                                    <span class="ia-intel-meta-links">
                                        <a href="{{ $clearTargetAllianceUrl }}" class="ia-intel-act-btn is-muted">{{ __('t_ingame.intel.clear_opponent_filter') }}</a>
                                        <a href="{{ route('wars.index') }}" class="ia-intel-act-btn is-raid">&larr; {{ __('t_ingame.intel.open_war_room') }}</a>
                                    </span>
                                </div>
                            @endif

                            {{-- Summary KPI Strip --}}
                            <div class="ia-intel-kpi-grid">
                                <div class="ia-intel-kpi">
                                    <div class="ia-intel-kpi-label">{{ $isAllianceScope ? __('t_ingame.intel.kpi_alliance_targets') : __('t_ingame.intel.kpi_targets') }}</div>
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
                                @if ($isAllianceScope)
                                    <input type="hidden" name="scope" value="alliance">
                                @endif
                                @if (($filters['target_alliance'] ?? 0) > 0)
                                    <input type="hidden" name="target_alliance" value="{{ $filters['target_alliance'] }}">
                                @endif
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
                                    <div class="ia-intel-filter-toggles">
                                        <label class="ia-intel-checkbox">
                                            <input type="checkbox" name="undefended_only" value="1" {{ $filters['undefended_only'] ? 'checked' : '' }}>
                                            <span>{{ __('t_ingame.intel.filter_undefended') }}</span>
                                        </label>
                                        <label class="ia-intel-checkbox">
                                            <input type="checkbox" name="stale_only" value="1" {{ $filters['stale_only'] ? 'checked' : '' }}>
                                            <span>{{ __('t_ingame.intel.filter_stale_only') }}</span>
                                        </label>
                                        <a href="{{ $stalePresetUrl }}"
                                           class="ia-intel-stale-preset-btn {{ $filters['stale_only'] ? 'is-active' : '' }}">
                                            {{ __('t_ingame.intel.stale_preset_btn', ['count' => $summary['stale_targets']]) }}
                                        </a>
                                    </div>
                                    <div class="ia-intel-filter-actions">
                                        <input type="hidden" name="dir" value="{{ $dir }}">
                                        <button type="submit" class="btn_blue">{{ __('t_ingame.intel.apply_filters') }}</button>
                                        @if ($hasActiveFilters || $sort !== 'loot')
                                            <a href="{{ $resetUrl }}" class="ia-intel-reset-link">{{ __('t_ingame.intel.reset_filters') }}</a>
                                        @endif
                                    </div>
                                </div>
                            </form>

                            {{-- Inline Share-to-Alliance Drawer (shown when clicking Share on My Intel) --}}
                            @if (!$isAllianceScope && $viewerAlliance !== null)
                                <div id="iaIntelShareDrawer" class="ia-admin-card ia-intel-share-drawer" style="display:none;">
                                    <div class="ia-intel-share-head">
                                        <strong>
                                            {{ __('t_ingame.intel.share_drawer_title', ['tag' => $viewerAlliance['tag']]) }}:
                                            <span id="iaShareTargetLabel"></span>
                                        </strong>
                                        <button type="button" id="iaShareCloseBtn" class="ia-intel-act-btn is-muted">{{ __('t_ingame.intel.cancel') }}</button>
                                    </div>
                                    <div class="ia-intel-share-grid">
                                        <label>
                                            <span>{{ __('t_ingame.intel.share_ttl_label') }}</span>
                                            <select id="iaShareTtl">
                                                <option value="24">{{ __('t_ingame.intel.ttl_24h') }}</option>
                                                <option value="48" selected>{{ __('t_ingame.intel.ttl_48h') }}</option>
                                                <option value="72">{{ __('t_ingame.intel.ttl_72h') }}</option>
                                                <option value="168">{{ __('t_ingame.intel.ttl_7d') }}</option>
                                            </select>
                                        </label>
                                        <label class="ia-intel-share-note-field">
                                            <span>{{ __('t_ingame.intel.share_note_label') }}</span>
                                            <input type="text" id="iaShareNote" maxlength="160" placeholder="{{ __('t_ingame.intel.share_note_placeholder') }}">
                                        </label>
                                        <div class="ia-intel-share-submit">
                                            <input type="hidden" id="iaShareReportId" value="">
                                            <button type="button" id="iaShareConfirmBtn" class="btn_blue">{{ __('t_ingame.intel.share_confirm_btn') }}</button>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            {{-- Live AJAX Toast Banner (Re-spy & Alliance Share/Unshare) --}}
                            <div id="iaIntelToast" class="ia-intel-toast" style="display:none;" role="status" aria-live="polite"></div>

                            {{-- Board Table or Empty State --}}
                            @if ($summary['total_targets'] === 0)
                                <div class="ia-admin-card ia-intel-empty">
                                    <h3>{{ $isAllianceScope ? __('t_ingame.intel.alliance_empty_title') : __('t_ingame.intel.empty_title') }}</h3>
                                    <p>{{ $isAllianceScope ? __('t_ingame.intel.alliance_empty_desc') : __('t_ingame.intel.empty_desc') }}</p>
                                    @if ($isAllianceScope)
                                        <a href="{{ route('intel.index') }}" class="btn_blue">{{ __('t_ingame.intel.go_to_personal') }}</a>
                                    @else
                                        <a href="{{ route('galaxy.index') }}" class="btn_blue">{{ __('t_ingame.intel.open_galaxy') }}</a>
                                    @endif
                                </div>
                            @elseif (count($targets) === 0)
                                <div class="ia-admin-card ia-intel-empty">
                                    <h3>{{ __('t_ingame.intel.no_match_title') }}</h3>
                                    <p>{{ __('t_ingame.intel.no_match_desc') }}</p>
                                    <a href="{{ $resetUrl }}" class="btn_blue">{{ __('t_ingame.intel.reset_filters') }}</a>
                                </div>
                            @else
                                @if (!$isAllianceScope && $viewerAlliance !== null)
                                    @php
                                        $visibleUnsharedCount = (int)($summary['visible_unshared_targets'] ?? 0);
                                        $filteredTargetsCount = (int)($summary['filtered_targets'] ?? count($targets));
                                    @endphp
                                    <div id="iaIntelBulkShareBar"
                                         class="ia-intel-bulk-share-bar"
                                         data-alliance-tag="{{ $viewerAlliance['tag'] }}"
                                         data-filtered-count="{{ $filteredTargetsCount }}">
                                        <div class="ia-intel-bulk-share-info">
                                            <span class="ia-intel-bulk-share-badge">{{ __('t_ingame.intel.bulk_share_badge') }}</span>
                                            <span id="iaIntelBulkShareMeta" class="ia-intel-bulk-share-meta">
                                                {{ $visibleUnsharedCount > 0
                                                    ? __('t_ingame.intel.bulk_share_meta', [
                                                        'unshared' => $visibleUnsharedCount,
                                                        'filtered' => $filteredTargetsCount,
                                                        'tag' => $viewerAlliance['tag'],
                                                    ])
                                                    : __('t_ingame.intel.bulk_share_all_done', [
                                                        'filtered' => $filteredTargetsCount,
                                                        'tag' => $viewerAlliance['tag'],
                                                    ]) }}
                                            </span>
                                        </div>
                                        <div class="ia-intel-bulk-share-controls">
                                            <select id="iaIntelBulkShareTtl"
                                                    class="ia-intel-bulk-share-ttl"
                                                    aria-label="{{ __('t_ingame.intel.bulk_share_ttl_aria') }}"
                                                    @if ($visibleUnsharedCount === 0) disabled @endif>
                                                <option value="24">{{ __('t_ingame.intel.ttl_24h') }}</option>
                                                <option value="48" selected>{{ __('t_ingame.intel.ttl_48h') }}</option>
                                                <option value="72">{{ __('t_ingame.intel.ttl_72h') }}</option>
                                                <option value="168">{{ __('t_ingame.intel.ttl_7d') }}</option>
                                            </select>
                                            <button type="button"
                                                    id="iaIntelBulkShareBtn"
                                                    class="ia-intel-bulk-share-btn"
                                                    data-unshared-count="{{ $visibleUnsharedCount }}"
                                                    title="{{ __('t_ingame.intel.bulk_share_btn_title') }}"
                                                    @if ($visibleUnsharedCount === 0) disabled @endif>
                                                {{ $visibleUnsharedCount > 0
                                                    ? __('t_ingame.intel.bulk_share_btn', ['count' => $visibleUnsharedCount])
                                                    : __('t_ingame.intel.bulk_share_btn_empty') }}
                                            </button>
                                        </div>
                                    </div>
                                @endif
                                @if ($summary['visible_stale_targets'] > 0)
                                    @php
                                        $sweepBlockedReason = '';
                                        if ($summary['free_slots'] === 0) {
                                            $sweepBlockedReason = __('t_ingame.intel.sweep_no_slots');
                                        } elseif ($summary['probes_available'] < $summary['probes_per_mission']) {
                                            $sweepBlockedReason = __('t_ingame.intel.sweep_no_probes', ['needed' => $summary['probes_per_mission']]);
                                        }
                                    @endphp
                                    <div id="iaIntelSweepBar" class="ia-intel-sweep-bar">
                                        <div class="ia-intel-sweep-head">
                                            <div class="ia-intel-sweep-info">
                                                <span class="ia-intel-sweep-badge">{{ __('t_ingame.intel.sweep_label') }}</span>
                                                <span id="iaIntelSweepMeta" class="ia-intel-sweep-meta">
                                                    {{ __('t_ingame.intel.sweep_meta', [
                                                        'stale' => $summary['visible_stale_targets'],
                                                        'slots' => $summary['free_slots'],
                                                        'probes' => number_format($summary['probes_available']),
                                                        'per' => $summary['probes_per_mission'],
                                                    ]) }}
                                                </span>
                                            </div>
                                            <div class="ia-intel-sweep-controls">
                                                <button type="button"
                                                        id="iaIntelSweepStartBtn"
                                                        class="ia-intel-sweep-start-btn"
                                                        data-visible-stale="{{ (int)$summary['visible_stale_targets'] }}"
                                                        data-free-slots="{{ (int)$summary['free_slots'] }}"
                                                        data-sweepable="{{ (int)$summary['sweepable_stale_targets'] }}"
                                                        @if ($summary['sweepable_stale_targets'] === 0) disabled @endif>
                                                    {{ $summary['sweepable_stale_targets'] > 0
                                                        ? __('t_ingame.intel.sweep_btn', ['count' => $summary['sweepable_stale_targets']])
                                                        : __('t_ingame.intel.sweep_btn_empty') }}
                                                </button>
                                                <button type="button"
                                                        id="iaIntelSweepStopBtn"
                                                        class="ia-intel-sweep-stop-btn"
                                                        hidden>
                                                    {{ __('t_ingame.intel.sweep_stop_btn') }}
                                                </button>
                                            </div>
                                        </div>
                                        <div id="iaIntelSweepProgressWrap"
                                             class="ia-intel-sweep-progress-wrap"
                                             @if ($sweepBlockedReason === '') hidden @endif>
                                            <progress id="iaIntelSweepProgress"
                                                      class="ia-intel-sweep-progress"
                                                      value="0"
                                                      max="{{ max(1, (int)$summary['sweepable_stale_targets']) }}"
                                                      aria-label="{{ __('t_ingame.intel.sweep_progress_aria') }}"
                                                      hidden></progress>
                                            <span id="iaIntelSweepStatus"
                                                  class="ia-intel-sweep-status {{ $sweepBlockedReason !== '' ? 'is-warn' : '' }}"
                                                  role="status"
                                                  aria-live="polite">{{ $sweepBlockedReason }}</span>
                                        </div>
                                    </div>
                                @endif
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
                                                <tr class="{{ trim($rowDipClass . ($row['is_stale'] ? ' ia-intel-row-stale' : '')) }}" data-report-row="{{ $row['report_id'] }}">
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
                                                        @if ($isAllianceScope && $row['shared_by_name'])
                                                            <div class="ia-intel-shared-meta">
                                                                <span>{{ __('t_ingame.intel.shared_by') }}</span>
                                                                @if ($row['shared_by_profile_url'])
                                                                    <a href="{{ $row['shared_by_profile_url'] }}" class="ia-intel-sharer-link">{{ $row['shared_by_name'] }}</a>
                                                                @else
                                                                    <strong>{{ $row['shared_by_name'] }}</strong>
                                                                @endif
                                                                @if ($row['shared_expires_in'])
                                                                    <span class="ia-intel-exp-pill {{ !empty($row['is_expiring_soon']) ? 'is-expiring' : '' }} js-row-exp-pill"
                                                                          title="{{ !empty($row['is_expiring_soon'])
                                                                              ? __('t_ingame.intel.expiring_soon_title', ['utc' => $row['shared_expires_at_utc']])
                                                                              : __('t_ingame.intel.expires_utc_hint', ['utc' => $row['shared_expires_at_utc']]) }}">
                                                                        {{ __('t_ingame.intel.expires_in', ['time' => $row['shared_expires_in']]) }}
                                                                    </span>
                                                                @endif
                                                                @if ($row['can_unshare'])
                                                                    <span class="ia-intel-ttl-actions">
                                                                        @foreach (\OGame\Models\AllianceSharedIntel::ALLOWED_EXTEND_HOURS as $extHours)
                                                                            <button type="button"
                                                                                    class="ia-intel-ttl-btn js-intel-extend-ttl"
                                                                                    data-report-id="{{ $row['report_id'] }}"
                                                                                    data-extend-hours="{{ $extHours }}"
                                                                                    data-coords="{{ $row['coords'] }}"
                                                                                    title="{{ __('t_ingame.intel.btn_extend_ttl_title', ['hours' => $extHours]) }}">
                                                                                {{ __('t_ingame.intel.btn_extend_ttl', ['hours' => $extHours]) }}
                                                                            </button>
                                                                        @endforeach
                                                                    </span>
                                                                @endif
                                                            </div>
                                                            @if (!empty($row['has_newer_personal_scan']))
                                                                <div class="ia-intel-fresh-meta js-row-fresh-meta">
                                                                    <span class="ia-intel-fresh-pill"
                                                                          title="{{ __('t_ingame.intel.refresh_badge_title', [
                                                                              'utc' => $row['newer_personal_scanned_at_utc'] ?? '',
                                                                              'loot' => $formatShort((int)($row['newer_personal_loot_total'] ?? 0)),
                                                                          ]) }}">
                                                                        {{ __('t_ingame.intel.refresh_badge', ['age' => $row['newer_personal_age_formatted'] ?? '']) }}
                                                                    </span>
                                                                </div>
                                                            @endif
                                                        @elseif (!$isAllianceScope && $row['is_shared_with_alliance'])
                                                            <div class="ia-intel-shared-meta js-row-shared-badge">
                                                                <span class="ia-intel-shared-pill" title="{{ __('t_ingame.intel.expires_utc_hint', ['utc' => $row['shared_expires_at_utc']]) }}">
                                                                    {{ __('t_ingame.intel.shared_badge') }} ({{ $row['shared_expires_in'] }})
                                                                </span>
                                                            </div>
                                                        @endif
                                                        @if (!empty($row['shared_note']) || ($isAllianceScope && $row['can_unshare']))
                                                            <div class="ia-intel-note-block js-row-note-block" data-current-note="{{ $row['shared_note'] ?? '' }}">
                                                                <div class="ia-intel-note-row">
                                                                    <div class="ia-intel-note-callout js-row-note-callout" @if (empty($row['shared_note'])) hidden @endif>@if (!empty($row['shared_note']))&ldquo;{{ $row['shared_note'] }}&rdquo;@endif</div>
                                                                    @if ($isAllianceScope && $row['can_unshare'])
                                                                        <button type="button"
                                                                                class="ia-intel-note-edit-trigger js-intel-toggle-note-edit"
                                                                                data-report-id="{{ $row['report_id'] }}"
                                                                                title="{{ __('t_ingame.intel.btn_edit_note_title') }}">
                                                                            {{ !empty($row['shared_note']) ? __('t_ingame.intel.btn_edit_note') : __('t_ingame.intel.btn_add_note') }}
                                                                        </button>
                                                                    @endif
                                                                </div>
                                                                @if ($isAllianceScope && $row['can_unshare'])
                                                                    <div class="ia-intel-inline-note-editor js-row-note-editor" hidden>
                                                                        <input type="text"
                                                                               class="ia-intel-inline-note-input js-intel-note-input"
                                                                               maxlength="{{ \OGame\Models\AllianceSharedIntel::MAX_NOTE_LENGTH }}"
                                                                               value="{{ $row['shared_note'] ?? '' }}"
                                                                               placeholder="{{ __('t_ingame.intel.inline_note_placeholder') }}"
                                                                               aria-label="{{ __('t_ingame.intel.btn_edit_note_title') }}">
                                                                        <div class="ia-intel-inline-note-actions">
                                                                            <button type="button"
                                                                                    class="ia-intel-act-btn is-ally-share js-intel-save-note"
                                                                                    data-report-id="{{ $row['report_id'] }}"
                                                                                    data-coords="{{ $row['coords'] }}">
                                                                                {{ __('t_ingame.intel.btn_save_note') }}
                                                                            </button>
                                                                            <button type="button"
                                                                                    class="ia-intel-act-btn is-muted js-intel-cancel-note">
                                                                                {{ __('t_ingame.intel.btn_cancel_note') }}
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        @endif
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
                                                        <div class="ia-intel-subline ia-intel-age {{ $row['is_stale'] ? 'is-stale' : '' }}" title="{{ $row['scanned_at_utc'] }}">
                                                            {{ $row['age_formatted'] }} {{ __('t_ingame.intel.ago') }}
                                                            @if ($row['is_stale'])
                                                                <span class="ia-intel-stale-pill" title="{{ __('t_ingame.intel.stale_badge_title') }}">{{ __('t_ingame.intel.stale_badge') }}</span>
                                                            @endif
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
                                                            @if ($isAllianceScope && !empty($row['has_newer_personal_scan']) && !empty($row['newer_personal_report_id']))
                                                                <button type="button"
                                                                        class="ia-intel-act-btn is-refresh js-intel-refresh-share"
                                                                        data-current-report-id="{{ $row['report_id'] }}"
                                                                        data-new-report-id="{{ $row['newer_personal_report_id'] }}"
                                                                        data-coords="{{ $row['coords'] }}"
                                                                        title="{{ __('t_ingame.intel.btn_refresh_share_title', ['age' => $row['newer_personal_age_formatted'] ?? '']) }}">
                                                                    {{ __('t_ingame.intel.btn_refresh_share') }}
                                                                </button>
                                                            @endif
                                                            <button type="button"
                                                                    class="ia-intel-act-btn is-spy js-intel-respy {{ $row['is_stale'] ? 'is-stale-target' : '' }}"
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
                                                            @if ($row['loot_total'] > 0 && count($row['wave_plan']['waves']) > 0)
                                                                <button type="button"
                                                                        class="ia-intel-act-btn is-waves js-intel-toggle-waves"
                                                                        data-target-row="iaWavesRow-{{ $row['report_id'] }}"
                                                                        aria-expanded="false"
                                                                        title="{{ __('t_ingame.intel.btn_waves_title') }}">
                                                                    {{ __('t_ingame.intel.btn_waves') }}
                                                                </button>
                                                            @endif
                                                            <a href="{{ $row['simulate_url'] }}" class="ia-intel-act-btn">
                                                                {{ __('t_ingame.intel.btn_simulate') }}
                                                            </a>
                                                            <a href="{{ $row['flight_calc_url'] }}" class="ia-intel-act-btn">
                                                                {{ __('t_ingame.intel.btn_calc') }}
                                                            </a>
                                                            <a href="{{ $row['share_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-muted" title="{{ __('t_ingame.intel.btn_report_title') }}">
                                                                {{ __('t_ingame.intel.btn_report') }}
                                                            </a>
                                                            @if (!$isAllianceScope && $viewerAlliance !== null)
                                                                <button type="button"
                                                                        class="ia-intel-act-btn is-ally-share js-intel-open-share"
                                                                        data-report-id="{{ $row['report_id'] }}"
                                                                        data-is-shared="{{ $row['is_shared_with_alliance'] ? '1' : '0' }}"
                                                                        data-target-label="{{ $row['planet_name'] }} [{{ $row['coords'] }}]"
                                                                        data-current-note="{{ $row['shared_note'] ?? '' }}">
                                                                    {{ $row['is_shared_with_alliance'] ? __('t_ingame.intel.btn_update_share') : __('t_ingame.intel.btn_share_ally') }}
                                                                </button>
                                                            @endif
                                                            @if ($row['can_unshare'])
                                                                <button type="button"
                                                                        class="ia-intel-act-btn is-unshare js-intel-unshare"
                                                                        data-report-id="{{ $row['report_id'] }}"
                                                                        data-coords="{{ $row['coords'] }}">
                                                                    {{ __('t_ingame.intel.btn_unshare') }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                                @if ($row['loot_total'] > 0 && count($row['wave_plan']['waves']) > 0)
                                                    @php
                                                        $wavePlan = $row['wave_plan'];
                                                        $defaultVisible = min(3, count($wavePlan['waves']));
                                                        $defaultCumTotal = 0;
                                                        $defaultCumPct = 0.0;
                                                        $defaultTotalLc = 0;
                                                        $defaultTotalSc = 0;
                                                        foreach (array_slice($wavePlan['waves'], 0, $defaultVisible) as $wInit) {
                                                            $defaultCumTotal = $wInit['cumulative_total'];
                                                            $defaultCumPct = $wInit['cumulative_pct'];
                                                            $defaultTotalLc += $wInit['large_cargos'];
                                                            $defaultTotalSc += $wInit['small_cargos'];
                                                        }
                                                    @endphp
                                                    <tr class="ia-intel-waves-row" id="iaWavesRow-{{ $row['report_id'] }}" style="display:none;">
                                                        <td colspan="6">
                                                            <div class="ia-waves-panel">
                                                                <div class="ia-waves-head">
                                                                    <div class="ia-waves-title">
                                                                        <strong>{{ __('t_ingame.intel.waves_title') }}</strong>
                                                                        <span class="ia-intel-muted">&mdash; {{ $row['planet_name'] }} [{{ $row['coords'] }}] ({{ $wavePlan['loot_percentage'] }}% / {{ __('t_ingame.intel.waves_per_wave') }})</span>
                                                                    </div>
                                                                    <div class="ia-waves-controls">
                                                                        <span class="ia-waves-summary js-waves-summary">
                                                                            {{ __('t_ingame.intel.waves_total_haul') }}:
                                                                            <strong class="js-waves-haul">{{ $formatShort($defaultCumTotal) }}</strong>
                                                                            (<span class="js-waves-pct">{{ $defaultCumPct }}</span>%)
                                                                            &middot;
                                                                            <span class="js-waves-lc">{{ number_format($defaultTotalLc) }}</span> {{ __('t_ingame.intel.lc_short') }}
                                                                            /
                                                                            <span class="js-waves-sc">{{ number_format($defaultTotalSc) }}</span> {{ __('t_ingame.intel.sc_short') }}
                                                                        </span>
                                                                        <div class="ia-waves-count-group">
                                                                            @foreach ([3, 4, 5, 6] as $optWaves)
                                                                                @if ($optWaves <= count($wavePlan['waves']) || $optWaves === 3)
                                                                                    <button type="button"
                                                                                            class="ia-waves-count-btn js-waves-count {{ $optWaves === 3 ? 'is-active' : '' }}"
                                                                                            data-count="{{ $optWaves }}">
                                                                                        {{ $optWaves }}W
                                                                                    </button>
                                                                                @endif
                                                                            @endforeach
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <table class="ia-waves-table">
                                                                    <thead>
                                                                        <tr>
                                                                            <th>{{ __('t_ingame.intel.waves_col_wave') }}</th>
                                                                            <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_loot') }}</th>
                                                                            <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_remaining') }}</th>
                                                                            <th class="ia-intel-num">{{ __('t_ingame.intel.waves_col_cargos') }}</th>
                                                                            <th>{{ __('t_ingame.intel.waves_col_dispatch') }}</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        @foreach ($wavePlan['waves'] as $w)
                                                                            <tr class="js-wave-item"
                                                                                data-wave="{{ $w['wave'] }}"
                                                                                data-cum-total="{{ $w['cumulative_total'] }}"
                                                                                data-cum-pct="{{ $w['cumulative_pct'] }}"
                                                                                data-lc="{{ $w['large_cargos'] }}"
                                                                                data-sc="{{ $w['small_cargos'] }}"
                                                                                style="{{ $w['wave'] > 3 ? 'display:none;' : '' }}">
                                                                                <td>
                                                                                    <strong>{{ __('t_ingame.intel.wave_num', ['n' => $w['wave']]) }}</strong>
                                                                                    <span class="ia-waves-pct-pill">{{ $w['share_of_initial_pct'] }}%</span>
                                                                                </td>
                                                                                <td class="ia-intel-num">
                                                                                    <span class="ia-waves-loot-val" title="{{ number_format($w['total']) }}">{{ $formatShort($w['total']) }}</span>
                                                                                    <span class="ia-intel-res-split">
                                                                                        (<span class="ia-res-m">{{ $formatShort($w['metal']) }}</span>/<span class="ia-res-c">{{ $formatShort($w['crystal']) }}</span>/<span class="ia-res-d">{{ $formatShort($w['deuterium']) }}</span>)
                                                                                    </span>
                                                                                </td>
                                                                                <td class="ia-intel-num ia-intel-muted" title="{{ number_format($w['remaining_total']) }}">
                                                                                    {{ $formatShort($w['remaining_total']) }}
                                                                                </td>
                                                                                <td class="ia-intel-num">
                                                                                    <strong>{{ number_format($w['large_cargos']) }}</strong> {{ __('t_ingame.intel.lc_short') }}
                                                                                    <span class="ia-intel-muted">/</span>
                                                                                    <strong>{{ number_format($w['small_cargos']) }}</strong> {{ __('t_ingame.intel.sc_short') }}
                                                                                </td>
                                                                                <td>
                                                                                    @if ($w['raid_lc_url'] && $w['raid_sc_url'])
                                                                                        <div class="ia-waves-dispatch-btns">
                                                                                            <a href="{{ $w['raid_lc_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-raid">
                                                                                                {{ __('t_ingame.intel.waves_dispatch_lc', ['count' => $w['large_cargos']]) }}
                                                                                            </a>
                                                                                            <a href="{{ $w['raid_sc_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-raid">
                                                                                                {{ __('t_ingame.intel.waves_dispatch_sc', ['count' => $w['small_cargos']]) }}
                                                                                            </a>
                                                                                        </div>
                                                                                    @endif
                                                                                </td>
                                                                            </tr>
                                                                        @endforeach
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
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
            const shareUrl = @json(route('intel.share'));
            const bulkShareUrl = @json(route('intel.share.bulk'));
            const updateShareUrl = @json(route('intel.update'));
            const refreshUrl = @json(route('intel.refresh'));
            const unshareUrl = @json(route('intel.unshare'));
            const probeUrl = @json(route('intel.probes'));
            const isAllianceScope = @json($isAllianceScope);
            let csrfToken = @json(csrf_token());
            let probesAvailable = {{ (int)$summary['probes_available'] }};
            let probesPerMission = {{ (int)$summary['probes_per_mission'] }};
            const maxProbeCount = {{ \OGame\Services\EspionageIntelService::MAX_PROBE_COUNT }};
            let usedSlots = {{ (int)$summary['used_slots'] }};
            const maxSlots = {{ (int)$summary['max_slots'] }};
            let allianceCount = {{ (int)$tabCounts['alliance'] }};

            const labels = {
                sending: @json(__('t_ingame.intel.respy_sending')),
                sent: @json(__('t_ingame.intel.respy_sent')),
                retry: @json(__('t_ingame.intel.btn_respy')),
                networkError: @json(__('t_ingame.intel.respy_error')),
                sentPrefix: @json(__('t_ingame.intel.respy_toast_sent')),
                sharing: @json(__('t_ingame.intel.sharing_btn')),
                shareConfirm: @json(__('t_ingame.intel.share_confirm_btn')),
                shareError: @json(__('t_ingame.intel.share_error')),
                sharedBadge: @json(__('t_ingame.intel.shared_badge')),
                bulkShareMeta: @json(__('t_ingame.intel.bulk_share_meta')),
                bulkShareAllDone: @json(__('t_ingame.intel.bulk_share_all_done')),
                bulkShareBtn: @json(__('t_ingame.intel.bulk_share_btn')),
                bulkShareBtnEmpty: @json(__('t_ingame.intel.bulk_share_btn_empty')),
                bulkShareRunning: @json(__('t_ingame.intel.bulk_share_running')),
                bulkShareNone: @json(__('t_ingame.intel.bulk_share_none')),
                unshareBtn: @json(__('t_ingame.intel.btn_unshare')),
                updateShareBtn: @json(__('t_ingame.intel.btn_update_share')),
                refreshShareBtn: @json(__('t_ingame.intel.btn_refresh_share')),
                refreshingBtn: @json(__('t_ingame.intel.refreshing_btn')),
                refreshedBtn: @json(__('t_ingame.intel.refreshed_btn')),
                refreshError: @json(__('t_ingame.intel.refresh_error')),
                refreshAllBtn: @json(__('t_ingame.intel.refresh_all_btn')),
                refreshAllRunning: @json(__('t_ingame.intel.refresh_all_running')),
                refreshAllDone: @json(__('t_ingame.intel.refresh_all_done')),
                editNoteBtn: @json(__('t_ingame.intel.btn_edit_note')),
                addNoteBtn: @json(__('t_ingame.intel.btn_add_note')),
                saveNoteBtn: @json(__('t_ingame.intel.btn_save_note')),
                savingNoteBtn: @json(__('t_ingame.intel.btn_saving_note')),
                extendingTtl: @json(__('t_ingame.intel.extending_ttl')),
                shareUpdateError: @json(__('t_ingame.intel.share_update_error')),
                expiresIn: @json(__('t_ingame.intel.expires_in')),
                expiresUtcHint: @json(__('t_ingame.intel.expires_utc_hint')),
                expiringSoonTitle: @json(__('t_ingame.intel.expiring_soon_title')),
                saveProbes: @json(__('t_ingame.intel.save_probes_btn')),
                savingProbes: @json(__('t_ingame.intel.saving_probes_btn')),
                probesRangeError: @json(__('t_ingame.intel.probes_range_error', ['max' => \OGame\Services\EspionageIntelService::MAX_PROBE_COUNT])),
                sweepBtn: @json(__('t_ingame.intel.sweep_btn')),
                sweepBtnEmpty: @json(__('t_ingame.intel.sweep_btn_empty')),
                sweepBtnRunning: @json(__('t_ingame.intel.sweep_btn_running')),
                sweepStopBtn: @json(__('t_ingame.intel.sweep_stop_btn')),
                sweepStoppingBtn: @json(__('t_ingame.intel.sweep_stopping_btn')),
                sweepMeta: @json(__('t_ingame.intel.sweep_meta')),
                sweepNoSlots: @json(__('t_ingame.intel.sweep_no_slots')),
                sweepNoProbes: @json(__('t_ingame.intel.sweep_no_probes')),
                sweepNoTargets: @json(__('t_ingame.intel.sweep_no_targets')),
                sweepProgressSending: @json(__('t_ingame.intel.sweep_progress_sending')),
                sweepDone: @json(__('t_ingame.intel.sweep_done')),
                sweepStopped: @json(__('t_ingame.intel.sweep_stopped')),
                sweepHaltedReason: @json(__('t_ingame.intel.sweep_halted_reason')),
            };

            const toastEl = document.getElementById('iaIntelToast');
            const probesEl = document.getElementById('iaIntelProbes');
            const probesPerScanEl = document.getElementById('iaIntelProbesPerScan');
            const slotsEl = document.getElementById('iaIntelSlots');
            const allianceCountEl = document.getElementById('iaIntelAllianceCount');
            const probeInputEl = document.getElementById('iaIntelProbeCountInput');
            const saveProbesBtn = document.getElementById('iaIntelSaveProbesBtn');
            const probePresetBtns = document.querySelectorAll('.js-intel-probe-preset');
            const sweepBarEl = document.getElementById('iaIntelSweepBar');
            const sweepMetaEl = document.getElementById('iaIntelSweepMeta');
            const sweepStartBtn = document.getElementById('iaIntelSweepStartBtn');
            const sweepStopBtn = document.getElementById('iaIntelSweepStopBtn');
            const sweepProgressWrap = document.getElementById('iaIntelSweepProgressWrap');
            const sweepProgressEl = document.getElementById('iaIntelSweepProgress');
            const sweepStatusEl = document.getElementById('iaIntelSweepStatus');

            let sweepRunning = false;
            let sweepStopRequested = false;
            let sweepSleepCancel = null;

            function interpolate(template, values) {
                let out = String(template || '');
                Object.keys(values).forEach(function (key) {
                    out = out.split(':' + key).join(String(values[key]));
                });
                return out;
            }

            function showToast(msg, ok) {
                if (!toastEl) return;
                toastEl.textContent = msg;
                toastEl.className = 'ia-intel-toast ' + (ok ? 'is-ok' : 'is-err');
                toastEl.style.display = 'block';
            }

            function getPendingStaleButtons() {
                return Array.from(document.querySelectorAll('button.js-intel-respy.is-stale-target:not(.is-done):not(:disabled)'));
            }

            function setSweepStatus(message, tone, showProgressBar) {
                if (!sweepProgressWrap || !sweepStatusEl) return;
                sweepProgressWrap.hidden = !message && !showProgressBar;
                if (sweepProgressEl) {
                    sweepProgressEl.hidden = !showProgressBar;
                }
                sweepStatusEl.textContent = message || '';
                sweepStatusEl.className = 'ia-intel-sweep-status' + (tone ? ' is-' + tone : '');
            }

            function refreshSweepUi(keepStatus) {
                if (!sweepBarEl || !sweepStartBtn) return;
                const pending = getPendingStaleButtons().length;
                const freeSlots = Math.max(0, maxSlots - usedSlots);
                const probeRuns = probesPerMission > 0 ? Math.floor(probesAvailable / probesPerMission) : 0;
                const sweepable = Math.min(pending, freeSlots, probeRuns);

                if (sweepMetaEl) {
                    sweepMetaEl.textContent = interpolate(labels.sweepMeta, {
                        stale: pending,
                        slots: freeSlots,
                        probes: probesAvailable.toLocaleString(),
                        per: probesPerMission,
                    });
                }

                sweepStartBtn.dataset.visibleStale = String(pending);
                sweepStartBtn.dataset.freeSlots = String(freeSlots);
                sweepStartBtn.dataset.sweepable = String(sweepable);

                if (sweepRunning) {
                    return;
                }

                sweepStartBtn.disabled = sweepable <= 0;
                sweepStartBtn.textContent = sweepable > 0
                    ? interpolate(labels.sweepBtn, { count: sweepable })
                    : labels.sweepBtnEmpty;

                if (!keepStatus) {
                    if (pending === 0) {
                        setSweepStatus(labels.sweepNoTargets, 'ok', false);
                    } else if (freeSlots === 0) {
                        setSweepStatus(labels.sweepNoSlots, 'warn', false);
                    } else if (probesAvailable < probesPerMission) {
                        setSweepStatus(interpolate(labels.sweepNoProbes, { needed: probesPerMission }), 'warn', false);
                    } else {
                        setSweepStatus('', '', false);
                    }
                }
            }

            function syncProbePresetState(count) {
                probePresetBtns.forEach(function (btn) {
                    const preset = parseInt(btn.dataset.probes || '0', 10);
                    btn.classList.toggle('is-active', preset === count);
                });
            }

            function setProbeControlsDisabled(disabled) {
                if (saveProbesBtn) saveProbesBtn.disabled = disabled;
                if (probeInputEl) probeInputEl.disabled = disabled;
                probePresetBtns.forEach(function (btn) {
                    btn.disabled = disabled;
                });
            }

            let savingProbePref = false;
            function saveProbeCount(rawValue) {
                if (savingProbePref || sweepRunning) return;
                const parsed = parseInt(String(rawValue), 10);
                if (!Number.isFinite(parsed) || parsed < 1 || parsed > maxProbeCount) {
                    showToast(labels.probesRangeError, false);
                    return;
                }

                savingProbePref = true;
                if (saveProbesBtn) {
                    saveProbesBtn.disabled = true;
                    saveProbesBtn.textContent = labels.savingProbes;
                }

                const body = new URLSearchParams({
                    _token: csrfToken,
                    espionage_probes_amount: String(parsed),
                });

                fetch(probeUrl, {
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
                        if (data && data.success) {
                            probesPerMission = parseInt(String(data.probes_per_mission || parsed), 10);
                            if (probeInputEl) probeInputEl.value = String(probesPerMission);
                            if (probesPerScanEl) probesPerScanEl.textContent = String(probesPerMission);
                            syncProbePresetState(probesPerMission);
                            refreshSweepUi(false);
                            showToast(data.message || labels.saveProbes, true);
                        } else {
                            showToast((data && data.message) ? data.message : labels.probesRangeError, false);
                        }
                    })
                    .catch(function () {
                        showToast(labels.networkError, false);
                    })
                    .finally(function () {
                        savingProbePref = false;
                        if (saveProbesBtn && !sweepRunning) {
                            saveProbesBtn.disabled = false;
                            saveProbesBtn.textContent = labels.saveProbes;
                        }
                    });
            }

            if (saveProbesBtn && probeInputEl) {
                saveProbesBtn.addEventListener('click', function () {
                    saveProbeCount(probeInputEl.value);
                });
                probeInputEl.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        saveProbeCount(probeInputEl.value);
                    }
                });
            }

            probePresetBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const preset = parseInt(btn.dataset.probes || '1', 10);
                    if (probeInputEl) probeInputEl.value = String(preset);
                    saveProbeCount(preset);
                });
            });

            function isFatalSweepError(message) {
                const lower = String(message || '').toLowerCase();
                return lower.indexOf('slot') !== -1
                    || lower.indexOf('no ships') !== -1
                    || lower.indexOf('attack block') !== -1
                    || lower.indexOf('deuterium') !== -1
                    || lower.indexOf('fuel') !== -1;
            }

            function dispatchSpyButton(btn, options) {
                const opts = options || {};
                const coords = btn.dataset.coords || '';
                if (btn.disabled || btn.classList.contains('is-done')) {
                    return Promise.resolve({ ok: false, skippedAlready: true, message: '', shipsSent: 0, coords: coords, fatal: false });
                }

                const rowEl = btn.closest('tr');
                btn.disabled = true;
                btn.textContent = labels.sending;
                if (opts.highlightRow && rowEl) {
                    rowEl.classList.add('is-sweeping');
                }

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

                return fetch(spyUrl, {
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
                            const shipsSent = Math.max(1, parseInt(String(resp.shipsSent || probesPerMission), 10) || probesPerMission);
                            btn.textContent = labels.sent;
                            btn.classList.add('is-done');
                            probesAvailable = Math.max(0, probesAvailable - shipsSent);
                            usedSlots = Math.min(maxSlots, usedSlots + 1);
                            if (probesEl) probesEl.textContent = probesAvailable.toLocaleString();
                            if (slotsEl) slotsEl.textContent = usedSlots + '/' + maxSlots;
                            if (!opts.quietToast) {
                                showToast(labels.sentPrefix + ' [' + coords + ']: ' + (resp.message || labels.sent), true);
                            }
                            refreshSweepUi(opts.preserveSweepStatus || false);
                            return { ok: true, message: resp.message || labels.sent, shipsSent: shipsSent, coords: coords, fatal: false };
                        }

                        const errMsg = (resp && resp.message) ? String(resp.message) : labels.networkError;
                        btn.disabled = false;
                        btn.textContent = labels.retry;
                        if (!opts.quietToast) {
                            showToast('[' + coords + '] ' + errMsg, false);
                        }
                        return { ok: false, message: errMsg, shipsSent: 0, coords: coords, fatal: isFatalSweepError(errMsg) };
                    })
                    .catch(function () {
                        btn.disabled = false;
                        btn.textContent = labels.retry;
                        if (!opts.quietToast) {
                            showToast('[' + coords + '] ' + labels.networkError, false);
                        }
                        return { ok: false, message: labels.networkError, shipsSent: 0, coords: coords, fatal: true };
                    })
                    .finally(function () {
                        if (rowEl) {
                            rowEl.classList.remove('is-sweeping');
                        }
                    });
            }

            // 1-click Re-spy AJAX
            document.querySelectorAll('.js-intel-respy').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (sweepRunning) return;
                    dispatchSpyButton(btn, { quietToast: false, highlightRow: false, preserveSweepStatus: false });
                });
            });

            // Sequential Batch Re-Spy Queue (Stale Sweep)
            function sleepAbortable(ms) {
                return new Promise(function (resolve) {
                    const timer = setTimeout(function () {
                        sweepSleepCancel = null;
                        resolve();
                    }, ms);
                    sweepSleepCancel = function () {
                        clearTimeout(timer);
                        sweepSleepCancel = null;
                        resolve();
                    };
                });
            }

            async function runStaleSweep() {
                if (sweepRunning || !sweepStartBtn) return;

                const candidates = getPendingStaleButtons();
                const initialFreeSlots = Math.max(0, maxSlots - usedSlots);
                const initialProbeRuns = probesPerMission > 0 ? Math.floor(probesAvailable / probesPerMission) : 0;
                const plannedTotal = Math.min(candidates.length, initialFreeSlots, initialProbeRuns);

                if (plannedTotal <= 0) {
                    refreshSweepUi(false);
                    if (candidates.length === 0) {
                        showToast(labels.sweepNoTargets, true);
                    } else if (initialFreeSlots === 0) {
                        showToast(labels.sweepNoSlots, false);
                    } else {
                        showToast(interpolate(labels.sweepNoProbes, { needed: probesPerMission }), false);
                    }
                    return;
                }

                sweepRunning = true;
                sweepStopRequested = false;
                setProbeControlsDisabled(true);
                sweepStartBtn.disabled = true;
                sweepStartBtn.textContent = labels.sweepBtnRunning;
                if (sweepStopBtn) {
                    sweepStopBtn.hidden = false;
                    sweepStopBtn.disabled = false;
                    sweepStopBtn.textContent = labels.sweepStopBtn;
                }
                if (sweepProgressEl) {
                    sweepProgressEl.max = plannedTotal;
                    sweepProgressEl.value = 0;
                }

                let sent = 0;
                let skipped = 0;
                let haltReason = '';

                try {
                    for (let i = 0; i < candidates.length; i++) {
                        if (sweepStopRequested) {
                            break;
                        }
                        if (maxSlots - usedSlots <= 0) {
                            haltReason = labels.sweepNoSlots;
                            break;
                        }
                        if (probesAvailable < probesPerMission) {
                            haltReason = interpolate(labels.sweepNoProbes, { needed: probesPerMission });
                            break;
                        }

                        const btn = candidates[i];
                        if (btn.disabled || btn.classList.contains('is-done')) {
                            continue;
                        }

                        const stepIndex = Math.min(plannedTotal, sent + 1);
                        const coords = btn.dataset.coords || '';
                        setSweepStatus(
                            interpolate(labels.sweepProgressSending, {
                                current: stepIndex,
                                total: plannedTotal,
                                coords: coords,
                                sent: sent,
                                skipped: skipped,
                            }),
                            '',
                            true
                        );

                        const result = await dispatchSpyButton(btn, {
                            quietToast: true,
                            highlightRow: true,
                            preserveSweepStatus: true,
                        });

                        if (result.ok) {
                            sent += 1;
                            if (sweepProgressEl) {
                                sweepProgressEl.value = Math.min(plannedTotal, sent);
                            }
                        } else if (!result.skippedAlready) {
                            skipped += 1;
                            if (result.fatal) {
                                haltReason = result.message || labels.networkError;
                                break;
                            }
                        }

                        if (sent >= plannedTotal || maxSlots - usedSlots <= 0 || probesAvailable < probesPerMission) {
                            break;
                        }

                        if (!sweepStopRequested && i + 1 < candidates.length) {
                            await sleepAbortable(250);
                        }
                    }
                } finally {
                    sweepRunning = false;
                    setProbeControlsDisabled(false);
                    if (sweepStopBtn) {
                        sweepStopBtn.hidden = true;
                        sweepStopBtn.disabled = false;
                        sweepStopBtn.textContent = labels.sweepStopBtn;
                    }

                    let finalMessage;
                    let finalTone;
                    if (sweepStopRequested) {
                        finalMessage = interpolate(labels.sweepStopped, { sent: sent, skipped: skipped });
                        finalTone = 'warn';
                    } else if (haltReason) {
                        finalMessage = interpolate(labels.sweepHaltedReason, {
                            reason: haltReason,
                            sent: sent,
                            skipped: skipped,
                        });
                        finalTone = 'warn';
                    } else {
                        finalMessage = interpolate(labels.sweepDone, { sent: sent, skipped: skipped });
                        finalTone = sent > 0 ? 'ok' : 'warn';
                        if (sweepProgressEl) {
                            sweepProgressEl.value = sweepProgressEl.max;
                        }
                    }

                    setSweepStatus(finalMessage, finalTone, true);
                    showToast(finalMessage, !haltReason && !sweepStopRequested && sent > 0);
                    refreshSweepUi(true);
                }
            }

            if (sweepStartBtn) {
                sweepStartBtn.addEventListener('click', function () {
                    runStaleSweep();
                });
            }

            if (sweepStopBtn) {
                sweepStopBtn.addEventListener('click', function () {
                    if (!sweepRunning) return;
                    sweepStopRequested = true;
                    sweepStopBtn.disabled = true;
                    sweepStopBtn.textContent = labels.sweepStoppingBtn;
                    if (sweepSleepCancel) {
                        sweepSleepCancel();
                    }
                });
            }

            // Share-to-Alliance Drawer (Personal tab)
            const drawer = document.getElementById('iaIntelShareDrawer');
            const targetLabelEl = document.getElementById('iaShareTargetLabel');
            const reportIdInput = document.getElementById('iaShareReportId');
            const ttlSelect = document.getElementById('iaShareTtl');
            const noteInput = document.getElementById('iaShareNote');
            const confirmBtn = document.getElementById('iaShareConfirmBtn');
            const closeBtn = document.getElementById('iaShareCloseBtn');
            let activeShareButton = null;

            document.querySelectorAll('.js-intel-open-share').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!drawer || !reportIdInput) return;
                    activeShareButton = btn;
                    reportIdInput.value = btn.dataset.reportId || '';
                    if (targetLabelEl) targetLabelEl.textContent = btn.dataset.targetLabel || '';
                    if (noteInput) noteInput.value = btn.dataset.currentNote || '';
                    drawer.style.display = 'block';
                    drawer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    if (noteInput) noteInput.focus();
                });
            });

            if (closeBtn && drawer) {
                closeBtn.addEventListener('click', function () {
                    drawer.style.display = 'none';
                });
            }

            const bulkShareBarEl = document.getElementById('iaIntelBulkShareBar');
            const bulkShareMetaEl = document.getElementById('iaIntelBulkShareMeta');
            const bulkShareTtlEl = document.getElementById('iaIntelBulkShareTtl');
            const bulkShareBtn = document.getElementById('iaIntelBulkShareBtn');
            let bulkShareRunning = false;

            function getUnsharedShareButtons() {
                return Array.from(document.querySelectorAll('.js-intel-open-share[data-is-shared="0"]'));
            }

            function markPersonalRowShared(btn) {
                if (!btn) return;
                btn.dataset.isShared = '1';
                btn.textContent = labels.updateShareBtn;

                const rowEl = btn.closest('tr');
                if (!rowEl || rowEl.querySelector('.js-row-shared-badge')) return;

                const targetCell = rowEl.querySelector('td');
                if (!targetCell) return;

                const metaDiv = document.createElement('div');
                metaDiv.className = 'ia-intel-shared-meta js-row-shared-badge';
                const pill = document.createElement('span');
                pill.className = 'ia-intel-shared-pill';
                pill.textContent = labels.sharedBadge;
                metaDiv.appendChild(pill);

                const noteBlock = targetCell.querySelector('.js-row-note-block');
                if (noteBlock) {
                    targetCell.insertBefore(metaDiv, noteBlock);
                } else {
                    targetCell.appendChild(metaDiv);
                }
            }

            function refreshBulkShareBar() {
                if (!bulkShareBarEl || !bulkShareBtn) return;
                const unsharedCount = getUnsharedShareButtons().length;
                const filteredCount = bulkShareBarEl.dataset.filteredCount || '0';
                const allianceTag = bulkShareBarEl.dataset.allianceTag || '';

                bulkShareBtn.dataset.unsharedCount = String(unsharedCount);
                bulkShareBtn.disabled = bulkShareRunning || unsharedCount === 0;
                bulkShareBtn.textContent = unsharedCount > 0
                    ? interpolate(labels.bulkShareBtn, { count: unsharedCount })
                    : labels.bulkShareBtnEmpty;

                if (bulkShareTtlEl) {
                    bulkShareTtlEl.disabled = bulkShareRunning || unsharedCount === 0;
                }

                if (bulkShareMetaEl) {
                    bulkShareMetaEl.textContent = unsharedCount > 0
                        ? interpolate(labels.bulkShareMeta, {
                            unshared: unsharedCount,
                            filtered: filteredCount,
                            tag: allianceTag,
                        })
                        : interpolate(labels.bulkShareAllDone, {
                            filtered: filteredCount,
                            tag: allianceTag,
                        });
                }
            }

            if (confirmBtn && reportIdInput) {
                confirmBtn.addEventListener('click', function () {
                    const reportId = reportIdInput.value;
                    if (!reportId || confirmBtn.disabled) return;
                    confirmBtn.disabled = true;
                    confirmBtn.textContent = labels.sharing;

                    const body = new URLSearchParams({
                        _token: csrfToken,
                        espionage_report_id: reportId,
                        ttl_hours: ttlSelect ? ttlSelect.value : '48',
                        note: noteInput ? noteInput.value : '',
                    });

                    fetch(shareUrl, {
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
                            if (data && data.success) {
                                if (drawer) drawer.style.display = 'none';
                                if (activeShareButton) {
                                    const wasAlreadyShared = activeShareButton.dataset.isShared === '1';
                                    markPersonalRowShared(activeShareButton);
                                    activeShareButton.dataset.currentNote = (data.share && data.share.note) ? data.share.note : '';
                                    if (!wasAlreadyShared) {
                                        allianceCount += 1;
                                        if (allianceCountEl) allianceCountEl.textContent = allianceCount.toLocaleString();
                                    }
                                    refreshBulkShareBar();
                                }
                                showToast(data.message || labels.shareConfirm, true);
                            } else {
                                showToast((data && data.message) ? data.message : labels.shareError, false);
                            }
                        })
                        .catch(function () {
                            showToast(labels.shareError, false);
                        })
                        .finally(function () {
                            confirmBtn.disabled = false;
                            confirmBtn.textContent = labels.shareConfirm;
                        });
                });
            }

            if (bulkShareBtn) {
                bulkShareBtn.addEventListener('click', async function () {
                    if (bulkShareBtn.disabled || bulkShareRunning) return;

                    const unsharedBtns = getUnsharedShareButtons();
                    const btnByReportId = new Map();
                    const reportIds = [];
                    unsharedBtns.forEach(function (btn) {
                        const id = (btn.dataset.reportId || '').trim();
                        if (id && !btnByReportId.has(id)) {
                            btnByReportId.set(id, btn);
                            reportIds.push(id);
                        }
                    });

                    if (reportIds.length === 0) {
                        refreshBulkShareBar();
                        showToast(labels.bulkShareNone, true);
                        return;
                    }

                    bulkShareRunning = true;
                    bulkShareBtn.disabled = true;
                    if (bulkShareTtlEl) bulkShareTtlEl.disabled = true;
                    bulkShareBtn.textContent = interpolate(labels.bulkShareRunning, { count: reportIds.length });

                    const ttlHours = bulkShareTtlEl ? bulkShareTtlEl.value : '48';
                    let totalShared = 0;
                    let lastMessage = '';
                    let hadError = false;

                    try {
                        for (let offset = 0; offset < reportIds.length; offset += 100) {
                            const chunk = reportIds.slice(offset, offset + 100);
                            const body = new URLSearchParams();
                            body.append('_token', csrfToken);
                            body.append('ttl_hours', ttlHours);
                            chunk.forEach(function (id) {
                                body.append('espionage_report_ids[]', id);
                            });

                            const res = await fetch(bulkShareUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json',
                                },
                                body: body.toString(),
                            });

                            let data = null;
                            try {
                                data = await res.json();
                            } catch (_) {
                                data = null;
                            }

                            if (data && data.newAjaxToken) {
                                csrfToken = data.newAjaxToken;
                            }
                            if (data && data.message) {
                                lastMessage = data.message;
                            }

                            if (data && Array.isArray(data.shared_report_ids)) {
                                data.shared_report_ids.forEach(function (sharedId) {
                                    const btn = btnByReportId.get(String(sharedId));
                                    if (btn && btn.dataset.isShared !== '1') {
                                        markPersonalRowShared(btn);
                                        totalShared += 1;
                                        allianceCount += 1;
                                    }
                                });
                            }

                            if (!res.ok || !data || !data.success) {
                                hadError = true;
                                break;
                            }
                        }

                        if (allianceCountEl) {
                            allianceCountEl.textContent = allianceCount.toLocaleString();
                        }

                        if (totalShared > 0 && !hadError) {
                            showToast(lastMessage || labels.shareConfirm, true);
                        } else {
                            showToast(lastMessage || labels.shareError, false);
                        }
                    } catch (_) {
                        showToast(labels.shareError, false);
                    } finally {
                        bulkShareRunning = false;
                        refreshBulkShareBar();
                    }
                });
            }

            // Unshare from Alliance
            document.querySelectorAll('.js-intel-unshare').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled) return;
                    const reportId = btn.dataset.reportId || '';
                    if (!reportId) return;
                    btn.disabled = true;

                    const body = new URLSearchParams({
                        _token: csrfToken,
                        espionage_report_id: reportId,
                    });

                    fetch(unshareUrl, {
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
                            if (data && data.success) {
                                allianceCount = Math.max(0, allianceCount - 1);
                                if (allianceCountEl) allianceCountEl.textContent = allianceCount.toLocaleString();
                                const rowEl = btn.closest('tr');
                                if (isAllianceScope && rowEl) {
                                    const wavesRow = document.getElementById('iaWavesRow-' + reportId);
                                    if (wavesRow) wavesRow.remove();
                                    rowEl.remove();
                                } else {
                                    btn.remove();
                                    if (rowEl) {
                                        const badge = rowEl.querySelector('.js-row-shared-badge');
                                        if (badge) badge.remove();
                                    }
                                }
                                showToast(data.message || labels.unshareBtn, true);
                            } else {
                                    btn.disabled = false;
                                    showToast((data && data.message) ? data.message : labels.shareError, false);
                                }
                            })
                            .catch(function () {
                                btn.disabled = false;
                                showToast(labels.shareError, false);
                            });
                });
            });

            // 1-Click Update Shared Report & Update All (Alliance Intel Freshness)
            function refreshSharedButton(btn, options) {
                const opts = options || {};
                const currentReportId = btn.dataset.currentReportId || '';
                const newReportId = btn.dataset.newReportId || '';
                const coords = btn.dataset.coords || '';
                if (!currentReportId || !newReportId || btn.disabled || btn.classList.contains('is-done')) {
                    return Promise.resolve({ ok: false, message: '' });
                }

                btn.disabled = true;
                btn.textContent = labels.refreshingBtn;

                const body = new URLSearchParams({
                    _token: csrfToken,
                    current_report_id: currentReportId,
                    new_report_id: newReportId,
                });

                return fetch(refreshUrl, {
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
                        if (data && data.success) {
                            btn.classList.add('is-done');
                            btn.textContent = labels.refreshedBtn;
                            const rowEl = btn.closest('tr');
                            if (rowEl) {
                                const freshMeta = rowEl.querySelector('.js-row-fresh-meta');
                                if (freshMeta) freshMeta.remove();
                            }
                            if (!opts.quietToast) {
                                showToast(data.message || labels.refreshedBtn, true);
                            }
                            return { ok: true, message: data.message || labels.refreshedBtn };
                        }

                        const errMsg = (data && data.message) ? String(data.message) : labels.refreshError;
                        btn.disabled = false;
                        btn.textContent = labels.refreshShareBtn;
                        if (!opts.quietToast) {
                            showToast((coords ? '[' + coords + '] ' : '') + errMsg, false);
                        }
                        return { ok: false, message: errMsg };
                    })
                    .catch(function () {
                        btn.disabled = false;
                        btn.textContent = labels.refreshShareBtn;
                        if (!opts.quietToast) {
                            showToast((coords ? '[' + coords + '] ' : '') + labels.refreshError, false);
                        }
                        return { ok: false, message: labels.refreshError };
                    });
            }

            document.querySelectorAll('.js-intel-refresh-share').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    refreshSharedButton(btn, { quietToast: false }).then(function (result) {
                        if (result.ok) {
                            window.setTimeout(function () {
                                window.location.reload();
                            }, 550);
                        }
                    });
                });
            });

            const refreshAllBtn = document.getElementById('iaIntelRefreshAllBtn');
            if (refreshAllBtn) {
                refreshAllBtn.addEventListener('click', async function () {
                    if (refreshAllBtn.disabled) return;
                    const buttons = Array.from(document.querySelectorAll('.js-intel-refresh-share:not(.is-done):not(:disabled)'));
                    if (buttons.length === 0) return;

                    refreshAllBtn.disabled = true;
                    let updatedCount = 0;

                    for (let i = 0; i < buttons.length; i++) {
                        refreshAllBtn.textContent = interpolate(labels.refreshAllRunning, {
                            current: i + 1,
                            total: buttons.length,
                        });
                        const res = await refreshSharedButton(buttons[i], { quietToast: true });
                        if (res.ok) {
                            updatedCount += 1;
                        }
                    }

                    if (updatedCount > 0) {
                        refreshAllBtn.textContent = labels.refreshedBtn;
                        showToast(interpolate(labels.refreshAllDone, { count: updatedCount }), true);
                        window.setTimeout(function () {
                            window.location.reload();
                        }, 600);
                    } else {
                        refreshAllBtn.disabled = false;
                        refreshAllBtn.textContent = interpolate(labels.refreshAllBtn, { count: buttons.length });
                        showToast(labels.refreshError, false);
                    }
                });
            }

            // Inline Tactical Note Editor & +24h / +48h TTL Extend (Alliance Intel)
            function updateRowExpiryPill(rowEl, share) {
                if (!rowEl || !share) return;
                const expPill = rowEl.querySelector('.js-row-exp-pill');
                if (!expPill) return;
                if (share.expires_in) {
                    expPill.textContent = interpolate(labels.expiresIn, { time: share.expires_in });
                }
                const expiringSoon = Boolean(share.is_expiring_soon);
                expPill.classList.toggle('is-expiring', expiringSoon);
                if (share.expires_at_utc) {
                    expPill.title = interpolate(
                        expiringSoon ? labels.expiringSoonTitle : labels.expiresUtcHint,
                        { utc: share.expires_at_utc }
                    );
                }
            }

            document.querySelectorAll('.js-intel-extend-ttl').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const reportId = btn.dataset.reportId || '';
                    const extendHours = btn.dataset.extendHours || '';
                    const coords = btn.dataset.coords || '';
                    if (!reportId || !extendHours || btn.disabled) return;

                    const rowEl = btn.closest('tr');
                    const rowTtlBtns = rowEl ? Array.from(rowEl.querySelectorAll('.js-intel-extend-ttl')) : [btn];
                    const originalText = btn.textContent;
                    rowTtlBtns.forEach(function (b) { b.disabled = true; });
                    btn.textContent = labels.extendingTtl;

                    const body = new URLSearchParams({
                        _token: csrfToken,
                        espionage_report_id: reportId,
                        extend_hours: extendHours,
                    });

                    fetch(updateShareUrl, {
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
                            if (data && data.success) {
                                updateRowExpiryPill(rowEl, data.share || null);
                                showToast(data.message || labels.shareUpdateError, true);
                            } else {
                                const errMsg = (data && data.message) ? String(data.message) : labels.shareUpdateError;
                                showToast((coords ? '[' + coords + '] ' : '') + errMsg, false);
                            }
                        })
                        .catch(function () {
                            showToast((coords ? '[' + coords + '] ' : '') + labels.shareUpdateError, false);
                        })
                        .finally(function () {
                            btn.textContent = originalText;
                            rowTtlBtns.forEach(function (b) { b.disabled = false; });
                        });
                });
            });

            document.querySelectorAll('.js-row-note-block').forEach(function (noteBlock) {
                const triggerBtn = noteBlock.querySelector('.js-intel-toggle-note-edit');
                const editorEl = noteBlock.querySelector('.js-row-note-editor');
                const inputEl = noteBlock.querySelector('.js-intel-note-input');
                const saveBtn = noteBlock.querySelector('.js-intel-save-note');
                const cancelBtn = noteBlock.querySelector('.js-intel-cancel-note');
                const calloutEl = noteBlock.querySelector('.js-row-note-callout');

                if (!triggerBtn || !editorEl || !inputEl || !saveBtn) return;

                function openEditor() {
                    inputEl.value = noteBlock.dataset.currentNote || '';
                    editorEl.hidden = false;
                    triggerBtn.hidden = true;
                    inputEl.focus();
                    inputEl.select();
                }

                function closeEditor() {
                    editorEl.hidden = true;
                    triggerBtn.hidden = false;
                    inputEl.value = noteBlock.dataset.currentNote || '';
                }

                function saveNote() {
                    if (saveBtn.disabled) return;
                    const reportId = saveBtn.dataset.reportId || '';
                    const coords = saveBtn.dataset.coords || '';
                    if (!reportId) return;

                    saveBtn.disabled = true;
                    inputEl.disabled = true;
                    if (cancelBtn) cancelBtn.disabled = true;
                    saveBtn.textContent = labels.savingNoteBtn;

                    const body = new URLSearchParams({
                        _token: csrfToken,
                        espionage_report_id: reportId,
                        note: inputEl.value,
                    });

                    fetch(updateShareUrl, {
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
                            if (data && data.success) {
                                const updatedNote = (data.share && typeof data.share.note === 'string')
                                    ? data.share.note
                                    : '';
                                noteBlock.dataset.currentNote = updatedNote;
                                inputEl.value = updatedNote;
                                if (calloutEl) {
                                    if (updatedNote !== '') {
                                        calloutEl.textContent = '\u201C' + updatedNote + '\u201D';
                                        calloutEl.hidden = false;
                                    } else {
                                        calloutEl.textContent = '';
                                        calloutEl.hidden = true;
                                    }
                                }
                                triggerBtn.textContent = updatedNote !== '' ? labels.editNoteBtn : labels.addNoteBtn;
                                closeEditor();
                                showToast(data.message || labels.saveNoteBtn, true);
                            } else {
                                const errMsg = (data && data.message) ? String(data.message) : labels.shareUpdateError;
                                showToast((coords ? '[' + coords + '] ' : '') + errMsg, false);
                            }
                        })
                        .catch(function () {
                            showToast((coords ? '[' + coords + '] ' : '') + labels.shareUpdateError, false);
                        })
                        .finally(function () {
                            saveBtn.disabled = false;
                            inputEl.disabled = false;
                            if (cancelBtn) cancelBtn.disabled = false;
                            saveBtn.textContent = labels.saveNoteBtn;
                        });
                }

                triggerBtn.addEventListener('click', openEditor);
                if (cancelBtn) {
                    cancelBtn.addEventListener('click', closeEditor);
                }
                saveBtn.addEventListener('click', saveNote);
                inputEl.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        saveNote();
                    } else if (ev.key === 'Escape') {
                        ev.preventDefault();
                        closeEditor();
                    }
                });
            });

            // Expandable Multi-Wave Raid Follow-Up Planner
            function formatShort(val) {
                const n = Number(val || 0);
                if (n >= 1000000000) return (n / 1000000000).toFixed(2) + 'B';
                if (n >= 1000000) return (n / 1000000).toFixed(2) + 'M';
                if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
                return n.toLocaleString();
            }

            document.querySelectorAll('.js-intel-toggle-waves').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const targetId = btn.dataset.targetRow;
                    const wavesRow = targetId ? document.getElementById(targetId) : null;
                    if (!wavesRow) return;
                    const willShow = wavesRow.style.display === 'none';
                    wavesRow.style.display = willShow ? 'table-row' : 'none';
                    btn.classList.toggle('is-open', willShow);
                    btn.setAttribute('aria-expanded', willShow ? 'true' : 'false');
                });
            });

            document.querySelectorAll('.ia-intel-waves-row').forEach(function (wavesRow) {
                wavesRow.querySelectorAll('.js-waves-count').forEach(function (countBtn) {
                    countBtn.addEventListener('click', function () {
                        const maxCount = parseInt(countBtn.dataset.count || '3', 10);
                        wavesRow.querySelectorAll('.js-waves-count').forEach(function (b) {
                            b.classList.toggle('is-active', b === countBtn);
                        });

                        let cumTotal = 0;
                        let cumPct = 0;
                        let totalLc = 0;
                        let totalSc = 0;

                        wavesRow.querySelectorAll('.js-wave-item').forEach(function (tr) {
                            const wNum = parseInt(tr.dataset.wave || '1', 10);
                            const visible = wNum <= maxCount;
                            tr.style.display = visible ? '' : 'none';
                            if (visible) {
                                cumTotal = parseInt(tr.dataset.cumTotal || '0', 10);
                                cumPct = parseFloat(tr.dataset.cumPct || '0');
                                totalLc += parseInt(tr.dataset.lc || '0', 10);
                                totalSc += parseInt(tr.dataset.sc || '0', 10);
                            }
                        });

                        const haulEl = wavesRow.querySelector('.js-waves-haul');
                        const pctEl = wavesRow.querySelector('.js-waves-pct');
                        const lcEl = wavesRow.querySelector('.js-waves-lc');
                        const scEl = wavesRow.querySelector('.js-waves-sc');
                        if (haulEl) haulEl.textContent = formatShort(cumTotal);
                        if (pctEl) pctEl.textContent = String(cumPct);
                        if (lcEl) lcEl.textContent = totalLc.toLocaleString();
                        if (scEl) scEl.textContent = totalSc.toLocaleString();
                    });
                });
            });
        })();
    </script>
@endsection
