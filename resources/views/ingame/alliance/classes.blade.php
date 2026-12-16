{{-- Alliance Classes Tab --}}
@php
    $classes = [
        [
            'id' => 1,
            'machine' => 'warrior',
            'name' => __('t_ingame.alliance.class_warriors'),
            'bonuses' => [
                __('t_ingame.alliance.warrior_bonus_1'),
                __('t_ingame.alliance.warrior_bonus_2'),
                __('t_ingame.alliance.warrior_bonus_3'),
                __('t_ingame.alliance.warrior_bonus_4'),
            ],
        ],
        [
            'id' => 2,
            'machine' => 'trader',
            'name' => __('t_ingame.alliance.class_traders'),
            'bonuses' => [
                __('t_ingame.alliance.trader_bonus_1'),
                __('t_ingame.alliance.trader_bonus_2'),
                __('t_ingame.alliance.trader_bonus_3'),
                __('t_ingame.alliance.trader_bonus_4'),
                __('t_ingame.alliance.trader_bonus_5'),
            ],
        ],
        [
            'id' => 3,
            'machine' => 'explorer',
            'name' => __('t_ingame.alliance.class_researchers'),
            'bonuses' => [
                __('t_ingame.alliance.researcher_bonus_1'),
                __('t_ingame.alliance.researcher_bonus_2'),
                __('t_ingame.alliance.researcher_bonus_3'),
            ],
        ],
    ];
    $activeClassId = $currentClass?->value;
    $canAfford = ($changeCost ?? 0) === 0 || ($userDarkMatter ?? 0) >= ($changeCost ?? 0);
@endphp

<div id="allianceclassselection">
    <div class="content">
        <h2>{{ __('t_ingame.alliance.select_class_title') }}</h2>
        <p>{{ __('t_ingame.alliance.select_class_note') }}</p>

        <div class="allianceclass boxes">
            @foreach ($classes as $cls)
                @php
                    $isActive = $activeClassId === $cls['id'];
                    $canSelect = !$isActive && ($canManageClass ?? false) && $canAfford;
                @endphp
                <div class="allianceclass box {{ $isActive ? 'selected' : '' }}"
                     data-alliance-class-id="{{ $cls['id'] }}"
                     data-alliance-class-name="{{ $cls['name'] }}"
                     data-alliance-class-price="{{ $changeCost ?? 0 }}">
                    <div class="buttons">
                        @if ($isActive)
                            <a class="build-it_disabled" href="javascript:void(0);">
                                <span>{{ __('t_ingame.alliance.class_active') }}</span>
                            </a>
                        @elseif (!($canManageClass ?? false))
                            <a class="build-it_disabled tooltip js_hideTipOnMobile" href="javascript:void(0);"
                               data-tooltip-title="{{ __('t_ingame.alliance.class_no_permission') }}">
                                <span>{{ ($changeCost ?? 0) === 0 ? __('t_ingame.alliance.class_activate_free') : __('t_ingame.alliance.buy_for') . ' ' . number_format($changeCost) . ' DM' }}</span>
                            </a>
                        @elseif (!$canAfford)
                            <a class="build-it_disabled tooltip js_hideTipOnMobile nodarkmatter" href="javascript:void(0);"
                               data-tooltip-title="{{ __('t_ingame.alliance.no_dark_matter') }}">
                                <span>{{ __('t_ingame.alliance.buy_for') }}<br>{{ number_format($changeCost) }} DM</span>
                            </a>
                        @else
                            <a class="build-it js_select_alliance_class" href="javascript:void(0);"
                               data-class-id="{{ $cls['id'] }}">
                                <span>
                                    @if (($changeCost ?? 0) === 0)
                                        {{ __('t_ingame.alliance.class_activate_free') }}
                                    @else
                                        {{ __('t_ingame.alliance.buy_for') }}<br>{{ number_format($changeCost) }} DM
                                    @endif
                                </span>
                            </a>
                        @endif
                    </div>
                    <div class="sprite allianceclass large {{ $cls['machine'] }}"></div>
                    <div class="boxClassBoni">
                        <h2>{{ $cls['name'] }}</h2>
                        <ul>
                            @foreach ($cls['bonuses'] as $bonus)
                                <li class="allianceclass bonus">{{ $bonus }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>

        <br>
    </div>
</div>

<script type="text/javascript">
    $(document).ready(function() {
        $('.js_select_alliance_class').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var classId = $(this).data('class-id');

            $.ajax({
                url: @json(route('alliance.action.select_class')),
                type: 'POST',
                dataType: 'json',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    class_id: classId
                },
                success: function(response) {
                    if (response.status === 'success') {
                        fadeBox(response.message, false);
                        if (typeof alliance !== 'undefined' && typeof alliance.loadTab === 'function') {
                            alliance.loadTab('classes');
                        } else {
                            window.location.reload();
                        }
                    } else {
                        fadeBox(response.message || 'Error', true);
                    }
                },
                error: function(xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error';
                    fadeBox(msg, true);
                }
            });
        });
    });
</script>
