@extends('outgame.layouts.main')

@section('seo_title', __('t_external.landing.seo_title'))
@section('seo_description', __('t_external.landing.seo_description'))

@section('content')
@php
    $l = 't_external.landing';
    $playUrl = route('login');
    $ships = ['light_fighter' => 'fighterLight', 'cruiser' => 'cruiser', 'battleship' => 'battleship', 'bomber' => 'bomber', 'destroyer' => 'destroyer', 'reaper' => 'reaper', 'recycler' => 'recycler', 'deathstar' => 'deathstar'];
    $features = ['alliances' => 'alliance', 'bots' => 'galaxy', 'simulator' => 'simulator', 'intel' => 'fleet', 'auction' => 'merchant', 'directives' => 'directives', 'fame' => 'hall_of_fame', 'mobile' => 'empire'];
@endphp

<div class="ih">
    <section class="ih-hero" aria-labelledby="ih-title">
        <p class="ih-kicker">{{ __("$l.hero.kicker") }}</p>
        <h1 id="ih-title">{{ __("$l.hero.title") }}</h1>
        <p class="ih-lead">{{ __("$l.hero.text") }}</p>
        <div class="ih-cta">
            <a class="ih-btn ih-btn-primary" href="{{ $playUrl }}">{{ __("$l.hero.play") }}</a>
            <a class="ih-btn" href="{{ $playUrl }}#register">{{ __("$l.hero.register") }}</a>
            <a class="ih-btn ih-btn-ghost" href="#universe">{{ __("$l.hero.learn") }}</a>
        </div>
        <p class="ih-free">{{ __("$l.hero.free") }}</p>
        @if (! empty($stats))
            <dl class="ih-stats" aria-label="{{ __("$l.stats.label") }}">
                <div><dt>{{ __("$l.stats.commanders") }}</dt><dd>{{ number_format($stats['commanders']) }}</dd></div>
                <div><dt>{{ __("$l.stats.planets") }}</dt><dd>{{ number_format($stats['planets']) }}</dd></div>
                <div><dt>{{ __("$l.stats.online") }}</dt><dd>{{ number_format($stats['active']) }}</dd></div>
            </dl>
        @endif
    </section>

    <nav class="ih-nav" aria-label="{{ __("$l.nav_label") }}">
        @foreach (['universe', 'play', 'fleet', 'features', 'help'] as $k)
            <a href="#{{ $k }}">{{ __("$l.nav.$k") }}</a>
        @endforeach
        <a href="{{ route('guide') }}">{{ __("$l.nav.guide") }}</a>
    </nav>

    <section class="ih-section" id="universe" aria-labelledby="ih-universe-h">
        <h2 id="ih-universe-h">{{ __("$l.universe.title") }}</h2>
        <p class="ih-intro">{{ __("$l.universe.intro") }}</p>
        <div class="ih-grid ih-grid-4">
            @foreach (['coords', 'planets', 'moons', 'debris'] as $k)
                <article class="ih-card">
                    <h3>{{ __("$l.universe.$k.title") }}</h3>
                    <p>{{ __("$l.universe.$k.text") }}</p>
                </article>
            @endforeach
        </div>

        <h3 class="ih-sub">{{ __("$l.universe.resources.title") }}</h3>
        <div class="ih-grid ih-grid-5">
            @foreach (['metal', 'crystal', 'deuterium', 'energy', 'dark_matter'] as $k)
                <article class="ih-card ih-res ih-res-{{ str_replace('_', '-', $k) }}">
                    <h4>{{ __("$l.universe.resources.$k.title") }}</h4>
                    <p>{{ __("$l.universe.resources.$k.text") }}</p>
                </article>
            @endforeach
        </div>

        <h3 class="ih-sub">{{ __("$l.loop_title") }}</h3>
        <div class="ih-grid ih-grid-3">
            @foreach (['mine', 'research', 'fight'] as $step)
                <article class="ih-card">
                    <h4>{{ __("t_external.home.loop.$step.title") }}</h4>
                    <p>{{ __("t_external.home.loop.$step.text") }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="ih-section" id="play" aria-labelledby="ih-play-h">
        <h2 id="ih-play-h">{{ __("$l.play.title") }}</h2>
        <p class="ih-intro">{{ __("$l.play.intro") }}</p>
        <ol class="ih-steps">
            @foreach (['1', '2', '3', '4', '5', '6'] as $n)
                <li>
                    <h3>{{ __("$l.play.steps.$n.title") }}</h3>
                    <p>{{ __("$l.play.steps.$n.text") }}</p>
                </li>
            @endforeach
        </ol>
        <p class="ih-tip">{{ __("$l.play.tip") }}</p>
    </section>

    <section class="ih-section" id="fleet" aria-labelledby="ih-fleet-h">
        <h2 id="ih-fleet-h">{{ __("$l.fleet.title") }}</h2>
        <p class="ih-intro">{{ __("$l.fleet.intro") }}</p>
        <p><a class="ih-link" href="{{ route('guide') }}#ships">{{ __("$l.nav.guide") }} &rarr;</a></p>
        <div class="ih-grid ih-grid-4">
            @foreach ($ships as $k => $img)
                <article class="ih-card ih-ship">
                    <img src="/img/iron-armada/obj/{{ $img }}.webp" alt="{{ __("$l.fleet.ships.$k.name") }}" loading="lazy" width="120" height="120"/>
                    <h3>{{ __("$l.fleet.ships.$k.name") }}</h3>
                    <p>{{ __("$l.fleet.ships.$k.text") }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="ih-section" id="features" aria-labelledby="ih-features-h">
        <h2 id="ih-features-h">{{ __("$l.features.title") }}</h2>
        <p class="ih-intro">{{ __("$l.features.intro") }}</p>
        <div class="ih-grid ih-grid-4">
            @foreach ($features as $k => $banner)
                <article class="ih-card ih-feature">
                    <img src="/img/iron-armada/banners/{{ $banner }}.jpg" alt="" loading="lazy" width="1308" height="600"/>
                    <h3>{{ __("$l.features.items.$k.title") }}</h3>
                    <p>{{ __("$l.features.items.$k.text") }}</p>
                </article>
            @endforeach
        </div>

        <h3 class="ih-sub">{{ __("$l.news.title") }}</h3>
        <ul class="ih-news">
            @foreach (['a', 'b', 'c', 'd'] as $n)
                <li><strong>{{ __("$l.news.items.$n.title") }}</strong> {{ __("$l.news.items.$n.text") }}</li>
            @endforeach
        </ul>
    </section>

    <section class="ih-section" id="help" aria-labelledby="ih-help-h">
        <h2 id="ih-help-h">{{ __("$l.help.title") }}</h2>
        <p class="ih-intro">{{ __("$l.help.intro") }}</p>
        <div class="ih-faq">
            @foreach (['cost', 'install', 'real_time', 'ogame', 'universe', 'vacation', 'password', 'bug'] as $k)
                <details>
                    <summary>{{ __("$l.help.items.$k.q") }}</summary>
                    <p>{{ __("$l.help.items.$k.a") }}</p>
                </details>
            @endforeach
        </div>
        <div class="ih-fair">
            <h3>{{ __("$l.fair.title") }}</h3>
            <p>{{ __("$l.fair.text") }} <a class="overlay" data-type="ajax" href="/ajax/main/rules">{{ __("$l.fair.rules") }}</a></p>
        </div>
    </section>

    <section class="ih-final">
        <h2>{{ __("$l.cta.title") }}</h2>
        <p>{{ __("$l.cta.text") }}</p>
        <div class="ih-cta">
            <a class="ih-btn ih-btn-primary" href="{{ $playUrl }}">{{ __("$l.hero.play") }}</a>
            <a class="ih-btn" href="{{ config('app.discord_invite') }}" target="_blank" rel="noopener">{{ __("$l.cta.discord") }}</a>
        </div>
    </section>
</div>
@endsection
