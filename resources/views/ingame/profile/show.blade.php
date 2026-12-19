@extends('ingame.layouts.main')

@section('content')
    <div id="profilecomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-profile-header" style="background-image:url(/img/iron-armada/banners/profile.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.profile.title') }} — {{ $profile['username'] }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ $profile['username'] }}@if ($profile['alliance']) [{{ $profile['alliance']['tag'] }}]@endif</h2>
                    </div>
                    <div class="content" style="padding:14px;">
                        @if (session('success'))
                            <div class="alert alert-success" style="margin-bottom:10px;">{{ session('success') }}</div>
                        @endif
                        @if (session('error'))
                            <div class="alert alert-danger" style="margin-bottom:10px;">{{ session('error') }}</div>
                        @endif

                        <div class="ia-admin-card" style="margin-bottom:12px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                                <div>
                                    <div style="font-size:18px;font-weight:bold;color:#f5b942;">
                                        {{ $profile['username'] }}
                                        @if ($profile['is_bot'])
                                            <span class="ia-status-pill is-warn" style="margin-left:6px;">NPC</span>
                                        @endif
                                        <span class="ia-status-pill is-ok" style="margin-left:6px;">
                                            ★ {{ $profile['achievements']['unlocked_count'] }}/{{ $profile['achievements']['total_count'] }} {{ __('t_ingame.medals.medals_short') }}
                                        </span>
                                    </div>
                                    <div style="font-size:12px;color:#9ab3c9;margin-top:4px;">
                                        {{ __('t_ingame.profile.joined') }}: <strong>{{ $profile['joined_at'] }}</strong>
                                        &middot; {{ __('t_ingame.profile.worlds') }}: <strong>{{ $profile['planets_count'] }}</strong>
                                        ({{ $profile['moons_count'] }} {{ __('t_ingame.empire.moons') }})
                                    </div>
                                    <div style="font-size:12px;color:#dbe7f3;margin-top:6px;display:flex;gap:14px;flex-wrap:wrap;align-items:center;">
                                        <span>
                                            {{ __('t_ingame.profile.character_class') }}:
                                            @if ($profile['character_class_machine'])
                                                <span class="sprite characterclass small {{ $profile['character_class_machine'] }}" style="display:inline-block;vertical-align:middle;"></span>
                                                <strong>{{ $profile['character_class_name'] }}</strong>
                                            @else
                                                <span style="color:#8fb3d1;">{{ __('t_ingame.profile.none') }}</span>
                                            @endif
                                        </span>
                                        <span>
                                            {{ __('t_ingame.profile.alliance') }}:
                                            @if ($profile['alliance'])
                                                <a class="txt_link" href="{{ route('alliance.info', ['alliance_id' => $profile['alliance']['id']]) }}" target="_blank">
                                                    [{{ $profile['alliance']['tag'] }}] {{ $profile['alliance']['name'] }}
                                                </a>
                                                @if ($profile['alliance']['class_machine'])
                                                    <span class="alliance_class small {{ $profile['alliance']['class_machine'] }}" style="margin-left:4px;">{{ $profile['alliance']['class_name'] }}</span>
                                                @endif
                                            @else
                                                <span style="color:#8fb3d1;">{{ __('t_ingame.profile.none') }}</span>
                                            @endif
                                        </span>
                                    </div>
                                </div>
                                @if ($is_own_profile)
                                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                        <a href="{{ route('empire.index') }}" class="btn_blue">{{ __('t_ingame.layout.empire') }}</a>
                                        <a href="{{ route('halloffame.index') }}" class="btn_blue">{{ __('t_ingame.layout.hall_of_fame') }}</a>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="ia-sim-cards" style="margin-bottom:12px;">
                            <div class="ia-sim-card">
                                <div class="ia-sim-card-label">{{ __('t_ingame.highscore.points') }}</div>
                                <div class="ia-sim-card-val">{{ number_format($profile['highscore']['general']) }}</div>
                                <div class="ia-sim-card-sub">{{ __('t_ingame.profile.rank') }}: {{ $profile['highscore']['general_rank'] > 0 ? '#' . number_format($profile['highscore']['general_rank']) : '—' }}</div>
                            </div>
                            <div class="ia-sim-card">
                                <div class="ia-sim-card-label">{{ __('t_ingame.highscore.economy') }}</div>
                                <div class="ia-sim-card-val">{{ number_format($profile['highscore']['economy']) }}</div>
                                <div class="ia-sim-card-sub">{{ __('t_ingame.profile.rank') }}: {{ $profile['highscore']['economy_rank'] > 0 ? '#' . number_format($profile['highscore']['economy_rank']) : '—' }}</div>
                            </div>
                            <div class="ia-sim-card">
                                <div class="ia-sim-card-label">{{ __('t_ingame.highscore.research') }}</div>
                                <div class="ia-sim-card-val">{{ number_format($profile['highscore']['research']) }}</div>
                                <div class="ia-sim-card-sub">{{ __('t_ingame.profile.rank') }}: {{ $profile['highscore']['research_rank'] > 0 ? '#' . number_format($profile['highscore']['research_rank']) : '—' }}</div>
                            </div>
                            <div class="ia-sim-card">
                                <div class="ia-sim-card-label">{{ __('t_ingame.highscore.military') }}</div>
                                <div class="ia-sim-card-val" style="color:#f5b942;">{{ number_format($profile['highscore']['military']) }}</div>
                                <div class="ia-sim-card-sub">{{ __('t_ingame.profile.rank') }}: {{ $profile['highscore']['military_rank'] > 0 ? '#' . number_format($profile['highscore']['military_rank']) : '—' }}</div>
                            </div>
                        </div>

                        <div class="ia-admin-grid" style="margin:0 0 12px;">
                            <div class="ia-admin-card">
                                <h3>{{ __('t_ingame.profile.combat_record') }}</h3>
                                <dl class="ia-admin-kv">
                                    <dt>{{ __('t_ingame.profile.battles_fought') }}</dt>
                                    <dd>{{ number_format($profile['combat']['battles_fought']) }} ({{ $profile['combat']['attacks_won'] }}W / {{ $profile['combat']['defenses_won'] }}D / {{ $profile['combat']['draws'] }}T)</dd>
                                    <dt>{{ __('t_ingame.profile.enemy_destroyed') }}</dt>
                                    <dd style="color:#f5b942;">{{ number_format($profile['combat']['enemy_destroyed']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.total_destruction') }}</dt>
                                    <dd>{{ number_format($profile['combat']['total_destruction']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.loot_plundered') }}</dt>
                                    <dd style="color:#8be38b;">{{ number_format($profile['combat']['total_loot_plundered']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.debris_created') }}</dt>
                                    <dd>{{ number_format($profile['combat']['total_debris_created']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.hof_appearances') }}</dt>
                                    <dd>{{ number_format($profile['combat']['hof_count']) }} &middot; {{ __('t_ingame.profile.moons_formed') }}: {{ number_format($profile['combat']['moons_created']) }}</dd>
                                </dl>
                            </div>
                            <div class="ia-admin-card">
                                <h3>{{ __('t_ingame.profile.career_activity') }}</h3>
                                <dl class="ia-admin-kv">
                                    <dt>{{ __('t_ingame.profile.directives_completed') }}</dt>
                                    <dd>{{ number_format($profile['activity']['directives_completed']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.auctions_won') }}</dt>
                                    <dd>{{ number_format($profile['activity']['auctions_won']) }}</dd>
                                    <dt>{{ __('t_ingame.profile.containers_opened') }}</dt>
                                    <dd>{{ number_format($profile['activity']['containers_opened']) }}</dd>
                                    <dt>{{ __('t_ingame.medals.title') }}</dt>
                                    <dd style="color:#f5b942;">{{ $profile['achievements']['unlocked_count'] }} / {{ $profile['achievements']['total_count'] }}</dd>
                                </dl>
                            </div>
                        </div>

                        <div class="ia-admin-card" style="margin-bottom:12px;">
                            <div class="ia-medal-header">
                                <h3 style="margin:0;border:0;padding:0;">
                                    {{ __('t_ingame.medals.title') }}
                                    <span class="ia-admin-muted" style="margin-left:6px;">
                                        ({{ $profile['achievements']['unlocked_count'] }} / {{ $profile['achievements']['total_count'] }})
                                    </span>
                                </h3>
                                @if ($is_own_profile && $profile['achievements']['unclaimed_count'] > 0)
                                    <form method="POST" action="{{ route('profile.medals.claim_all') }}" style="margin:0;">
                                        @csrf
                                        <button type="submit" class="btn_blue ia-medal-claim-all-btn">
                                            {{ __('t_ingame.medals.claim_all_btn', ['dm' => number_format($profile['achievements']['total_unclaimed_dm'])]) }}
                                        </button>
                                    </form>
                                @endif
                            </div>

                            <div class="ia-medal-grid">
                                @foreach ($profile['achievements']['medals'] as $medal)
                                    <div class="ia-medal-card is-tier-{{ $medal['tier'] }} {{ $medal['unlocked'] ? 'is-unlocked' : 'is-locked' }}">
                                        <div class="ia-medal-top">
                                            <span class="ia-medal-badge is-tier-{{ $medal['tier'] }}">{{ $medal['badge'] }}</span>
                                            <div class="ia-medal-info">
                                                <div class="ia-medal-name">{{ $medal['name'] }}</div>
                                                <div class="ia-medal-meta">
                                                    <span class="ia-medal-tier-label is-tier-{{ $medal['tier'] }}">{{ __('t_ingame.medals.tier_' . $medal['tier']) }}</span>
                                                    &middot; {{ __('t_ingame.medals.cat_' . $medal['category']) }}
                                                </div>
                                            </div>
                                        </div>
                                        <div class="ia-medal-desc">{{ $medal['description'] }}</div>
                                        <div class="ia-medal-progress-track">
                                            <div class="ia-medal-progress-fill is-tier-{{ $medal['tier'] }}" style="width:{{ $medal['percent'] }}%;"></div>
                                        </div>
                                        <div class="ia-medal-footer">
                                            <span class="ia-medal-progress-text">
                                                @if ($medal['unlocked'])
                                                    {{ __('t_ingame.medals.earned_on', ['date' => $medal['unlocked_at']]) }}
                                                @else
                                                    {{ number_format($medal['current']) }} / {{ number_format($medal['target']) }}
                                                @endif
                                            </span>
                                            @if ($is_own_profile && $medal['claimable'])
                                                <form method="POST" action="{{ route('profile.medals.claim') }}" style="margin:0;">
                                                    @csrf
                                                    <input type="hidden" name="achievement_key" value="{{ $medal['key'] }}">
                                                    <button type="submit" class="btn_blue ia-medal-claim-btn">
                                                        {{ __('t_ingame.medals.claim_btn', ['dm' => number_format($medal['reward_dm'])]) }}
                                                    </button>
                                                </form>
                                            @elseif ($medal['claimed'])
                                                <span class="ia-status-pill is-ok">{{ __('t_ingame.medals.claimed_badge') }}</span>
                                            @elseif ($medal['unlocked'])
                                                <span class="ia-status-pill is-warn">{{ __('t_ingame.medals.earned_badge') }}</span>
                                            @else
                                                <span class="ia-medal-reward-hint">+{{ number_format($medal['reward_dm']) }} DM</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.profile.notable_battles') }}</h3>
                            @if (empty($profile['top_battles']))
                                <p style="margin:4px 0;color:#8fb3d1;font-size:12px;">{{ __('t_ingame.profile.no_battles') }}</p>
                            @else
                                <table class="members bborder" style="width:100%;font-size:12px;">
                                    <thead>
                                        <tr>
                                            <th>{{ __('t_ingame.profile.col_role') }}</th>
                                            <th>{{ __('t_ingame.profile.col_opponent') }}</th>
                                            <th style="text-align:right;">{{ __('t_ingame.hall_of_fame.col_destruction') }}</th>
                                            <th style="text-align:right;">{{ __('t_ingame.hall_of_fame.col_loot') }}</th>
                                            <th>{{ __('t_ingame.hall_of_fame.col_date') }}</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($profile['top_battles'] as $b)
                                            <tr>
                                                <td>
                                                    @if ($b['is_hof'])<span style="color:#f5b942;" title="{{ __('t_ingame.hall_of_fame.hof_badge') }}">★</span>@endif
                                                    {{ $b['role'] === 'attacker' ? __('t_ingame.hall_of_fame.attacker') : __('t_ingame.hall_of_fame.defender') }}
                                                </td>
                                                <td>
                                                    @if ($b['opponent_id'] > 0)
                                                        <a class="txt_link" href="{{ route('profile.show', ['userId' => $b['opponent_id']]) }}">{{ $b['opponent_name'] }}</a>
                                                    @else
                                                        {{ $b['opponent_name'] }}
                                                    @endif
                                                </td>
                                                <td style="text-align:right;color:#f5b942;">{{ number_format($b['total_loss']) }}</td>
                                                <td style="text-align:right;">{{ number_format($b['loot_total']) }}</td>
                                                <td>{{ $b['date'] }}</td>
                                                <td style="text-align:right;">
                                                    <a class="btn_blue" href="{{ route('halloffame.show', ['battleReportId' => $b['id']]) }}">{{ __('t_ingame.hall_of_fame.view') }}</a>
                                                </td>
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
