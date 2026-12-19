@extends('ingame.layouts.main')

@section('content')
    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>
    <div id="inhalt">
        <div id="planet" style="background-image:url(/img/iron-armada/banners/directives.jpg);height:190px;background-size:cover;background-position:center;">
            <div id="header_text">
                <h2>{{ __('t_ingame.events.admin_title') }}</h2>
            </div>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_ingame.events.admin_title') }}</h2>
            </div>
            <div class="content" style="padding:14px;">
                @if (session('success'))
                    <div class="alert alert-success" style="margin-bottom:12px;">{{ session('success') }}</div>
                @endif

                <div class="ia-admin-card" style="margin-bottom:14px;">
                    <h3>{{ __('t_ingame.events.current_status') }}</h3>
                    @if ($active_summary !== null)
                        <p style="margin:0 0 8px;">
                            <span class="ia-status-pill is-ok">{{ __('t_ingame.events.status_live') }}</span>
                            <strong style="margin-left:8px;color:#f5b942;">{{ $active_summary['title'] }}</strong>
                            — {{ implode(' • ', $active_summary['badges']) }}
                            @if ($active_summary['ends_at'] > 0)
                                <span style="color:#8fb3d1;">({{ __('t_ingame.events.ends_utc', ['time' => \Illuminate\Support\Facades\Date::createFromTimestamp($active_summary['ends_at'])->utc()->format('Y-m-d H:i')]) }})</span>
                            @endif
                        </p>
                        <form method="POST" action="{{ route('admin.events.stop') }}">
                            @csrf
                            <button type="submit" class="btn_blue">{{ __('t_ingame.events.stop_now') }}</button>
                        </form>
                    @else
                        <p style="margin:0;color:#8fb3d1;">
                            <span class="ia-status-pill is-warn">{{ __('t_ingame.events.status_idle') }}</span>
                            <span style="margin-left:8px;">{{ __('t_ingame.events.none_active') }}</span>
                        </p>
                    @endif
                </div>

                <div class="ia-admin-card" style="margin-bottom:14px;">
                    <h3>{{ __('t_ingame.events.quick_presets') }}</h3>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <button type="button" class="btn_blue js-event-preset" data-title="Iron Armada Weekend Surge" data-hours="48" data-exp="2" data-debris="20" data-dir="2">
                            Weekend Surge (48h: 2x Exp / +20% DF / 2x DM)
                        </button>
                        <button type="button" class="btn_blue js-event-preset" data-title="Deep Space Expedition Bonanza" data-hours="24" data-exp="2" data-debris="0" data-dir="1">
                            Expedition Bonanza (24h: 2x Exp)
                        </button>
                        <button type="button" class="btn_blue js-event-preset" data-title="Salvage & Debris Frenzy" data-hours="24" data-exp="1" data-debris="20" data-dir="1">
                            Debris Frenzy (24h: +20% DF)
                        </button>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.events.update') }}" class="ia-admin-card">
                    @csrf
                    <h3>{{ __('t_ingame.events.configure') }}</h3>

                    <table class="members bborder" style="width:100%;font-size:12px;margin-bottom:12px;">
                        <tbody>
                            <tr>
                                <td style="width:220px;"><strong>{{ __('t_ingame.events.field_enabled') }}</strong></td>
                                <td>
                                    <label><input type="checkbox" id="evEnabled" name="enabled" value="1" {{ $config['enabled'] ? 'checked' : '' }}> {{ __('t_ingame.events.enable_event') }}</label>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_title') }}</strong></td>
                                <td><input type="text" id="evTitle" name="title" value="{{ $config['title'] }}" maxlength="80" class="textInput" style="width:320px;"></td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_duration') }}</strong></td>
                                <td>
                                    <input type="number" id="evHours" name="duration_hours" min="0" max="720" value="48" class="textInput" style="width:90px;">
                                    <span style="color:#8fb3d1;font-size:11px;margin-left:6px;">{{ __('t_ingame.events.duration_hint') }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_expedition_mult') }}</strong></td>
                                <td>
                                    <select id="evExp" name="expedition_mult">
                                        @foreach ([1.0 => '1x (Normal)', 1.5 => '1.5x', 2.0 => '2x', 3.0 => '3x'] as $val => $lbl)
                                            <option value="{{ $val }}" {{ abs($config['expedition_mult'] - $val) < 0.01 ? 'selected' : '' }}>{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_debris_bonus') }}</strong></td>
                                <td>
                                    <select id="evDebris" name="debris_bonus_pct">
                                        @foreach ([0 => '+0% (Normal)', 10 => '+10%', 20 => '+20%', 30 => '+30%'] as $val => $lbl)
                                            <option value="{{ $val }}" {{ $config['debris_bonus_pct'] === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_directive_mult') }}</strong></td>
                                <td>
                                    <select id="evDir" name="directive_mult">
                                        @foreach ([1.0 => '1x (Normal)', 1.5 => '1.5x', 2.0 => '2x', 3.0 => '3x'] as $val => $lbl)
                                            <option value="{{ $val }}" {{ abs($config['directive_mult'] - $val) < 0.01 ? 'selected' : '' }}>{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>{{ __('t_ingame.events.field_discord') }}</strong></td>
                                <td>
                                    <label><input type="checkbox" name="announce_discord" value="1" checked> {{ __('t_ingame.events.announce_discord_label') }}</label>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <button type="submit" class="btn_blue" style="font-weight:bold;">{{ __('t_ingame.events.save_button') }}</button>
                </form>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        document.querySelectorAll('.js-event-preset').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('evEnabled').checked = true;
                document.getElementById('evTitle').value = btn.getAttribute('data-title');
                document.getElementById('evHours').value = btn.getAttribute('data-hours');
                document.getElementById('evExp').value = btn.getAttribute('data-exp');
                document.getElementById('evDebris').value = btn.getAttribute('data-debris');
                document.getElementById('evDir').value = btn.getAttribute('data-dir');
            });
        });
    </script>
@endsection
