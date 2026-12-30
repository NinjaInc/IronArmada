@extends('outgame.layouts.main')

@section('seo_title', __('t_external.guide.seo_title'))
@section('seo_description', __('t_external.guide.seo_description'))

@section('content')
@php $g = 't_external.guide'; @endphp
<div class="ih ig">
    <section class="ih-hero ig-hero">
        <p class="ih-kicker"><a href="{{ route('home') }}">&larr; {{ __("$g.back") }}</a></p>
        <h1>{{ __("$g.title") }}</h1>
        <p class="ih-lead">{{ __("$g.intro") }}</p>
        <div class="ih-cta">
            <a class="ih-btn ih-btn-primary" href="{{ route('login') }}">{{ __("$g.play") }}</a>
        </div>
    </section>

    <nav class="ih-nav" aria-label="{{ __("$g.tabs_label") }}">
        @foreach ($sections as $key => $entries)
            <a href="#{{ $key }}">{{ __("$g.sections.$key") }}</a>
        @endforeach
        <label class="ig-search"><span class="ig-sr">{{ __("$g.search_label") }}</span><input type="search" id="ig-filter" placeholder="{{ __("$g.search") }}" autocomplete="off"/></label>
    </nav>

    @foreach ($sections as $key => $entries)
        <section class="ih-section" id="{{ $key }}" aria-labelledby="ig-{{ $key }}-h">
            <h2 id="ig-{{ $key }}-h">{{ __("$g.sections.$key") }}</h2>
            <p class="ih-intro">{{ __("$g.section_intro.$key") }}</p>
            <div class="ig-grid">
                @foreach ($entries as $e)
                    <article class="ih-card ig-card" id="{{ $e['id'] }}" data-name="{{ Str::lower($e['title']) }}">
                        <header>
                            @if ($e['image'])
                                <img src="{{ $e['image'] }}" alt="" loading="lazy" width="64" height="64"/>
                            @endif
                            <h3>{{ $e['title'] }}</h3>
                        </header>
                        <p class="ig-desc">{{ $e['description'] }}</p>
                        <dl class="ig-meta">
                            <div><dt>{{ __("$g.cost") }}</dt>
                                <dd>
                                    @foreach (['metal', 'crystal', 'deuterium'] as $res)
                                        @if ($e[$res] > 0)<span class="ig-res ig-res-{{ $res }}">{{ number_format($e[$res]) }} {{ __("$g.$res") }}</span>@endif
                                    @endforeach
                                </dd></div>
                            <div><dt>{{ __("$g.requires") }}</dt>
                                <dd>
                                    @forelse ($e['requirements'] as $req)
                                        <span class="ig-req">{{ $req['name'] }} {{ __("$g.level") }} {{ $req['level'] }}</span>
                                    @empty
                                        <span class="ig-none">{{ __("$g.no_requires") }}</span>
                                    @endforelse
                                </dd></div>
                            @if ($e['stats'])
                                <div><dt>{{ __("$g.stats") }}</dt>
                                    <dd class="ig-stats">
                                        @foreach (['attack', 'shield', 'structure', 'speed', 'capacity'] as $stat)
                                            <span><b>{{ __("$g.$stat") }}</b> {{ number_format($e['stats'][$stat]) }}</span>
                                        @endforeach
                                    </dd></div>
                            @endif
                            @if ($e['rapidfire'])
                                <div><dt>{{ __("$g.rapidfire") }}</dt>
                                    <dd>
                                        @foreach ($e['rapidfire'] as $rf)
                                            <span class="ig-req">{{ $rf['name'] }} &times;{{ $rf['amount'] }}</span>
                                        @endforeach
                                    </dd></div>
                            @endif
                        </dl>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <p class="ih-free">{{ __("$g.footer") }}</p>
    <p class="ig-empty" id="ig-empty" hidden>{{ __("$g.no_results") }}</p>
</div>
<script>
    (function () {
        var input = document.getElementById('ig-filter');
        var cards = document.querySelectorAll('.ig-card');
        var empty = document.getElementById('ig-empty');
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            var shown = 0;
            cards.forEach(function (card) {
                var match = q === '' || card.getAttribute('data-name').indexOf(q) !== -1;
                card.hidden = !match;
                if (match) { shown++; }
            });
            empty.hidden = shown !== 0;
        });
    })();
</script>
@endsection
