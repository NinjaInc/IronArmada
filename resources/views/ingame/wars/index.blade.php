@extends('ingame.layouts.main')

@section('content')
    <div id="halloffamecomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-hof-header" style="background-image:url(/img/iron-armada/banners/hall_of_fame.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.diplomacy.universe_wars_title') }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.diplomacy.universe_wars_title') }}</h2>
                    </div>
                    <div class="content" style="padding:14px;">
                        @php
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
                        @endphp
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                <a href="{{ route('halloffame.index') }}" class="btn_blue">&larr; {{ __('t_ingame.hall_of_fame.title') }}</a>
                                <a href="{{ route('alliance.index') }}" class="btn_blue">{{ __('t_ingame.alliance.page_title') }}</a>
                            </div>
                            @if (!empty($has_viewer_active_war))
                                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                    <a href="{{ route('intel.index', ['scope' => 'alliance', 'diplomacy' => 'war']) }}" class="btn_blue ia-war-intel-header-btn">
                                        {{ __('t_ingame.diplomacy.all_alliance_war_intel_btn') }}
                                    </a>
                                    <a href="{{ route('intel.index', ['diplomacy' => 'war']) }}" class="btn_blue">
                                        {{ __('t_ingame.diplomacy.my_war_intel_btn') }}
                                    </a>
                                </div>
                            @endif
                        </div>

                        <div class="ia-admin-card" style="margin-bottom:14px;">
                            <h3>{{ __('t_ingame.diplomacy.active_wars') }} ({{ $active_wars->count() }})</h3>
                            @if ($active_wars->isEmpty())
                                <p style="margin:6px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.diplomacy.no_universe_wars') }}</p>
                            @else
                                @foreach ($active_wars as $war)
                                    @php
                                        $totalDestr = max(1, $war->attacker_destruction + $war->defender_destruction);
                                        $atkPct = (int)round(($war->attacker_destruction / $totalDestr) * 100);
                                        $defPct = 100 - $atkPct;

                                        $enemyAlliance = null;
                                        if (!empty($viewer_alliance_id)) {
                                            if ((int)$war->attacker_alliance_id === (int)$viewer_alliance_id) {
                                                $enemyAlliance = $war->defenderAlliance;
                                            } elseif ((int)$war->defender_alliance_id === (int)$viewer_alliance_id) {
                                                $enemyAlliance = $war->attackerAlliance;
                                            }
                                        }
                                        $enemyIntel = ($enemyAlliance !== null && isset($war_intel_by_enemy[$enemyAlliance->id]))
                                            ? $war_intel_by_enemy[$enemyAlliance->id]
                                            : null;
                                    @endphp
                                    <div style="padding:10px;margin-bottom:10px;background:rgba(224,96,63,.08);border:1px solid rgba(224,96,63,.45);border-radius:2px;">
                                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:6px;">
                                            <strong style="font-size:14px;">
                                                <a class="txt_link" href="{{ route('alliance.info', ['alliance_id' => $war->attacker_alliance_id]) }}" target="_blank">[{{ $war->attackerAlliance->alliance_tag }}] {{ $war->attackerAlliance->alliance_name }}</a>
                                                <span style="color:#ff9b85;margin:0 8px;">VS</span>
                                                <a class="txt_link" href="{{ route('alliance.info', ['alliance_id' => $war->defender_alliance_id]) }}" target="_blank">[{{ $war->defenderAlliance->alliance_tag }}] {{ $war->defenderAlliance->alliance_name }}</a>
                                            </strong>
                                            <span style="font-size:11px;color:#9ab3c9;">
                                                {{ __('t_ingame.diplomacy.battles') }}: <strong>{{ number_format($war->battles_count) }}</strong>
                                                &middot; {{ __('t_ingame.diplomacy.started') }}: {{ $war->started_at->format('Y-m-d H:i') }}
                                            </span>
                                        </div>
                                        @if ($war->reason)
                                            <div style="font-size:11px;color:#dbe7f3;font-style:italic;margin-bottom:6px;">"{{ $war->reason }}"</div>
                                        @endif
                                        <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;">
                                            <span style="color:#f5b942;">[{{ $war->attackerAlliance->alliance_tag }}] {{ number_format($war->attacker_destruction) }} {{ __('t_ingame.diplomacy.destruction_short') }} ({{ number_format($war->attacker_loot) }} {{ __('t_ingame.diplomacy.loot_short') }})</span>
                                            <span style="color:#7cc4ff;">[{{ $war->defenderAlliance->alliance_tag }}] {{ number_format($war->defender_destruction) }} {{ __('t_ingame.diplomacy.destruction_short') }} ({{ number_format($war->defender_loot) }} {{ __('t_ingame.diplomacy.loot_short') }})</span>
                                        </div>
                                        <div style="height:8px;background:#131d29;border-radius:2px;overflow:hidden;display:flex;">
                                            <div style="width:{{ $atkPct }}%;background:#f5b942;"></div>
                                            <div style="width:{{ $defPct }}%;background:#56a8e8;"></div>
                                        </div>

                                        @if ($enemyAlliance !== null && $enemyIntel !== null)
                                            <div class="ia-war-intel-strip">
                                                <div class="ia-war-intel-counts">
                                                    <span class="ia-war-intel-label">{{ __('t_ingame.diplomacy.war_intel_label', ['tag' => $enemyAlliance->alliance_tag]) }}:</span>
                                                    <span class="ia-war-intel-pill is-alliance">
                                                        {{ __('t_ingame.diplomacy.war_intel_alliance_scans', ['count' => $enemyIntel['alliance_targets']]) }}
                                                        @if ($enemyIntel['alliance_loot'] > 0)
                                                            <span class="ia-war-intel-loot">({{ $formatShort($enemyIntel['alliance_loot']) }})</span>
                                                        @endif
                                                    </span>
                                                    <span class="ia-war-intel-pill is-personal">
                                                        {{ __('t_ingame.diplomacy.war_intel_personal_scans', ['count' => $enemyIntel['personal_targets']]) }}
                                                        @if ($enemyIntel['personal_loot'] > 0)
                                                            <span class="ia-war-intel-loot">({{ $formatShort($enemyIntel['personal_loot']) }})</span>
                                                        @endif
                                                    </span>
                                                </div>
                                                <div class="ia-war-intel-links">
                                                    <a href="{{ $enemyIntel['alliance_intel_url'] }}" class="ia-intel-act-btn is-ally-share">
                                                        {{ __('t_ingame.diplomacy.open_alliance_war_intel', ['count' => $enemyIntel['alliance_targets']]) }}
                                                    </a>
                                                    <a href="{{ $enemyIntel['personal_intel_url'] }}" class="ia-intel-act-btn is-raid">
                                                        {{ __('t_ingame.diplomacy.open_personal_war_intel', ['count' => $enemyIntel['personal_targets']]) }}
                                                    </a>
                                                </div>
                                            </div>
                                        @endif

                                        @php
                                            $warBattles = $war_battles_by_war[$war->id] ?? [];
                                        @endphp
                                        <div class="ia-war-feed-box" data-war-feed="{{ $war->id }}">
                                            <div class="ia-war-feed-head">
                                                <span class="ia-war-feed-title">{{ __('t_ingame.diplomacy.war_feed_title') }}</span>
                                                @if (!empty($warBattles))
                                                    <span class="ia-war-feed-count">{{ __('t_ingame.diplomacy.war_feed_showing', ['count' => count($warBattles)]) }}</span>
                                                @endif
                                            </div>
                                            @if (empty($warBattles))
                                                <div class="ia-war-feed-empty">{{ __('t_ingame.diplomacy.war_feed_empty') }}</div>
                                            @else
                                                <div class="ia-war-feed-list">
                                                    @foreach ($warBattles as $battle)
                                                        @php
                                                            $netDelta = (int)$battle['net_destruction_delta'];
                                                            $netSign = $netDelta > 0 ? '+' : ($netDelta < 0 ? '-' : '');
                                                            $netFormatted = $netSign . $formatShort(abs($netDelta));
                                                            $netTone = $netDelta > 0 ? 'is-pos' : ($netDelta < 0 ? 'is-neg' : 'is-even');
                                                            $atkTagTone = !empty($battle['attacker_is_war_initiator']) ? 'is-initiator' : 'is-defender';
                                                            $defTagTone = !empty($battle['attacker_is_war_initiator']) ? 'is-defender' : 'is-initiator';
                                                        @endphp
                                                        <div class="ia-war-feed-row" data-war-battle-id="{{ $battle['report_id'] }}">
                                                            <div class="ia-war-feed-main">
                                                                <span class="ia-war-feed-age" title="{{ $battle['created_at_utc'] }}">
                                                                    {{ __('t_ingame.diplomacy.war_feed_ago', ['age' => $battle['age_formatted']]) }}
                                                                </span>
                                                                <span class="ia-war-feed-matchup">
                                                                    <span class="ia-war-feed-tag {{ $atkTagTone }}">[{{ $battle['attacker_alliance_tag'] }}]</span>
                                                                    @if ($battle['attacker_profile_url'])
                                                                        <a href="{{ $battle['attacker_profile_url'] }}" class="ia-war-feed-player">{{ $battle['attacker_name'] }}</a>
                                                                    @else
                                                                        <strong class="ia-war-feed-player">{{ $battle['attacker_name'] }}</strong>
                                                                    @endif
                                                                    <span class="ia-war-feed-arrow" aria-hidden="true">&rarr;</span>
                                                                    <span class="ia-war-feed-tag {{ $defTagTone }}">[{{ $battle['defender_alliance_tag'] }}]</span>
                                                                    @if ($battle['defender_profile_url'])
                                                                        <a href="{{ $battle['defender_profile_url'] }}" class="ia-war-feed-player">{{ $battle['defender_name'] }}</a>
                                                                    @else
                                                                        <strong class="ia-war-feed-player">{{ $battle['defender_name'] }}</strong>
                                                                    @endif
                                                                    <span class="ia-war-feed-coords">[{{ $battle['coords'] }}]</span>
                                                                    @if (!empty($battle['is_moon']))
                                                                        <span class="ia-war-feed-pill is-moon">{{ __('t_ingame.diplomacy.war_feed_moon_tag') }}</span>
                                                                    @endif
                                                                    @if (!empty($battle['moon_created']))
                                                                        <span class="ia-war-feed-pill is-moon-formed">{{ __('t_ingame.diplomacy.war_feed_moon_created') }}</span>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                            <div class="ia-war-feed-metrics">
                                                                <div class="ia-war-feed-deltas">
                                                                    <span class="ia-war-feed-pill is-dealt" title="{{ number_format($battle['attacker_destruction']) }}">
                                                                        {{ __('t_ingame.diplomacy.war_feed_dealt_short', ['val' => $formatShort($battle['attacker_destruction'])]) }}
                                                                    </span>
                                                                    <span class="ia-war-feed-pill is-lost" title="{{ number_format($battle['defender_destruction']) }}">
                                                                        {{ __('t_ingame.diplomacy.war_feed_lost_short', ['val' => $formatShort($battle['defender_destruction'])]) }}
                                                                    </span>
                                                                    <span class="ia-war-feed-pill is-net {{ $netTone }}" title="{{ number_format($netDelta) }}">
                                                                        {{ __('t_ingame.diplomacy.war_feed_net_delta', ['delta' => $netFormatted]) }}
                                                                    </span>
                                                                    @if ($battle['loot_total'] > 0)
                                                                        <span class="ia-war-feed-pill is-loot" title="{{ number_format($battle['loot_total']) }}">
                                                                            {{ __('t_ingame.diplomacy.war_feed_loot_pill', ['val' => $formatShort($battle['loot_total'])]) }}
                                                                        </span>
                                                                    @endif
                                                                    @if ($battle['debris_total'] > 0)
                                                                        <span class="ia-war-feed-pill is-debris" title="{{ number_format($battle['debris_total']) }}">
                                                                            {{ __('t_ingame.diplomacy.war_feed_debris_pill', ['val' => $formatShort($battle['debris_total'])]) }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                                <div class="ia-war-feed-actions">
                                                                    <a href="{{ $battle['share_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-muted">
                                                                        {{ __('t_ingame.diplomacy.war_feed_report_btn') }}
                                                                    </a>
                                                                    <a href="{{ $battle['intel_url'] }}" class="ia-intel-act-btn is-raid" title="{{ __('t_ingame.diplomacy.war_feed_intel_title') }}">
                                                                        {{ __('t_ingame.diplomacy.war_feed_intel_btn') }}
                                                                    </a>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </div>

                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.diplomacy.past_wars') }}</h3>
                            @if ($past_wars->isEmpty())
                                <p style="margin:6px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.diplomacy.no_past_wars') }}</p>
                            @else
                                <table class="members bborder" style="width:100%;font-size:12px;">
                                    <thead>
                                        <tr>
                                            <th>{{ __('t_ingame.diplomacy.col_conflict') }}</th>
                                            <th style="text-align:right;">{{ __('t_ingame.diplomacy.col_score') }}</th>
                                            <th style="text-align:right;">{{ __('t_ingame.diplomacy.battles') }}</th>
                                            <th>{{ __('t_ingame.diplomacy.col_outcome') }}</th>
                                            <th>{{ __('t_ingame.diplomacy.col_ended') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($past_wars as $war)
                                            <tr>
                                                <td>[{{ $war->attackerAlliance->alliance_tag }}] {{ $war->attackerAlliance->alliance_name }} vs [{{ $war->defenderAlliance->alliance_tag }}] {{ $war->defenderAlliance->alliance_name }}</td>
                                                <td style="text-align:right;">{{ number_format($war->attacker_destruction) }} - {{ number_format($war->defender_destruction) }}</td>
                                                <td style="text-align:right;">{{ number_format($war->battles_count) }}</td>
                                                <td>
                                                    @if ($war->winnerAlliance)
                                                        <strong style="color:#f5b942;">[{{ $war->winnerAlliance->alliance_tag }}]</strong>
                                                    @else
                                                        {{ __('t_ingame.diplomacy.draw') }}
                                                    @endif
                                                    ({{ $war->end_reason === 'surrender' ? __('t_ingame.diplomacy.ended_surrender') : __('t_ingame.diplomacy.ended_peace') }})
                                                </td>
                                                <td>{{ $war->ended_at?->format('Y-m-d') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
