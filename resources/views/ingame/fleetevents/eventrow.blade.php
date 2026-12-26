@php /** @var \OGame\ViewModels\FleetEventRowViewModel $fleet_event_row */ @endphp

@if ($fleet_event_row->is_return_trip)
    <tr class="eventFleet" id="eventRow-{{ $fleet_event_row->id }}"
        data-mission-type="{{ $fleet_event_row->mission_type }}"
        data-return-flight="true"
        data-arrival-time="{{ $fleet_event_row->mission_time_arrival }}"
    >
        <td class="countDown">
            <span id="counter-eventlist-{{ $fleet_event_row->id }}" class="friendly textBeefy">
                load...
            </span>
        </td>
        <td class="arrivalTime">{{ date('H:i:s', $fleet_event_row->mission_time_arrival) }} Clock</td>
        <td class="missionFleet">
            <img src="/img/iron-armada/ui/mission_return.webp" width="18" height="18" class="tooltipHTML ia-mission-icon"
                 title="Own fleet | {{ $fleet_event_row->mission_label }} (R)" alt=""/>
        </td>

        <td class="originFleet">
            @switch ($fleet_event_row->destination_planet_type)
                @case (OGame\Models\Enums\PlanetType::Planet)
                    <figure class="planetIcon planet js_hideTipOnMobile"
                            title="Planet"></figure>{{ $fleet_event_row->destination_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::Moon)
                    <figure class="planetIcon moon js_hideTipOnMobile"
                            title="Moon"></figure>{{ $fleet_event_row->destination_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::DebrisField)
                    <figure class="planetIcon tf js_hideTipOnMobile" title="Debris Field"></figure>debris field
                    @break
                @case (OGame\Models\Enums\PlanetType::DeepSpace)
                    <span class="deep-space-text">{{ __('Deep space') }}</span>
                    @break
            @endswitch
        </td>
        <td class="coordsOrigin">
            <a href="{{ route('galaxy.index', ['galaxy' => $fleet_event_row->destination_planet_coords->galaxy, 'system' => $fleet_event_row->destination_planet_coords->system]) }}"
               target="_top">
                [{{ $fleet_event_row->destination_planet_coords->asString() }}]
            </a>
        </td>

        <td class="detailsFleet">
            <span>{{ $fleet_event_row->fleet_unit_count }}</span>
        </td>
        <td class="icon_movement_reserve">
            <span class="tooltip tooltipRight tooltipClose"
                  title="&lt;div class=&quot;htmlTooltip&quot;&gt;
    &lt;h1&gt;@lang('Fleet details'):&lt;/h1&gt;
    &lt;div class=&quot;splitLine&quot;&gt;&lt;/div&gt;
            &lt;table cellpadding=&quot;0&quot; cellspacing=&quot;0&quot; class=&quot;fleetinfo&quot;&gt;
            &lt;tr&gt;
                &lt;th colspan=&quot;3&quot;&gt;@lang('Ships'):&lt;/th&gt;
            &lt;/tr&gt;
            @php /** @var \OGame\GameObjects\Models\Units\UnitCollection $fleet_unit */ @endphp
            @foreach ($fleet_event_row->fleet_units->units as $fleet_unit)
                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;{{ $fleet_unit->unitObject->title }}:&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_unit->amount }}&lt;/td&gt;
                &lt;/tr&gt;
            @endforeach

                &lt;tr&gt;
                    &lt;th colspan=&quot;3&quot;&gt;&nbsp;&lt;/th&gt;
                &lt;/tr&gt;

                &lt;tr&gt;
                    &lt;th colspan=&quot;3&quot;&gt;@lang('Shipment'):&lt;/th&gt;
                &lt;/tr&gt;

                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Metal'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->metal->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;

                                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Crystal'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->crystal->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;
                                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Deuterium'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->deuterium->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;
            &lt;/table&gt;
    &lt;/div&gt;
