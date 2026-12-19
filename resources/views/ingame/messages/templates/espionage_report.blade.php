<br>
<br>
<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_player') }}:</span>
    <!-- TODO: implement dynamic status_abbr_active based on active status of player
    (active last 7 days, last 28 days etc, see galaxy legend for more info). -->
    <span class="status_abbr_active">&nbsp;&nbsp;{!! $playername !!}</span>
    &nbsp;<span class="ctn ctn4 fright">{{ __('t_ingame.messages.spy_activity') }}: {{ $activity_summary }}</span>
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_class') }}:</span>
    &nbsp;
    {{ $player_class }}
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_alliance_class') }}:</span>
    &nbsp;
    <span class="alliance_class small {{ $alliance_class_machine ?? 'none' }}">{{ $alliance_class_name ?? __('t_ingame.messages.spy_no_alliance_class') }}</span>
</div>

<br>

@php
    $smallCargoUrl = route('fleet.index', [
        'galaxy' => $galaxy,
        'system' => $system,
        'position' => $position,
        'type' => $planet_type,
        'mission' => 1,
        'am202' => $small_cargos_needed,
    ]);
    $largeCargoUrl = route('fleet.index', [
        'galaxy' => $galaxy,
        'system' => $system,
        'position' => $position,
        'type' => $planet_type,
        'mission' => 1,
        'am203' => $large_cargos_needed,
    ]);
    $lootTooltip = __('t_ingame.messages.spy_loot') . ': ' . \OGame\Facades\AppUtil::formatNumberLong($loot_total);
    if ($loot_total > 0) {
        $lootTooltip .= '<br/><a href="' . e($smallCargoUrl) . '">' . __('t_ingame.messages.spy_small_cargo_short') . ': ' . \OGame\Facades\AppUtil::formatNumberLong($small_cargos_needed) . '</a>'
            . '<br/><a href="' . e($largeCargoUrl) . '">' . __('t_ingame.messages.spy_large_cargo_short') . ': ' . \OGame\Facades\AppUtil::formatNumberLong($large_cargos_needed) . '</a><br/>';
    }
@endphp

<div class="compacting">
    <span class="ctn ctn4">
        <span class="resspan">{{ __('t_ingame.fleet.metal') }}: {{ $resources->metal->getFormattedLong() }}</span>
        <span class="resspan">{{ __('t_ingame.fleet.crystal') }}: {{ $resources->crystal->getFormattedLong() }}</span>
        <span class="resspan">{{ __('t_ingame.fleet.deuterium') }}: {{ $resources->deuterium->getFormattedLong() }}</span>
    </span>
    <span class="ctn ctn4 fright tooltipRight tooltipClose" title="{{ $lootTooltip }}">{{ __('t_ingame.messages.spy_resources') }}: {{ \OGame\Facades\AppUtil::formatNumber($resources_total) }}</span>
</div>

<div class="compacting">
    <span class="ctn ctn4">{{ __('t_ingame.messages.spy_loot') }}: {{ $loot_percentage }}%</span>
    <span class="fright">{{ __('t_ingame.messages.spy_counter_esp') }}: {{ $counter_espionage_chance }}%</span>
</div>

<div class="compacting">
    <span class="ctn ctn4 tooltipLeft" title="{{ __('t_ingame.messages.spy_fleets') }}: {{ $fleet_value !== null ? \OGame\Facades\AppUtil::formatNumberLong($fleet_value) : __('t_ingame.messages.spy_not_scanned') }}">{{ __('t_ingame.messages.spy_fleets') }}: {{ $fleet_value !== null ? \OGame\Facades\AppUtil::formatNumber($fleet_value) : __('t_ingame.messages.spy_not_scanned') }}</span>
    <span class="ctn ctn4 fright tooltipRight" title="{{ __('t_ingame.messages.spy_defense') }}: {{ $defense_value !== null ? \OGame\Facades\AppUtil::formatNumberLong($defense_value) : __('t_ingame.messages.spy_not_scanned') }}">{{ __('t_ingame.messages.spy_defense') }}: {{ $defense_value !== null ? \OGame\Facades\AppUtil::formatNumber($defense_value) : __('t_ingame.messages.spy_not_scanned') }}</span>
</div>

@if (!empty($simulate_url))
<div class="compacting" style="margin-top:4px;">
    <a href="{{ $simulate_url }}" class="txt_link">{{ __('t_ingame.simulator.simulate_report') }}</a>
</div>
@endif

<br>
