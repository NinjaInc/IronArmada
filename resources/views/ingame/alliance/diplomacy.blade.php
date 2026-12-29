{{-- Alliance Diplomacy & Wars Tab --}}
<div id="alliancediplomacy" style="padding:12px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
        <h2 style="margin:0;color:#f5b942;">{{ __('t_ingame.diplomacy.title') }}</h2>
        <a href="{{ route('wars.index') }}" class="btn_blue">{{ __('t_ingame.diplomacy.universe_wars_btn') }}</a>
    </div>

    {{-- Active Wars --}}
    <div class="ia-admin-card" style="margin-bottom:12px;">
        <h3>{{ __('t_ingame.diplomacy.active_wars') }} ({{ $active_wars->count() }})</h3>
        @if ($active_wars->isEmpty())
            <p style="margin:4px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.diplomacy.no_active_wars') }}</p>
        @else
            @foreach ($active_wars as $war)
                @php
                    $totalDestr = max(1, $war->attacker_destruction + $war->defender_destruction);
                    $atkPct = (int)round(($war->attacker_destruction / $totalDestr) * 100);
                    $defPct = 100 - $atkPct;
                    $peaceByUs = $war->peace_proposed_by_alliance_id === $alliance->id;
                    $peaceByEnemy = $war->peace_proposed_by_alliance_id !== null && !$peaceByUs;
                    $enemyAlliance = (int)$war->attacker_alliance_id === (int)$alliance->id
                        ? $war->defenderAlliance
                        : $war->attackerAlliance;
                    $enemyIntel = isset($war_intel_by_enemy[$enemyAlliance->id])
                        ? $war_intel_by_enemy[$enemyAlliance->id]
                        : null;
                @endphp
                <div style="padding:10px;margin-bottom:8px;background:rgba(224,96,63,.08);border:1px solid rgba(224,96,63,.45);border-radius:2px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:6px;">
                        <strong style="color:#fff;font-size:13px;">
                            <a class="txt_link" href="{{ route('alliance.info', ['alliance_id' => $war->attacker_alliance_id]) }}" target="_blank">[{{ $war->attackerAlliance->alliance_tag }}] {{ $war->attackerAlliance->alliance_name }}</a>
                            <span style="color:#ff9b85;margin:0 6px;">VS</span>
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
                    <div style="height:8px;background:#131d29;border-radius:2px;overflow:hidden;display:flex;margin-bottom:8px;">
                        <div style="width:{{ $atkPct }}%;background:#f5b942;"></div>
                        <div style="width:{{ $defPct }}%;background:#56a8e8;"></div>
                    </div>

                    @if ($enemyIntel !== null)
                        <div class="ia-war-intel-strip" style="margin-bottom:8px;">
                            <div class="ia-war-intel-counts">
                                <span class="ia-war-intel-label">{{ __('t_ingame.diplomacy.war_intel_label', ['tag' => $enemyAlliance->alliance_tag]) }}:</span>
                                <span class="ia-war-intel-pill is-alliance">
                                    {{ __('t_ingame.diplomacy.war_intel_alliance_scans', ['count' => $enemyIntel['alliance_targets']]) }}
                                </span>
                                <span class="ia-war-intel-pill is-personal">
                                    {{ __('t_ingame.diplomacy.war_intel_personal_scans', ['count' => $enemyIntel['personal_targets']]) }}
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
                        $enemyRoster = isset($war_roster_by_enemy[$enemyAlliance->id])
                            ? $war_roster_by_enemy[$enemyAlliance->id]
                            : null;
                    @endphp
                    @if ($enemyRoster !== null && $enemyRoster['actionable_members'] > 0)
                        <div class="ia-war-roster-box is-compact" data-war-roster="{{ $enemyAlliance->id }}" style="margin-bottom:8px;">
                            <div class="ia-war-roster-head">
                                <span class="ia-war-roster-title">{{ __('t_ingame.diplomacy.war_roster_title', ['tag' => $enemyAlliance->alliance_tag]) }}</span>
                                <span class="ia-war-roster-cov-text {{ $enemyRoster['unscouted_count'] === 0 ? 'is-full' : '' }}">
                                    {{ __('t_ingame.diplomacy.war_roster_coverage', [
                                        'covered' => $enemyRoster['fresh_covered_members'],
                                        'total' => $enemyRoster['actionable_members'],
                                        'pct' => $enemyRoster['coverage_pct'],
                                    ]) }}
                                </span>
                            </div>
                            @if ($enemyRoster['unscouted_count'] === 0)
                                <div class="ia-war-roster-complete">{{ __('t_ingame.diplomacy.war_roster_all_covered', ['count' => $enemyRoster['actionable_members'], 'tag' => $enemyAlliance->alliance_tag]) }}</div>
                            @else
                                <div class="ia-war-roster-list">
                                    @foreach ($enemyRoster['members'] as $member)
                                        <div class="ia-war-roster-row" data-enemy-user-id="{{ $member['user_id'] }}" data-scan-status="{{ $member['scan_status'] }}">
                                            <div class="ia-war-roster-main">
                                                <span class="ia-war-roster-pill {{ $member['scan_status'] === 'stale' ? 'is-stale' : 'is-unscouted' }}">
                                                    {{ $member['scan_status'] === 'stale'
                                                        ? __('t_ingame.diplomacy.war_roster_badge_stale', ['age' => $member['last_scan_age'] ?? '24h+'])
                                                        : __('t_ingame.diplomacy.war_roster_badge_unscouted') }}
                                                </span>
                                                <a href="{{ $member['profile_url'] }}" class="ia-war-roster-player">{{ $member['username'] }}</a>
                                            </div>
                                            <div class="ia-war-roster-actions">
                                                @if (!empty($member['has_fresh_personal_scan']) && !empty($member['personal_intel_url']))
                                                    <a href="{{ $member['personal_intel_url'] }}" class="ia-intel-act-btn is-ally-share">
                                                        {{ __('t_ingame.diplomacy.war_roster_share_mine_btn') }}
                                                    </a>
                                                @endif
                                                @if (!empty($member['galaxy_url']) && !empty($member['primary_coords']))
                                                    <a href="{{ $member['galaxy_url'] }}" class="ia-intel-act-btn is-spy">
                                                        {{ __('t_ingame.diplomacy.war_roster_galaxy_btn', ['coords' => $member['primary_coords']]) }}
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    @php
                        $warBattles = $war_battles_by_war[$war->id] ?? [];
                    @endphp
                    @if (!empty($warBattles))
                        <div class="ia-war-feed-box is-compact" data-war-feed="{{ $war->id }}" style="margin-bottom:8px;">
                            <div class="ia-war-feed-head">
                                <span class="ia-war-feed-title">{{ __('t_ingame.diplomacy.war_feed_title') }}</span>
                                <a href="{{ route('wars.index') }}" class="ia-war-feed-more">{{ __('t_ingame.diplomacy.war_feed_view_all_wars') }} &rarr;</a>
                            </div>
                            <div class="ia-war-feed-list">
                                @foreach ($warBattles as $battle)
                                    @php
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
                                                <span class="ia-war-feed-player">{{ $battle['attacker_name'] }}</span>
                                                <span class="ia-war-feed-arrow" aria-hidden="true">&rarr;</span>
                                                <span class="ia-war-feed-tag {{ $defTagTone }}">[{{ $battle['defender_alliance_tag'] }}]</span>
                                                <span class="ia-war-feed-player">{{ $battle['defender_name'] }}</span>
                                                <span class="ia-war-feed-coords">[{{ $battle['coords'] }}]</span>
                                            </span>
                                        </div>
                                        <div class="ia-war-feed-actions">
                                            <span class="ia-war-feed-pill is-dealt">{{ __('t_ingame.diplomacy.war_feed_dealt_short', ['val' => number_format($battle['attacker_destruction'])]) }}</span>
                                            @if ($battle['loot_total'] > 0)
                                                <span class="ia-war-feed-pill is-loot">{{ __('t_ingame.diplomacy.war_feed_loot_pill', ['val' => number_format($battle['loot_total'])]) }}</span>
                                            @endif
                                            <a href="{{ $battle['share_url'] }}" target="_blank" rel="noopener noreferrer" class="ia-intel-act-btn is-muted">
                                                {{ __('t_ingame.diplomacy.war_feed_report_btn') }}
                                            </a>
                                            <a href="{{ $battle['intel_url'] }}" class="ia-intel-act-btn is-raid" title="{{ __('t_ingame.diplomacy.war_feed_intel_title') }}">
                                                {{ __('t_ingame.diplomacy.war_feed_intel_btn') }}
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($canManage)
                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            @if ($peaceByUs)
                                <span class="ia-status-pill is-warn">{{ __('t_ingame.diplomacy.peace_pending_enemy') }}</span>
                            @elseif ($peaceByEnemy)
                                <button type="button" class="btn_blue js-dip-peace" data-war-id="{{ $war->id }}">{{ __('t_ingame.diplomacy.accept_peace_btn') }}</button>
                            @else
                                <button type="button" class="btn_blue js-dip-peace" data-war-id="{{ $war->id }}">{{ __('t_ingame.diplomacy.propose_peace_btn') }}</button>
                            @endif
                            <button type="button" class="btn_blue js-dip-surrender" data-war-id="{{ $war->id }}">{{ __('t_ingame.diplomacy.surrender_btn') }}</button>
                        </div>
                    @endif
                </div>
            @endforeach
        @endif
    </div>

    {{-- Active Pacts & Pending Proposals --}}
    <div class="ia-admin-grid" style="margin:0 0 12px;">
        <div class="ia-admin-card">
            <h3>{{ __('t_ingame.diplomacy.active_pacts') }} ({{ count($active_pacts) }})</h3>
            @if (empty($active_pacts))
                <p style="margin:4px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.diplomacy.no_active_pacts') }}</p>
            @else
                <table class="members bborder" style="width:100%;font-size:11px;">
                    <tbody>
                        @foreach ($active_pacts as $pact)
                            <tr>
                                <td>
                                    <span class="ia-status-pill {{ $pact['type'] === 'allied' ? 'is-ok' : 'is-warn' }}">
                                        {{ $pact['type'] === 'allied' ? __('t_ingame.diplomacy.type_allied') : __('t_ingame.diplomacy.type_nap') }}
                                    </span>
                                </td>
                                <td>
                                    <a class="txt_link" href="{{ route('alliance.info', ['alliance_id' => $pact['other']->id]) }}" target="_blank">
                                        [{{ $pact['other']->alliance_tag }}] {{ $pact['other']->alliance_name }}
                                    </a>
                                    @if ($pact['note'])<div style="color:#8fb3d1;">{{ $pact['note'] }}</div>@endif
                                </td>
                                @if ($canManage)
                                    <td style="text-align:right;">
                                        <button type="button" class="btn_blue js-dip-dissolve" data-relation-id="{{ $pact['id'] }}">{{ __('t_ingame.diplomacy.dissolve_btn') }}</button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="ia-admin-card">
            <h3>{{ __('t_ingame.diplomacy.pending_proposals') }} ({{ count($incoming_proposals) + count($outgoing_proposals) }})</h3>
            @if (empty($incoming_proposals) && empty($outgoing_proposals))
                <p style="margin:4px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.diplomacy.no_proposals') }}</p>
            @else
                <table class="members bborder" style="width:100%;font-size:11px;">
                    <tbody>
                        @foreach ($incoming_proposals as $prop)
                            <tr>
                                <td>
                                    <strong>{{ __('t_ingame.diplomacy.incoming') }}</strong>:
                                    {{ $prop['type'] === 'allied' ? __('t_ingame.diplomacy.type_allied') : __('t_ingame.diplomacy.type_nap') }}
                                    — [{{ $prop['other']->alliance_tag }}] {{ $prop['other']->alliance_name }}
                                </td>
                                @if ($canManage)
                                    <td style="text-align:right;white-space:nowrap;">
                                        <button type="button" class="btn_blue js-dip-accept" data-relation-id="{{ $prop['id'] }}">{{ __('t_ingame.diplomacy.accept_btn') }}</button>
                                        <button type="button" class="btn_blue js-dip-dissolve" data-relation-id="{{ $prop['id'] }}">{{ __('t_ingame.diplomacy.reject_btn') }}</button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        @foreach ($outgoing_proposals as $prop)
                            <tr>
                                <td>
                                    <strong>{{ __('t_ingame.diplomacy.outgoing') }}</strong>:
                                    {{ $prop['type'] === 'allied' ? __('t_ingame.diplomacy.type_allied') : __('t_ingame.diplomacy.type_nap') }}
                                    — [{{ $prop['other']->alliance_tag }}] {{ $prop['other']->alliance_name }}
                                </td>
                                @if ($canManage)
                                    <td style="text-align:right;">
                                        <button type="button" class="btn_blue js-dip-dissolve" data-relation-id="{{ $prop['id'] }}">{{ __('t_ingame.diplomacy.withdraw_btn') }}</button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    {{-- Diplomacy Actions (Founder / Manage Alliance permission only) --}}
    @if ($canManage && $other_alliances->isNotEmpty())
        <div class="ia-admin-grid" style="margin:0 0 12px;">
            <div class="ia-admin-card">
                <h3>{{ __('t_ingame.diplomacy.propose_pact_title') }}</h3>
                <div style="display:flex;flex-direction:column;gap:8px;font-size:12px;">
                    <select id="iaDipPactTarget">
                        @foreach ($other_alliances as $other)
                            <option value="{{ $other->id }}">[{{ $other->alliance_tag }}] {{ $other->alliance_name }}</option>
                        @endforeach
                    </select>
                    <select id="iaDipPactType">
                        <option value="allied">{{ __('t_ingame.diplomacy.type_allied') }}</option>
                        <option value="nap">{{ __('t_ingame.diplomacy.type_nap') }}</option>
                    </select>
                    <input type="text" id="iaDipPactNote" class="textInput" maxlength="250" placeholder="{{ __('t_ingame.diplomacy.note_placeholder') }}">
                    <button type="button" id="iaDipProposeBtn" class="btn_blue">{{ __('t_ingame.diplomacy.send_proposal_btn') }}</button>
                </div>
            </div>

            <div class="ia-admin-card" style="border-top-color:#e0603f;">
                <h3>{{ __('t_ingame.diplomacy.declare_war_title') }}</h3>
                <div style="display:flex;flex-direction:column;gap:8px;font-size:12px;">
                    <select id="iaDipWarTarget">
                        @foreach ($other_alliances as $other)
                            <option value="{{ $other->id }}">[{{ $other->alliance_tag }}] {{ $other->alliance_name }}</option>
                        @endforeach
                    </select>
                    <input type="text" id="iaDipWarReason" class="textInput" maxlength="250" placeholder="{{ __('t_ingame.diplomacy.war_reason_placeholder') }}">
                    <button type="button" id="iaDipWarBtn" class="btn_blue">{{ __('t_ingame.diplomacy.declare_war_btn') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Past Wars History --}}
    @if ($past_wars->isNotEmpty())
        <div class="ia-admin-card">
            <h3>{{ __('t_ingame.diplomacy.past_wars') }}</h3>
            <table class="members bborder" style="width:100%;font-size:11px;">
                <thead>
                    <tr>
                        <th>{{ __('t_ingame.diplomacy.col_conflict') }}</th>
                        <th style="text-align:right;">{{ __('t_ingame.diplomacy.col_score') }}</th>
                        <th>{{ __('t_ingame.diplomacy.col_outcome') }}</th>
                        <th>{{ __('t_ingame.diplomacy.col_ended') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($past_wars as $war)
                        <tr>
                            <td>[{{ $war->attackerAlliance->alliance_tag }}] vs [{{ $war->defenderAlliance->alliance_tag }}]</td>
                            <td style="text-align:right;">{{ number_format($war->attacker_destruction) }} - {{ number_format($war->defender_destruction) }}</td>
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
        </div>
    @endif
</div>

<script type="text/javascript">
    (function () {
        var csrf = $('meta[name="csrf-token"]').attr('content');
        function postDip(url, data) {
            data._token = csrf;
            $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: data,
                success: function (res) {
                    fadeBox(res.message || 'Done', res.status !== 'success');
                    if (res.status === 'success') {
                        $('#tab-ally a.diplomacy').trigger('click');
                    }
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Action failed';
                    fadeBox(msg, true);
                }
            });
        }

        $('#iaDipProposeBtn').on('click', function () {
            postDip(@json(route('alliance.diplomacy.propose')), {
                target_alliance_id: $('#iaDipPactTarget').val(),
                type: $('#iaDipPactType').val(),
                note: $('#iaDipPactNote').val()
            });
        });

        $('#iaDipWarBtn').on('click', function () {
            postDip(@json(route('alliance.diplomacy.declare_war')), {
                target_alliance_id: $('#iaDipWarTarget').val(),
                reason: $('#iaDipWarReason').val()
            });
        });

        $('.js-dip-accept').on('click', function () {
            postDip(@json(route('alliance.diplomacy.accept')), { relation_id: $(this).data('relation-id') });
        });

        $('.js-dip-dissolve').on('click', function () {
            postDip(@json(route('alliance.diplomacy.dissolve')), { relation_id: $(this).data('relation-id') });
        });

        $('.js-dip-peace').on('click', function () {
            postDip(@json(route('alliance.diplomacy.peace')), { war_id: $(this).data('war-id') });
        });

        $('.js-dip-surrender').on('click', function () {
            postDip(@json(route('alliance.diplomacy.surrender')), { war_id: $(this).data('war-id') });
        });
    })();
</script>