">
                &nbsp;
            </span>
        </td>

        <td class="destFleet">
            @switch ($fleet_event_row->origin_planet_type)
                @case (OGame\Models\Enums\PlanetType::Planet)
                    <figure class="planetIcon planet js_hideTipOnMobile"
                            title="Planet"></figure>{{ $fleet_event_row->origin_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::Moon)
                    <figure class="planetIcon moon js_hideTipOnMobile"
                            title="Moon"></figure>{{ $fleet_event_row->origin_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::DebrisField)
                    <figure class="planetIcon tf js_hideTipOnMobile" title="Debris Field"></figure>debris field
                    @break
                @case (OGame\Models\Enums\PlanetType::DeepSpace)
                    <span class="deep-space-text">{{ __('Deep space') }}</span>
                    @break
            @endswitch
        </td>
        <td class="destCoords">
            <a href="{{ route('galaxy.index', ['galaxy' => $fleet_event_row->origin_planet_coords->galaxy, 'system' => $fleet_event_row->origin_planet_coords->system]) }}"
               target="_top">
                [{{ $fleet_event_row->origin_planet_coords->asString() }}]
            </a>
        </td>

        <td class="sendMail">
        </td>
        <td class="sendProbe">
        </td>
        <td class="sendMail">
            @if ($fleet_event_row->destination_player_id !== null && $fleet_event_row->destination_player_id !== auth()->id())
                <a href="javascript:void(0)" class="sendMail js_openChat tooltip" data-playerid="{{ $fleet_event_row->destination_player_id }}" title="{{ $fleet_event_row->destination_player_name }}"><span class="icon icon_chat"></span></a>
            @endif
        </td>
    </tr>
@else
    <tr class="eventFleet" id="eventRow-{{ $fleet_event_row->id }}"
        data-mission-type="{{ $fleet_event_row->mission_type }}"
        data-return-flight="false"
        data-arrival-time="{{ $fleet_event_row->mission_time_arrival }}"
    >
        <td class="countDown">
        <span id="counter-eventlist-{{ $fleet_event_row->id }}" class="friendly textBeefy">
                    load...
        </span>
        </td>
        <td class="arrivalTime">
            {{ date('H:i:s', $fleet_event_row->mission_time_arrival) }} Clock
            @if ($fleet_event_row->is_recallable && $fleet_event_row->active_recall_time > 0)
                @php
                    $evRecallUtc = \Illuminate\Support\Facades\Date::createFromTimestamp($fleet_event_row->active_recall_time, 'UTC');
                @endphp
                <span class="ia-ev-recall-clock"
                      data-recall-title-tpl="{{ __('t_ingame.fleet.recall_return_clock_title', ['time' => ':time']) }}"
                      title="{{ __('t_ingame.fleet.recall_return_clock_title', ['time' => $evRecallUtc->format('Y-m-d H:i:s') . ' UTC']) }}">
                    &#8617;
                    <time class="js-recall-return-clock"
                          datetime="{{ $evRecallUtc->toIso8601String() }}"
                          data-departure="{{ $fleet_event_row->time_departure }}"
                          data-physical-arrival="{{ $fleet_event_row->physical_arrival_time }}">
                        {{ $evRecallUtc->format('H:i:s') }} UTC
                    </time>
                </span>
            @endif
        </td>
        <td class="missionFleet">
            @if ($fleet_event_row->is_pirate)
                <img src="/img/iron-armada/ui/mission_pirate.webp" width="18" height="18" class="tooltipHTML ia-mission-icon"
                     title="Pirate raid | {{ $fleet_event_row->mission_label }}" alt=""/>
            @else
                <img src="/img/fleet/{{ $fleet_event_row->mission_type }}.gif" class="tooltipHTML"
                     title="Own fleet | {{ $fleet_event_row->mission_label }}" alt=""/>
            @endif
        </td>

        <td class="originFleet">
            @switch ($fleet_event_row->origin_planet_type)
                @case (OGame\Models\Enums\PlanetType::Planet)
                    <figure class="planetIcon planet js_hideTipOnMobile"
                            title="Planet"></figure>{{ $fleet_event_row->origin_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::Moon)
                    <figure class="planetIcon moon js_hideTipOnMobile"
                            title="Moon"></figure>{{ $fleet_event_row->origin_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::DebrisField)
                    <figure class="planetIcon tf js_hideTipOnMobile" title="Debris Field"></figure>debris field
                    @break
                @case (OGame\Models\Enums\PlanetType::DeepSpace)
                    <span class="deep-space-text">{{ __('Deep space') }}</span>
                    @break
            @endswitch
        </td>
        <td class="coordsOrigin">
            <a href="{{ route('galaxy.index', ['galaxy' => $fleet_event_row->origin_planet_coords->galaxy, 'system' => $fleet_event_row->origin_planet_coords->system]) }}"
               target="_top">
                [{{ $fleet_event_row->origin_planet_coords->asString() }}]
            </a>
        </td>

        <td class="detailsFleet">
            <span>{{ $fleet_event_row->fleet_unit_count }}</span>
        </td>
        <td class="icon_movement">
            <span class="tooltip tooltipRight tooltipClose"
                  title="&lt;div class=&quot;htmlTooltip&quot;&gt;
    &lt;h1&gt;@lang('Fleet details'):&lt;/h1&gt;
    &lt;div class=&quot;splitLine&quot;&gt;&lt;/div&gt;
            &lt;table cellpadding=&quot;0&quot; cellspacing=&quot;0&quot; class=&quot;fleetinfo&quot;&gt;
            &lt;tr&gt;
                &lt;th colspan=&quot;3&quot;&gt;@lang('Ships'):&lt;/th&gt;
            &lt;/tr&gt;
            @php /** @var \OGame\GameObjects\Models\Units\UnitCollection $fleet_unit */ @endphp
            @foreach ($fleet_event_row->fleet_units->units as $fleet_unit)
                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;{{ $fleet_unit->unitObject->title }}:&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_unit->amount }}&lt;/td&gt;
                &lt;/tr&gt;
            @endforeach

                &lt;tr&gt;
                    &lt;th colspan=&quot;3&quot;&gt;&nbsp;&lt;/th&gt;
                &lt;/tr&gt;

                &lt;tr&gt;
                    &lt;th colspan=&quot;3&quot;&gt;@lang('Shipment'):&lt;/th&gt;
                &lt;/tr&gt;

                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Metal'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->metal->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;

                                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Crystal'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->crystal->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;
                                &lt;tr&gt;
                    &lt;td colspan=&quot;2&quot;&gt;@lang('Deuterium'):&lt;/td&gt;
                    &lt;td class=&quot;value&quot;&gt;{{ $fleet_event_row->resources->deuterium->getFormattedLong() }}&lt;/td&gt;
                &lt;/tr&gt;
            &lt;/table&gt;
    &lt;/div&gt;
">
                &nbsp;
            </span>
        </td>

        <td class="destFleet">
            @switch ($fleet_event_row->destination_planet_type)
                @case (OGame\Models\Enums\PlanetType::Planet)
                    <figure class="planetIcon planet js_hideTipOnMobile"
                            title="Planet"></figure>{{ $fleet_event_row->destination_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::Moon)
                    <figure class="planetIcon moon js_hideTipOnMobile"
                            title="Moon"></figure>{{ $fleet_event_row->destination_planet_name }}
                    @break
                @case (OGame\Models\Enums\PlanetType::DebrisField)
                    <figure class="planetIcon tf js_hideTipOnMobile" title="Debris Field"></figure>debris field
                    @break
                @case (OGame\Models\Enums\PlanetType::DeepSpace)
                    <span class="deep-space-text">{{ __('Deep space') }}</span>
                    @break
            @endswitch
        </td>
        <td class="destCoords">
            <a href="{{ route('galaxy.index', ['galaxy' => $fleet_event_row->destination_planet_coords->galaxy, 'system' => $fleet_event_row->destination_planet_coords->system]) }}"
               target="_top">
                [{{ $fleet_event_row->destination_planet_coords->asString() }}]
            </a>
        </td>
        <td class="sendMail">
            @if ($fleet_event_row->is_recallable)
                @php
                    $evRecallTipUtc = \Illuminate\Support\Facades\Date::createFromTimestamp($fleet_event_row->active_recall_time, 'UTC');
                @endphp
                <span class="reversal reversal_time" ref="{{ $fleet_event_row->id }}">
                    <a class="icon_link tooltipHTML recallFleet" data-fleet-id="{{ $fleet_event_row->real_mission_id }}"
                       title="{{ __('t_ingame.fleet.recall') }}:| {{ $evRecallTipUtc->format('d.m.Y') }}<br>{{ $evRecallTipUtc->format('H:i:s') }} UTC">
                        <img src="/img/iron-armada/ui/mission_return.webp" height="16" width="16" class="ia-mission-icon" alt=""/>
                    </a>
                </span>
            @endif
        </td>
        <td class="sendProbe">
            @if ($fleet_event_row->can_respy_target)
                @php $evCoordsStr = $fleet_event_row->destination_planet_coords->asString(); @endphp
                <span class="ia-ev-quick-actions">
                    <button type="button"
                            class="ia-ev-act-btn is-spy js-fleet-quick-respy"
                            data-galaxy="{{ $fleet_event_row->destination_planet_coords->galaxy }}"
                            data-system="{{ $fleet_event_row->destination_planet_coords->system }}"
                            data-position="{{ $fleet_event_row->destination_planet_coords->position }}"
                            data-type="{{ $fleet_event_row->destination_planet_type->value }}"
                            data-coords="{{ $evCoordsStr }}"
                            title="{{ __('t_ingame.fleet.quick_respy_title', ['coords' => $evCoordsStr]) }}">
                        {{ __('t_ingame.fleet.quick_respy_short') }}
                    </button>
                    @if (!empty($fleet_event_row->intel_url))
                        <a href="{{ $fleet_event_row->intel_url }}"
                           target="_top"
                           class="ia-ev-act-btn is-intel"
                           title="{{ __('t_ingame.fleet.quick_open_intel_title', ['coords' => $evCoordsStr]) }}">
                            {{ __('t_ingame.fleet.quick_open_intel_short') }}
                        </a>
                    @endif
                </span>
            @endif
        </td>
        <td class="sendMail">
            @if ($fleet_event_row->destination_player_id !== null && $fleet_event_row->destination_player_id !== auth()->id())
                <a href="javascript:void(0)" class="sendMail js_openChat tooltip" data-playerid="{{ $fleet_event_row->destination_player_id }}" title="{{ $fleet_event_row->destination_player_name }}"><span class="icon icon_chat"></span></a>
            @endif
        </td>
    </tr>
@endif

<script type="text/javascript">
    (function ($) {
        // Initialize countdown timer for this fleet mission row
        // When the countdown reaches zero, it calls the checkEvents endpoint to determine
        // which mission rows should be removed from the display (e.g., arrival missions entering hold time)

        // Set up AJAX to include CSRF token for Laravel authentication
        var wrappedCountdown = function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            // Initialize the countdown timer
            // Parameters: countdown element, time remaining (seconds), parent container,
            //             checkEvents URL, mission IDs to check when timer expires
            new eventboxCountdown(
                $("#counter-eventlist-{{ $fleet_event_row->id }}"),
                    {{ $fleet_event_row->mission_time_arrival }} - {{ time() }},
                $("#eventListWrap"),
                "{{ route('fleet.eventlist.checkevents') }}",
                [{{ $fleet_event_row->id }}]
            );
        };
        wrappedCountdown();
    })(jQuery);
</script>

