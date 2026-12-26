@php
    $hasWavePlan = !empty($wave_plan) && !empty($wave_plan['waves']) && ($loot_total ?? 0) > 0;
    $hasAnyAction = !empty($raid_lc_url)
        || !empty($raid_sc_url)
        || !empty($can_respy_target)
        || !empty($simulate_url)
        || !empty($intel_url)
        || (!empty($can_share_alliance) && !empty($report_id))
        || $hasWavePlan;
@endphp

@if ($hasAnyAction)
    <div class="ia-msg-spy-bar">
        <div class="ia-msg-spy-actions">
            @if (!empty($raid_lc_url))
                <a href="{{ $raid_lc_url }}"
                   class="ia-msg-act-btn is-raid"
                   title="{{ __('t_ingame.messages.spy_raid_lc_title', ['count' => max(1, (int)$large_cargos_needed)]) }}">
                    {{ __('t_ingame.messages.spy_raid_lc', ['count' => max(1, (int)$large_cargos_needed)]) }}
                </a>
            @endif
            @if (!empty($raid_sc_url))
                <a href="{{ $raid_sc_url }}"
                   class="ia-msg-act-btn is-raid"
                   title="{{ __('t_ingame.messages.spy_raid_sc_title', ['count' => max(1, (int)$small_cargos_needed)]) }}">
                    {{ __('t_ingame.messages.spy_raid_sc', ['count' => max(1, (int)$small_cargos_needed)]) }}
                </a>
            @endif
            @if (!empty($can_respy_target))
                <button type="button"
                        class="ia-msg-act-btn is-spy js-msg-quick-respy {{ !empty($is_stale_report) ? 'is-stale-target' : '' }}"
                        data-galaxy="{{ $galaxy }}"
                        data-system="{{ $system }}"
                        data-position="{{ $position }}"
                        data-type="{{ $planet_type }}"
                        data-coords="{{ $coords_string ?? '' }}"
                        title="{{ !empty($is_stale_report)
                            ? __('t_ingame.intel.stale_badge_title')
                            : __('t_ingame.messages.battle_respy_title', ['coords' => $coords_string ?? '']) }}">
                    {{ __('t_ingame.messages.battle_respy') }}
                </button>
            @endif
            @if (!empty($simulate_url))
                <a href="{{ $simulate_url }}" class="ia-msg-act-btn is-sim">
                    {{ __('t_ingame.simulator.simulate_report') }}
                </a>
            @endif
            @if (!empty($intel_url))
                <a href="{{ $intel_url }}"
                   class="ia-msg-act-btn is-intel"
                   title="{{ __('t_ingame.messages.spy_open_intel_title', ['coords' => $coords_string ?? '']) }}">
                    {{ __('t_ingame.messages.spy_open_intel') }}
                </a>
            @endif
            @if (!empty($can_share_alliance) && !empty($report_id))
                <a href="javascript:void(0);"
                   class="ia-msg-act-btn is-ally js-msg-share-alliance-intel {{ !empty($is_shared_alliance) ? 'is-shared' : '' }}"
                   data-report-id="{{ $report_id }}">
                    {{ !empty($is_shared_alliance) ? __('t_ingame.intel.msg_shared_alliance') : __('t_ingame.intel.msg_share_alliance') }}
                </a>
            @endif
        </div>
        @if (!empty($can_respy_target))
            <span class="ia-msg-battle-status js-msg-respy-status" role="status" aria-live="polite" hidden></span>
        @endif

        @if ($hasWavePlan)
            <details class="ia-msg-waves-details">
                <summary class="ia-msg-waves-summary">
                    {{ __('t_ingame.messages.spy_plan_waves', [
                        'count' => count($wave_plan['waves']),
                        'pct' => $wave_plan['capture_percentage'],
                    ]) }}
                </summary>
                <div class="ia-msg-waves-body">
                    <table class="ia-msg-waves-table">
                        <thead>
                            <tr>
                                <th>{{ __('t_ingame.intel.waves_col_wave') }}</th>
                                <th class="ia-num">{{ __('t_ingame.intel.waves_col_loot') }}</th>
                                <th class="ia-num">{{ __('t_ingame.intel.waves_col_remaining') }}</th>
                                <th class="ia-num">{{ __('t_ingame.intel.waves_col_dispatch') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($wave_plan['waves'] as $wave)
                                <tr>
                                    <td>
                                        <strong>W{{ $wave['wave'] }}</strong>
                                        <span class="ia-msg-waves-pct">({{ $wave['share_of_initial_pct'] }}%)</span>
                                    </td>
                                    <td class="ia-num" title="{{ __('t_ingame.intel.res_breakdown_title', ['m' => number_format($wave['metal']), 'c' => number_format($wave['crystal']), 'd' => number_format($wave['deuterium'])]) }}">
                                        {{ \OGame\Facades\AppUtil::formatNumberLong($wave['total']) }}
                                    </td>
                                    <td class="ia-num ia-msg-waves-muted">
                                        {{ \OGame\Facades\AppUtil::formatNumberLong($wave['remaining_total']) }}
                                    </td>
                                    <td class="ia-num">
                                        <span class="ia-msg-waves-dispatch">
                                            @if (!empty($wave['raid_lc_url']))
                                                <a href="{{ $wave['raid_lc_url'] }}" class="ia-msg-act-btn is-raid is-compact">
                                                    {{ __('t_ingame.intel.waves_dispatch_lc', ['count' => max(1, (int)$wave['large_cargos'])]) }}
                                                </a>
                                            @endif
                                            @if (!empty($wave['raid_sc_url']))
                                                <a href="{{ $wave['raid_sc_url'] }}" class="ia-msg-act-btn is-raid is-compact">
                                                    {{ __('t_ingame.intel.waves_dispatch_sc', ['count' => max(1, (int)$wave['small_cargos'])]) }}
                                                </a>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="ia-msg-waves-foot">
                        {{ __('t_ingame.messages.spy_waves_summary', [
                            'count' => count($wave_plan['waves']),
                            'total' => \OGame\Facades\AppUtil::formatNumberLong($wave_plan['total_plunder']['total']),
                            'pct' => $wave_plan['capture_percentage'],
                            'lc' => number_format($wave_plan['total_large_cargos']),
                            'sc' => number_format($wave_plan['total_small_cargos']),
                        ]) }}
                    </div>
                </div>
            </details>
        @endif
    </div>
@endif
