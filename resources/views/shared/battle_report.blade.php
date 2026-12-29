<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Iron Armada — {{ __('t_ingame.hall_of_fame.report_title') }} {{ $coords }}</title>
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #070b12 url('/img/iron-armada/ingame-background.jpg') center/cover fixed; color: #dbe7f3; }
        .wrap { max-width: 820px; margin: 28px auto; padding: 0 16px; }
        .card { background: rgba(11, 18, 28, 0.94); border: 1px solid rgba(143, 179, 209, 0.35); border-radius: 4px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.6); }
        .hero { height: 150px; background: linear-gradient(180deg, rgba(7,11,18,0.25), rgba(11,18,28,0.95)), url('/img/iron-armada/banners/battle.jpg') center/cover; display: flex; align-items: flex-end; justify-content: space-between; padding: 16px 20px; }
        .hero h1 { margin: 0; font-size: 20px; color: #f5b942; letter-spacing: 0.5px; }
        .hero .meta { font-size: 12px; color: #9ab3c9; }
        .body { padding: 18px 20px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 18px; }
        .stat { background: rgba(19, 30, 46, 0.85); border: 1px solid rgba(143, 179, 209, 0.22); padding: 12px; border-radius: 3px; }
        .stat .label { font-size: 11px; color: #8fb3d1; text-transform: uppercase; letter-spacing: 0.6px; }
        .stat .val { font-size: 18px; font-weight: 700; margin-top: 4px; color: #fff; }
        .stat .val.gold { color: #f5b942; }
        .stat .sub { font-size: 11px; color: #8fa6bc; margin-top: 3px; }
        .sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
        .side { background: rgba(16, 25, 39, 0.8); border: 1px solid rgba(143, 179, 209, 0.2); padding: 12px; border-radius: 3px; }
        .side h2 { margin: 0 0 6px; font-size: 15px; }
        .side.atk h2 { color: #f5b942; }
        .side.def h2 { color: #7cc4ff; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 8px; }
        th, td { padding: 5px 6px; border-bottom: 1px solid rgba(143, 179, 209, 0.14); text-align: left; }
        td:last-child, th:last-child { text-align: right; }
        .moon { background: rgba(74, 158, 255, 0.14); border: 1px solid rgba(124, 196, 255, 0.4); color: #bfe0ff; padding: 10px 12px; margin-bottom: 14px; border-radius: 3px; font-size: 13px; }
        .foot { padding: 12px 20px; border-top: 1px solid rgba(143, 179, 209, 0.18); font-size: 12px; color: #7e97ae; display: flex; justify-content: space-between; align-items: center; }
        .foot a { color: #f5b942; text-decoration: none; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="hero">
                <div>
                    <h1>{{ $attacker_name }} vs {{ $defender_name }}</h1>
                    <div class="meta">{{ __('t_ingame.hall_of_fame.report_title') }} {{ $coords }} &middot; {{ $created_at }} &middot; {{ $round_count }} {{ __('t_ingame.hall_of_fame.rounds') }}</div>
                </div>
            </div>
            <div class="body">
                @if ($moon_created)
                    <div class="moon">{{ __('t_ingame.hall_of_fame.moon_formed_banner', ['chance' => $moon_chance]) }}</div>
                @endif

                <div class="stats">
                    <div class="stat">
                        <div class="label">{{ __('t_ingame.hall_of_fame.col_destruction') }}</div>
                        <div class="val gold">{{ number_format($total_loss) }}</div>
                        <div class="sub">{{ __('t_ingame.hall_of_fame.attacker') }}: {{ number_format($attacker_loss) }} | {{ __('t_ingame.hall_of_fame.defender') }}: {{ number_format($defender_loss) }}</div>
                    </div>
                    <div class="stat">
                        <div class="label">{{ __('t_ingame.hall_of_fame.col_loot') }}</div>
                        <div class="val">{{ number_format($loot_total) }}</div>
                        <div class="sub">M: {{ number_format($loot_metal) }} / C: {{ number_format($loot_crystal) }} / D: {{ number_format($loot_deuterium) }}</div>
                    </div>
                    <div class="stat">
                        <div class="label">{{ __('t_ingame.hall_of_fame.col_debris') }}</div>
                        <div class="val">{{ number_format($debris_total) }}</div>
                        <div class="sub">M: {{ number_format($debris_metal) }} / C: {{ number_format($debris_crystal) }}@if($debris_deuterium > 0) / D: {{ number_format($debris_deuterium) }}@endif</div>
                    </div>
                </div>

                <div class="sides">
                    <div class="side atk">
                        <h2>{{ __('t_ingame.hall_of_fame.attacker') }}: {{ $attacker_name }}</h2>
                        @if (empty($attacker_units_start))
                            <p style="font-size:12px;color:#8fa6bc;">—</p>
                        @else
                            <table>
                                <thead><tr><th>{{ __('t_ingame.hall_of_fame.unit') }}</th><th>{{ __('t_ingame.hall_of_fame.deployed') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($attacker_units_start as $unit)
                                        <tr><td>{{ $unit['name'] }}</td><td>{{ number_format($unit['amount']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                    <div class="side def">
                        <h2>{{ __('t_ingame.hall_of_fame.defender') }}: {{ $defender_name }}</h2>
                        @if (empty($defender_units_start))
                            <p style="font-size:12px;color:#8fa6bc;">—</p>
                        @else
                            <table>
                                <thead><tr><th>{{ __('t_ingame.hall_of_fame.unit') }}</th><th>{{ __('t_ingame.hall_of_fame.deployed') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($defender_units_start as $unit)
                                        <tr><td>{{ $unit['name'] }}</td><td>{{ number_format($unit['amount']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
            <div class="foot">
                <span>Iron Armada &middot; {{ __('t_ingame.hall_of_fame.shared_report_notice') }}</span>
                <a href="{{ url('/') }}">Iron Armada &rarr;</a>
            </div>
        </div>
    </div>
</body>
</html>
