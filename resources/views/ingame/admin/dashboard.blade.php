@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div id="resourcesettingscomponent" class="maincontent ia-admin-dashboard">
        <div id="planet" class="shortHeader">
            <h2>{{ __('t_ingame.admin_dashboard.title') }}</h2>
        </div>

        <div id="buttonz">
            <div class="header">
                <h2>{{ __('t_ingame.admin_dashboard.title') }}</h2>
            </div>
            <div class="content">
                <div class="buddylistContent">
                    <p class="box_highlight textCenter no_buddies">{{ __('t_ingame.admin_dashboard.overview_title') }}</p>

                    <div class="ia-admin-grid">
                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.admin_dashboard.card_universe') }}</h3>
                            <dl class="ia-admin-kv">
                                <dt>{{ __('t_ingame.admin_dashboard.online_players') }}</dt>
                                <dd>{{ number_format($stats['online_players']) }} / {{ number_format($stats['human_players']) }}</dd>
                                <dt>{{ __('t_ingame.admin_dashboard.bots_count') }}</dt>
                                <dd>{{ number_format($stats['total_bots']) }} ({{ number_format($stats['pirate_bots']) }} {{ __('t_ingame.admin_dashboard.pirates_label') }})</dd>
                                <dt>{{ __('t_ingame.admin_dashboard.flying_fleets') }}</dt>
                                <dd>{{ number_format($stats['flying_fleets']) }}</dd>
                            </dl>
                        </div>

                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.admin_dashboard.card_health') }}</h3>
                            <dl class="ia-admin-kv">
                                <dt>{{ __('t_ingame.admin_dashboard.scheduler') }}</dt>
                                <dd>
                                    @if ($health['scheduler_healthy'])
                                        <span class="ia-status-pill is-ok">{{ __('t_ingame.admin_dashboard.status_healthy') }}</span>
                                        <span class="ia-admin-muted">({{ $health['scheduler_age_seconds'] }}s)</span>
                                    @elseif ($health['scheduler_heartbeat_at'] > 0)
                                        <span class="ia-status-pill is-warn">{{ __('t_ingame.admin_dashboard.status_stale') }}</span>
                                        <span class="ia-admin-muted">({{ date('Y-m-d H:i:s', $health['scheduler_heartbeat_at']) }})</span>
                                    @else
                                        <span class="ia-status-pill is-warn">{{ __('t_ingame.admin_dashboard.status_never') }}</span>
                                    @endif
                                </dd>
                                <dt>{{ __('t_ingame.admin_dashboard.queue_backlog') }}</dt>
                                <dd>{{ number_format($health['pending_jobs']) }}</dd>
                                <dt>{{ __('t_ingame.admin_dashboard.failed_jobs') }}</dt>
                                <dd>
                                    <span class="ia-status-pill {{ $health['failed_jobs'] > 0 ? 'is-err' : 'is-ok' }}">{{ number_format($health['failed_jobs']) }}</span>
                                </dd>
                            </dl>
                        </div>

                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.admin_dashboard.card_security') }}</h3>
                            <dl class="ia-admin-kv">
                                <dt>{{ __('t_ingame.admin_dashboard.environment') }}</dt>
                                <dd>{{ $health['environment'] }}</dd>
                                <dt>{{ __('t_ingame.admin_dashboard.dev_shortcuts') }}</dt>
                                <dd>
                                    <span class="ia-status-pill {{ $health['dev_shortcuts_enabled'] ? 'is-warn' : 'is-ok' }}">
                                        {{ $health['dev_shortcuts_enabled'] ? __('t_ingame.admin_dashboard.enabled') : __('t_ingame.admin_dashboard.disabled') }}
                                    </span>
                                </dd>
                                <dt>{{ __('t_ingame.admin_dashboard.discord_webhook') }}</dt>
                                <dd>
                                    <span class="ia-status-pill {{ $health['discord_configured'] ? 'is-ok' : 'is-warn' }}">
                                        {{ $health['discord_configured'] ? __('t_ingame.admin_dashboard.configured') : __('t_ingame.admin_dashboard.not_configured') }}
                                    </span>
                                </dd>
                            </dl>
                        </div>

                        <div class="ia-admin-card">
                            <h3>{{ __('t_ingame.admin_dashboard.card_features') }}</h3>
                            <dl class="ia-admin-kv">
                                <dt>{{ __('t_ingame.admin_dashboard.bots_raids_24h') }}</dt>
                                <dd>{{ number_format($stats['raids_24h']) }} ({{ number_format($stats['raids_players_24h']) }} {{ __('t_ingame.admin_dashboard.on_players') }})</dd>
                                <dt>{{ __('t_ingame.admin_dashboard.pirate_window') }}</dt>
                                <dd>
                                    @if (!$features['pirates_enabled'])
                                        {{ __('t_ingame.admin_dashboard.disabled') }}
                                    @elseif ($features['pirate_window_open'])
                                        {{ __('t_ingame.admin_dashboard.window_open') }}
                                    @else
                                        {{ date('H:i:s', $features['next_pirate_raid_at']) }}
                                    @endif
                                </dd>
                                <dt>{{ __('t_ingame.admin_dashboard.auction_status') }}</dt>
                                <dd>
                                    @if (!$features['auction_enabled'])
                                        {{ __('t_ingame.admin_dashboard.disabled') }}
                                    @elseif ($features['active_auction'] !== null)
                                        #{{ $features['active_auction']->id }} ({{ number_format((int)$features['active_auction']->current_bid) }} DM)
                                    @else
                                        {{ __('t_ingame.admin_dashboard.auction_closed') }}
                                    @endif
                                    @if ($features['unclaimed_auctions'] > 0)
                                        <span class="ia-admin-muted">· {{ $features['unclaimed_auctions'] }} {{ __('t_ingame.admin_dashboard.unclaimed') }}</span>
                                    @endif
                                </dd>
                            </dl>
                        </div>
                    </div>

                    @if ($health['failed_jobs'] > 0)
                        <p class="box_highlight textCenter no_buddies">{{ __('t_ingame.admin_dashboard.failed_jobs_title') }}</p>
                        <div class="ia-admin-actions textCenter">
                            <form action="{{ route('admin.dashboard.retry-failed-jobs') }}" method="post" style="display:inline;">
                                {{ csrf_field() }}
                                <input type="submit" class="btn_blue" value="{{ __('t_ingame.admin_dashboard.retry_all') }}">
                            </form>
                            <form action="{{ route('admin.dashboard.flush-failed-jobs') }}" method="post" style="display:inline;">
                                {{ csrf_field() }}
                                <input type="submit" class="btn_blue" value="{{ __('t_ingame.admin_dashboard.flush_all') }}">
                            </form>
                        </div>
                        <table class="members bborder ia-admin-table" style="width:100%;">
                            <thead>
                            <tr>
                                <th>{{ __('t_ingame.admin_dashboard.col_time') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_queue') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_error') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($recent_failed_jobs as $job)
                                <tr>
                                    <td>{{ $job['failed_at'] }}</td>
                                    <td>{{ $job['queue'] }}</td>
                                    <td>{{ $job['error'] }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif

                    <p class="box_highlight textCenter no_buddies">{{ __('t_ingame.admin_dashboard.audit_title') }}</p>
                    @if ($audit_logs->isEmpty())
                        <p class="textCenter">{{ __('t_ingame.admin_dashboard.audit_none') }}</p>
                    @else
                        <table class="members bborder ia-admin-table" style="width:100%;">
                            <thead>
                            <tr>
                                <th>{{ __('t_ingame.admin_dashboard.col_time') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_admin') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_action') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_ip') }}</th>
                                <th>{{ __('t_ingame.admin_dashboard.col_details') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($audit_logs as $entry)
                                <tr>
                                    <td>{{ $entry->created_at->format('Y-m-d H:i') }}</td>
                                    <td>{{ $entry->username }}</td>
                                    <td>{{ $entry->action }}</td>
                                    <td>{{ $entry->ip ?? '-' }}</td>
                                    <td>{{ $entry->summary ?? '-' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
            <div class="footer"></div>
        </div>
    </div>

@endsection
