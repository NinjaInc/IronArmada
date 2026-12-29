<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Iron Armada — {{ __('t_ingame.messages.espionage_report') }} {{ $coords }}</title>
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #070b12 url('/img/iron-armada/ingame-background.jpg') center/cover fixed; color: #dbe7f3; }
        .wrap { max-width: 820px; margin: 28px auto; padding: 0 16px; }
        .card { background: rgba(11, 18, 28, 0.94); border: 1px solid rgba(143, 179, 209, 0.35); border-radius: 4px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.6); }
        .hero { height: 140px; background: linear-gradient(180deg, rgba(7,11,18,0.25), rgba(11,18,28,0.95)), url('/img/iron-armada/banners/galaxy.jpg') center/cover; display: flex; align-items: flex-end; padding: 16px 20px; }
        .hero h1 { margin: 0; font-size: 20px; color: #7cc4ff; }
        .hero .meta { font-size: 12px; color: #9ab3c9; margin-top: 4px; }
        .body { padding: 18px 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-top: 14px; }
        .box { background: rgba(16, 25, 39, 0.85); border: 1px solid rgba(143, 179, 209, 0.22); padding: 12px; border-radius: 3px; }
        .box h2 { margin: 0 0 8px; font-size: 14px; color: #f5b942; text-transform: uppercase; letter-spacing: 0.5px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 4px 6px; border-bottom: 1px solid rgba(143, 179, 209, 0.14); text-align: left; }
        td:last-child { text-align: right; }
        .muted { color: #8fa6bc; font-size: 12px; }
        .foot { padding: 12px 20px; border-top: 1px solid rgba(143, 179, 209, 0.18); font-size: 12px; color: #7e97ae; display: flex; justify-content: space-between; }
        .foot a { color: #f5b942; text-decoration: none; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="hero">
                <div>
                    <h1>{{ __('t_ingame.messages.espionage_report') }} — {{ $target_name }} {{ $coords }}</h1>
                    <div class="meta">{{ $created_at }} &middot; {{ __('t_ingame.messages.spy_counter_esp') }}: {{ $counter_espionage_chance }}%</div>
                </div>
            </div>
            <div class="body">
                <div class="box">
                    <h2>{{ __('t_ingame.messages.spy_resources') }} ({{ number_format($resources_total) }})</h2>
                    <table>
                        <tbody>
                            <tr><td>{{ __('t_ingame.fleet.metal') }}</td><td>{{ number_format($metal) }}</td></tr>
                            <tr><td>{{ __('t_ingame.fleet.crystal') }}</td><td>{{ number_format($crystal) }}</td></tr>
                            <tr><td>{{ __('t_ingame.fleet.deuterium') }}</td><td>{{ number_format($deuterium) }}</td></tr>
                            <tr><td>{{ __('t_ingame.overview.energy') }}</td><td>{{ number_format($energy) }}</td></tr>
                        </tbody>
                    </table>
                </div>

                @if (($debris_metal + $debris_crystal + $debris_deuterium) > 0)
                    <div class="box" style="margin-top:12px;">
                        <h2>{{ __('t_ingame.messages.spy_debris_field') }}</h2>
                        <table>
                            <tbody>
                                <tr><td>{{ __('t_ingame.fleet.metal') }}</td><td>{{ number_format($debris_metal) }}</td></tr>
                                <tr><td>{{ __('t_ingame.fleet.crystal') }}</td><td>{{ number_format($debris_crystal) }}</td></tr>
                                @if ($debris_deuterium > 0)
                                    <tr><td>{{ __('t_ingame.fleet.deuterium') }}</td><td>{{ number_format($debris_deuterium) }}</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="grid">
                    @foreach ([
                        ['title' => __('t_ingame.messages.spy_fleets'), 'items' => $ships],
                        ['title' => __('t_ingame.messages.spy_defense'), 'items' => $defense],
                        ['title' => __('t_ingame.messages.spy_building'), 'items' => $buildings],
                        ['title' => __('t_ingame.messages.spy_research'), 'items' => $research],
                    ] as $section)
                        <div class="box">
                            <h2>{{ $section['title'] }}</h2>
                            @if ($section['items'] === null)
                                <p class="muted">{{ __('t_ingame.messages.spy_no_info') }}</p>
                            @elseif (empty($section['items']))
                                <p class="muted">—</p>
                            @else
                                <table>
                                    <tbody>
                                        @foreach ($section['items'] as $item)
                                            <tr><td>{{ $item['name'] }}</td><td>{{ number_format($item['amount']) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                    @endforeach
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
