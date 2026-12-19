@extends('ingame.layouts.main')

@section('content')
    <div id="halloffamecomponent" class="maincontent">
        <div id="content">
            <div id="inhalt">
                <div id="planet" class="ia-banner-hof-header" style="background-image:url(/img/iron-armada/banners/hall_of_fame.jpg);height:190px;">
                    <div id="header_text">
                        <h2>{{ __('t_ingame.hall_of_fame.title') }}</h2>
                    </div>
                </div>

                <div id="buttonz">
                    <div class="header">
                        <h2>{{ __('t_ingame.hall_of_fame.title') }}</h2>
                    </div>
                    <div class="content">
                        <div class="ia-hof-toolbar" style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 14px;flex-wrap:wrap;">
                            <div style="display:flex;gap:8px;">
                                <a href="{{ route('halloffame.index', ['scope' => 'all']) }}"
                                   class="btn_blue" style="{{ $scope === 'all' ? 'opacity:1;font-weight:bold;' : 'opacity:0.7;' }}">
                                    {{ __('t_ingame.hall_of_fame.tab_all_time') }}
                                </a>
                                <a href="{{ route('halloffame.index', ['scope' => 'week']) }}"
                                   class="btn_blue" style="{{ $scope === 'week' ? 'opacity:1;font-weight:bold;' : 'opacity:0.7;' }}">
                                    {{ __('t_ingame.hall_of_fame.tab_weekly') }}
                                </a>
                                <a href="{{ route('wars.index') }}" class="btn_blue">
                                    {{ __('t_ingame.diplomacy.universe_wars_btn') }}
                                </a>
                            </div>
                            <span style="color:#8fb3d1;font-size:11px;">
                                {{ __('t_ingame.hall_of_fame.threshold_hint', ['amount' => number_format($hof_threshold)]) }}
                            </span>
                        </div>

                        @if (empty($battles))
                            <p class="textCenter" style="padding:20px;color:#8fb3d1;">
                                {{ __('t_ingame.hall_of_fame.empty') }}
                            </p>
                        @else
                            <table class="members bborder" style="width:100%;">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_battle') }}</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_coords') }}</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_destruction') }}</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_loot') }}</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_debris') }}</th>
                                        <th>{{ __('t_ingame.hall_of_fame.col_date') }}</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($battles as $idx => $battle)
                                        <tr>
                                            <td>
                                                <strong>#{{ $idx + 1 }}</strong>
                                                @if ($battle['is_hof'])
                                                    <span title="{{ __('t_ingame.hall_of_fame.hof_badge') }}" style="color:#f5b942;">★</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if (!empty($battle['attacker_id']))
                                                    <a class="txt_link" href="{{ route('profile.show', ['userId' => $battle['attacker_id']]) }}"><strong>{{ $battle['attacker_name'] }}</strong></a>
                                                @else
                                                    <strong>{{ $battle['attacker_name'] }}</strong>
                                                @endif
                                                <span style="color:#8fb3d1;">vs</span>
                                                @if (!empty($battle['defender_id']))
                                                    <a class="txt_link" href="{{ route('profile.show', ['userId' => $battle['defender_id']]) }}"><strong>{{ $battle['defender_name'] }}</strong></a>
                                                @else
                                                    <strong>{{ $battle['defender_name'] }}</strong>
                                                @endif
                                                @if ($battle['moon_created'])
                                                    <span style="color:#9ad1ff;font-size:10px;">({{ __('t_ingame.hall_of_fame.moon_created') }})</span>
                                                @endif
                                            </td>
                                            <td>
                                                <a class="txt_link" href="{{ route('galaxy.index', ['galaxy' => $battle['galaxy'], 'system' => $battle['system']]) }}">
                                                    {{ $battle['coords'] }}
                                                </a>
                                            </td>
                                            <td style="color:#f5b942;"><strong>{{ number_format($battle['total_loss']) }}</strong></td>
                                            <td>{{ number_format($battle['loot']) }}</td>
                                            <td>{{ number_format($battle['debris']) }}</td>
                                            <td style="white-space:nowrap;">{{ $battle['created_at'] }}</td>
                                            <td>
                                                <a class="btn_blue" href="{{ route('halloffame.show', ['battleReportId' => $battle['id']]) }}" style="padding:2px 8px;font-size:11px;">
                                                    {{ __('t_ingame.hall_of_fame.view') }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
