@php
    $hasBattleActions = !empty($recycle_dispatch_url)
        || !empty($can_respy_target)
        || !empty($intel_url);
@endphp

@if ($hasBattleActions)
    <div class="ia-msg-battle-bar">
        <div class="ia-msg-spy-actions">
            @if (!empty($recycle_dispatch_url) && !empty($recycle_recyclers_needed))
                <a href="{{ $recycle_dispatch_url }}"
                   class="ia-msg-act-btn is-recycle"
                   title="{{ __('t_ingame.messages.battle_dispatch_recyclers_title', [
                       'count' => number_format((int)$recycle_recyclers_needed),
                       'coords' => $defender_planet_coords,
                   ]) }}">
                    {{ (int)$recycle_recyclers_needed === 1
                        ? __('t_ingame.messages.battle_dispatch_recyclers_one')
                        : __('t_ingame.messages.battle_dispatch_recyclers', ['count' => number_format((int)$recycle_recyclers_needed)]) }}
                </a>
            @endif
            @if (!empty($can_respy_target))
                <button type="button"
                        class="ia-msg-act-btn is-spy js-msg-quick-respy"
                        data-galaxy="{{ $defender_planet_galaxy }}"
                        data-system="{{ $defender_planet_system }}"
                        data-position="{{ $defender_planet_position }}"
                        data-type="{{ $defender_planet_type }}"
                        data-coords="{{ $defender_planet_coords }}"
                        title="{{ __('t_ingame.messages.battle_respy_title', ['coords' => $defender_planet_coords]) }}">
                    {{ __('t_ingame.messages.battle_respy') }}
                </button>
            @endif
            @if (!empty($intel_url))
                <a href="{{ $intel_url }}"
                   class="ia-msg-act-btn is-intel"
                   title="{{ __('t_ingame.messages.spy_open_intel_title', ['coords' => $intel_search_coords ?? $defender_planet_coords]) }}">
                    {{ __('t_ingame.messages.spy_open_intel') }}
                </a>
            @endif
        </div>
        <span class="ia-msg-battle-status js-msg-battle-status" role="status" aria-live="polite" hidden></span>
    </div>
@endif
