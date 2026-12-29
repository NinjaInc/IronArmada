@extends('ingame.layouts.main')

@section('content')

    @if (session('status'))
        <div class="alert alert-success">
            {{ session('status') }}
        </div>
    @endif

    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    <div id="movementcomponent" class="maincontent">
        <div id="movement">
            <div id="inhalt">
                <header id="planet" class="planet-header">
                    <h2>{{ __('t_ingame.fleet.movement_title') }} - {{ $planet->getPlanetName() }}</h2>
                    <a class="toggleHeader" data-name="movement">
                        <img alt="" src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif" height="22" width="22">
                    </a>
                </header>
                <div class="c-left"></div>
                <div class="c-right"></div>
                <div class="fleetStatus">
                    <span class="reload">
                        <a class="dark_highlight_tablet" href="javascript:void(0);" onclick="reloadPage();">
                            <span class="icon icon_reload"></span>
                            <span>{{ __('t_ingame.fleet.reload') }}</span>
                        </a>
                    </span>
                    <span class="fleetSlots">
                        {{ __('t_ingame.fleet.fleets') }}: <span class="current">{{ $fleetSlotsInUse }}</span> / <span class="all">{{ $fleetSlotsMax }}</span>
                    </span>
                    <span class="expSlots">
                        {{ __('t_ingame.fleet.expeditions') }}: <span class="current">{{ $expeditionSlotsInUse }}</span> / <span class="all">{{ $expeditionSlotsMax }}</span>
                    </span>
                    <span class="closeAll">
                        <a href="javascript:void(0);" class="all_open">
                            <img src="/img/icons/3e567d6f16d040326c7a0ea29a4f41.gif">
                        </a>
                    </span>
                </div>

                @php
                    $tl = $movement_timeline ?? [
                        'total' => 0,
                        'outbound_count' => 0,
                        'returning_count' => 0,
                        'recallable_count' => 0,
                        'tight_gap_count' => 0,
                        'entries' => [],
                    ];
                @endphp

                @if ($tl['total'] > 0)
                    <div id="iaMvTimelinePanel" class="ia-mv-timeline-panel" role="region" aria-label="{{ __('t_ingame.fleet.timeline_title') }}">
                        <div class="ia-mv-tl-header">
                            <div class="ia-mv-tl-title-group">
                                <span class="ia-mv-tl-badge">{{ __('t_ingame.fleet.timeline_title') }}</span>
                                <div class="ia-mv-tl-filters" role="group" aria-label="{{ __('t_ingame.fleet.timeline_title') }}">
                                    <button type="button" class="ia-mv-tl-filter js-mv-tl-filter is-active" data-tl-filter="all" aria-pressed="true">
                                        {{ __('t_ingame.fleet.timeline_filter_all', ['count' => $tl['total']]) }}
                                    </button>
                                    <button type="button" class="ia-mv-tl-filter js-mv-tl-filter" data-tl-filter="outbound" aria-pressed="false">
                                        {{ __('t_ingame.fleet.timeline_filter_outbound', ['count' => $tl['outbound_count']]) }}
                                    </button>
                                    <button type="button" class="ia-mv-tl-filter js-mv-tl-filter" data-tl-filter="returning" aria-pressed="false">
                                        {{ __('t_ingame.fleet.timeline_filter_returning', ['count' => $tl['returning_count']]) }}
                                    </button>
                                </div>
                            </div>
                            <span id="iaMvTightGapBadge"
                                  class="ia-mv-tl-tight-badge"
                                  data-tight-count="{{ $tl['tight_gap_count'] }}"
                                  @if ($tl['tight_gap_count'] === 0) hidden @endif>
                                {{ __('t_ingame.fleet.timeline_tight_gaps', ['count' => $tl['tight_gap_count']]) }}
                            </span>
                        </div>

                        <div id="iaMvTimelineTrack" class="ia-mv-tl-track">
                            @foreach ($tl['entries'] as $idx => $entry)
                                @if ($idx > 0 && $entry['gap_formatted'] !== null)
                                    @php
                                        $gapClass = 'is-' . ($entry['gap_severity'] ?? 'normal');
                                        if (!empty($entry['same_dest_as_prev'])) {
                                            $gapClass .= ' is-same-dest';
                                        }
                                        $gapTitle = !empty($entry['same_dest_as_prev'])
                                            ? __('t_ingame.fleet.timeline_gap_same_dest_title', ['coords' => $entry['destination_coords'], 'gap' => $entry['gap_formatted']])
                                            : __('t_ingame.fleet.timeline_gap_title', ['gap' => $entry['gap_formatted']]);
                                    @endphp
                                    <span class="ia-mv-tl-gap {{ $gapClass }}"
                                          data-gap-seconds="{{ $entry['gap_seconds'] }}"
                                          data-for-fleet="{{ $entry['id'] }}"
                                          title="{{ $gapTitle }}">
                                        {{ $entry['gap_formatted'] }}
                                    </span>
                                @endif
                                <button type="button"
                                        class="ia-mv-tl-node is-{{ $entry['direction'] }} is-status-{{ $entry['friendly_status'] }} js-mv-tl-node"
                                        data-fleet-id="{{ $entry['id'] }}"
                                        data-direction="{{ $entry['direction'] }}"
                                        data-arrival-ts="{{ $entry['arrival_ts'] }}"
                                        data-dest-coords="{{ $entry['destination_coords'] }}"
                                        data-recallable="{{ $entry['is_recallable'] ? '1' : '0' }}"
                                        title="{{ __('t_ingame.fleet.timeline_node_title', ['mission' => $entry['mission_label'], 'coords' => $entry['destination_coords'], 'utc' => $entry['arrival_utc']]) }}">
                                    <span class="ia-mv-tl-node-top">
                                        <span class="ia-mv-tl-wave">#{{ $idx + 1 }}</span>
                                        <span class="ia-mv-tl-dir" aria-label="{{ $entry['direction'] === 'returning' ? __('t_ingame.fleet.timeline_dir_returning') : __('t_ingame.fleet.timeline_dir_outbound') }}">
                                            {{ $entry['direction'] === 'returning' ? '↩' : '→' }}
                                        </span>
                                        <span class="ia-mv-tl-mission">{{ $entry['mission_label'] }}</span>
                                    </span>
                                    <span class="ia-mv-tl-node-mid">
                                        <span class="ia-mv-tl-coords">[{{ $entry['destination_coords'] }}]</span>
                                        <span class="ia-mv-tl-units">{{ number_format($entry['unit_count']) }}</span>
                                    </span>
                                    <span class="ia-mv-tl-node-time">
                                        <span class="ia-mv-tl-utc">{{ $entry['arrival_utc'] }}</span>
                                        <span class="ia-mv-tl-cd js-mv-tl-countdown" data-arrival-ts="{{ $entry['arrival_ts'] }}">--</span>
                                    </span>
                                </button>
                            @endforeach
                            <span id="iaMvTimelineEmpty" class="ia-mv-tl-empty" hidden>{{ __('t_ingame.fleet.timeline_empty_filter') }}</span>
                        </div>

                        @if ($tl['recallable_count'] > 0)
                            <div id="iaMvBulkRecallBar" class="ia-mv-bulk-bar" data-recallable-total="{{ $tl['recallable_count'] }}">
                                <div class="ia-mv-bulk-left">
                                    <button type="button" id="iaMvSelectAllBtn" class="ia-mv-bulk-link">
                                        {{ __('t_ingame.fleet.bulk_recall_select_all') }}
                                    </button>
                                    <button type="button" id="iaMvClearSelectionBtn" class="ia-mv-bulk-link" disabled>
                                        {{ __('t_ingame.fleet.bulk_recall_clear') }}
                                    </button>
                                    <span id="iaMvSelectedMeta" class="ia-mv-bulk-meta">
                                        {{ __('t_ingame.fleet.bulk_recall_selected_meta', ['selected' => 0, 'total' => $tl['recallable_count']]) }}
                                    </span>
                                </div>
                                <div class="ia-mv-bulk-actions">
                                    <button type="button" id="iaMvRecallCancelBtn" class="ia-mv-bulk-cancel" hidden>
                                        {{ __('t_ingame.fleet.bulk_recall_cancel') }}
                                    </button>
                                    <button type="button" id="iaMvRecallSelectedBtn" class="ia-mv-bulk-btn is-selected" disabled>
                                        {{ __('t_ingame.fleet.bulk_recall_selected_btn', ['count' => 0]) }}
                                    </button>
                                    <button type="button" id="iaMvRecallAllBtn" class="ia-mv-bulk-btn is-danger">
                                        {{ __('t_ingame.fleet.bulk_recall_all_btn', ['count' => $tl['recallable_count']]) }}
                                    </button>
                                </div>
                                <div id="iaMvBulkRecallStatus" class="ia-mv-bulk-status" role="status" aria-live="polite" hidden></div>
                            </div>
                        @endif
                    </div>
                @endif

                @foreach ($fleet_events as $fleet_event)
                    @include('ingame.fleet.partials.movement-row', ['fleet_event' => $fleet_event])
                @endforeach

                <div class="placeholder"></div>
            </div>
        </div>
        <script type="text/javascript">
            function unionEdit(response)
            {
                var data = $.parseJSON(response);
                errorBoxAsArray(data["errorbox"]);
                token = data.token;
                $("#federation_" + data["fleetID"]).children().attr("href", "{{ route('fleet.federation.overlay') }}?fleet=" + data["fleetID"] + "&union=" + data["unionID"]);
                $("#FederationLayer").parent('.overlayDiv').dialog('close');
                $("#FederationLayer").remove();
            }

            function reloadPage()
            {
                openParentLocation("{{ route('fleet.movement') }}");
            }

            var currentMovementTabExtensionStates = {!! json_encode(collect($fleet_events)->mapWithKeys(fn($e) => [$e->id => [1, $e->mission_time_arrival]])) !!};
            var showInfos = 1;

            $(document).ready(function() {
                var movementLoca = "{\"callBack\":\"Recall\"}";

                if (showInfos == 0) {
                    showInfos = 1;
                    $(".closeAll").children().removeClass('all_open').addClass('all_closed');
                } else {
                    showInfos = 0;
                    $(".closeAll").children().removeClass('all_closed').addClass('all_open');
                }

                @foreach ($fleet_events as $fleet_event)
                    @if ($fleet_event->remaining_time > 0)
                        new simpleCountdown(
                            getElementByIdWithCache("timer_{{ $fleet_event->id }}"),
                            {{ $fleet_event->remaining_time }},
                            function() { reloadPage(); }
                        );

                        @if (!$fleet_event->is_at_destination)
                        new movementImageCountdown(
                            getElementByIdWithCache("route_{{ $fleet_event->id }}"),
                            {{ $fleet_event->remaining_time }},
                            {{ $fleet_event->duration }},
                            {{ $fleet_event->is_return_trip ? 1 : 0 }},
                            0,
                            274
                        );
                        @endif
                    @endif

                    @if ($fleet_event->is_recallable && !$fleet_event->is_return_trip && !$fleet_event->is_at_destination)
                        new recallShipCountdown(
                            {{ $fleet_event->id }},
                            {{ $fleet_event->active_recall_time }}
                        );
                    @endif

                    @if ($fleet_event->return_remaining_time > 0)
                        new simpleCountdown(
                            getElementByIdWithCache("timerNext_{{ $fleet_event->id }}"),
                            {{ $fleet_event->return_remaining_time }}
                        );
                    @endif

                @endforeach

                initMovement();

                // Recall fleet handler - no confirmation, direct recall
                // Unbind any existing click handlers first, then bind our own
                $("#movement a.recallFleet").off('click').on('click', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    var fleetId = $(this).attr("data-fleet-id");
                    $.post(ajaxRecallFleetURI, {fleet_mission_id: fleetId, _token: '{{ csrf_token() }}'}, function(data) {
                        if (data.success) {
                            reloadPage();
                        }
                    });
                    return false;
                });

                // Federation (fleet union) overlay handler
                $("#movement a.openOverlay[data-overlay-class='federation-layer']").off('click').on('click', function (e) {
                    e.preventDefault();
                    var overlayUrl = $(this).attr("href");
                    openOverlay(overlayUrl, {
                        'class': 'federation-layer',
                        title: '{{ __('t_ingame.fleet.fleet_union') }}'
                    });
                    return false;
                });

                // Live UTC Recall Return Clock ticker (exact outbound elapsed mirror)
                window.__iaServerOffsetSec = {{ (int)($server_now ?? time()) }} - Math.floor(Date.now() / 1000);
                function iaPad2(n) { return n < 10 ? '0' + n : String(n); }
                function iaFormatUtcTime(tsSec) {
                    var d = new Date(tsSec * 1000);
                    return iaPad2(d.getUTCHours()) + ':' + iaPad2(d.getUTCMinutes()) + ':' + iaPad2(d.getUTCSeconds()) + ' UTC';
                }
                function iaFormatUtcFull(tsSec) {
                    var d = new Date(tsSec * 1000);
                    return d.getUTCFullYear() + '-' + iaPad2(d.getUTCMonth() + 1) + '-' + iaPad2(d.getUTCDate()) + ' ' + iaFormatUtcTime(tsSec);
                }
                function iaTickRecallClocks() {
                    var nowSec = Math.floor(Date.now() / 1000) + (window.__iaServerOffsetSec || 0);
                    document.querySelectorAll('.js-recall-return-clock').forEach(function (el) {
                        var dep = parseInt(el.getAttribute('data-departure') || '0', 10);
                        var arr = parseInt(el.getAttribute('data-physical-arrival') || '0', 10);
                        if (!dep) return;
                        var elapsed = Math.max(0, nowSec - dep);
                        if (arr > dep) {
                            elapsed = Math.min(elapsed, arr - dep);
                        }
                        var retTs = nowSec + elapsed;
                        var timeStr = iaFormatUtcTime(retTs);
                        if (el.textContent !== timeStr) {
                            el.textContent = timeStr;
                            el.setAttribute('datetime', new Date(retTs * 1000).toISOString());
                            var wrap = el.closest('[data-recall-title-tpl]');
                            if (wrap) {
                                wrap.setAttribute('title', wrap.getAttribute('data-recall-title-tpl').replace(':time', iaFormatUtcFull(retTs)));
                            }
                        }
                    });
                }
                iaTickRecallClocks();
                if (window.__iaRecallClockTimer) {
                    clearInterval(window.__iaRecallClockTimer);
                }
                window.__iaRecallClockTimer = setInterval(iaTickRecallClocks, 1000);

                // Inline 1-click AJAX Re-spy Target handler
                var iaFleetSpyUrl = @json(route('fleet.dispatch.sendminifleet'));
                var iaFleetSpyCsrf = @json(csrf_token());
                var iaSpySending = @json(__('t_ingame.intel.respy_sending'));
                var iaSpySent = @json(__('t_ingame.intel.respy_sent'));
                var iaSpySentPrefix = @json(__('t_ingame.intel.respy_toast_sent'));
                var iaSpyRetry = @json(__('t_ingame.fleet.quick_respy'));
                var iaSpyError = @json(__('t_ingame.intel.respy_error'));

                $(document).off('click.iaFleetRespy', '.js-fleet-quick-respy').on('click.iaFleetRespy', '.js-fleet-quick-respy', function (e) {
                    e.preventDefault();
                    var $btn = $(this);
                    if ($btn.prop('disabled') || $btn.data('busy')) {
                        return;
                    }
                    var coords = $btn.data('coords') || '';
                    var $status = $btn.closest('.ia-mv-quickbar').find('.js-fleet-respy-status');
                    if (!$status.length) {
                        $status = $('#iaEventListSpyStatus');
                    }
                    $btn.data('busy', true).prop('disabled', true).text(iaSpySending);

                    $.ajax({
                        url: iaFleetSpyUrl,
                        method: 'POST',
                        dataType: 'json',
                        data: {
                            _token: iaFleetSpyCsrf,
                            mission: 6,
                            galaxy: $btn.data('galaxy') || 1,
                            system: $btn.data('system') || 1,
                            position: $btn.data('position') || 1,
                            type: $btn.data('type') || 1,
                            shipCount: 1,
                            speed: 10
                        }
                    }).done(function (data) {
                        if (data && data.newAjaxToken) {
                            iaFleetSpyCsrf = data.newAjaxToken;
                        }
                        var resp = data && data.response ? data.response : null;
                        if (resp && resp.success) {
                            $btn.addClass('is-done').text(iaSpySent);
                            if ($status.length) {
                                $status.removeClass('is-err').addClass('is-ok')
                                    .text(iaSpySentPrefix + ' [' + coords + ']: ' + (resp.message || iaSpySent))
                                    .prop('hidden', false);
                            }
                            if (typeof getAjaxEventbox === 'function') {
                                getAjaxEventbox();
                            }
                        } else {
                            $btn.prop('disabled', false).text(iaSpyRetry);
                            if ($status.length) {
                                $status.removeClass('is-ok').addClass('is-err')
                                    .text('[' + coords + '] ' + (resp && resp.message ? resp.message : iaSpyError))
                                    .prop('hidden', false);
                            }
                        }
                    }).fail(function () {
                        $btn.prop('disabled', false).text(iaSpyRetry);
                        if ($status.length) {
                            $status.removeClass('is-ok').addClass('is-err')
                                .text('[' + coords + '] ' + iaSpyError)
                                .prop('hidden', false);
                        }
                    }).always(function () {
                        $btn.data('busy', false);
                    });
                });

                // Multi-Fleet Arrival Timeline & Bulk Recall Safeguard
                (function () {
                    var panelEl = document.getElementById('iaMvTimelinePanel');
                    if (!panelEl) {
                        return;
                    }

                    var bulkRecallUrl = @json(route('fleet.dispatch.recallbulk'));
                    var bulkLabels = {
                        tightGaps: @json(__('t_ingame.fleet.timeline_tight_gaps')),
                        gapTitle: @json(__('t_ingame.fleet.timeline_gap_title')),
                        gapSameDestTitle: @json(__('t_ingame.fleet.timeline_gap_same_dest_title')),
                        selectedMeta: @json(__('t_ingame.fleet.bulk_recall_selected_meta')),
                        selectedBtn: @json(__('t_ingame.fleet.bulk_recall_selected_btn')),
                        selectedConfirm: @json(__('t_ingame.fleet.bulk_recall_selected_confirm')),
                        allBtn: @json(__('t_ingame.fleet.bulk_recall_all_btn')),
                        allConfirm: @json(__('t_ingame.fleet.bulk_recall_all_confirm')),
                        running: @json(__('t_ingame.fleet.bulk_recall_running')),
                        armHint: @json(__('t_ingame.fleet.bulk_recall_arm_hint')),
                        noneSelected: @json(__('t_ingame.fleet.bulk_recall_none_selected')),
                        error: @json(__('t_ingame.fleet.bulk_recall_error'))
                    };

                    function iaInterpolate(tpl, vars) {
                        return String(tpl || '').replace(/:([a-zA-Z0-9_]+)/g, function (_, key) {
                            return Object.prototype.hasOwnProperty.call(vars, key) ? String(vars[key]) : '';
                        });
                    }

                    function iaFormatDuration(sec) {
                        sec = Math.max(0, Math.floor(sec));
                        if (sec < 60) {
                            return sec + 's';
                        }
                        if (sec < 3600) {
                            var m = Math.floor(sec / 60);
                            var s = sec % 60;
                            return s > 0 ? (m + 'm ' + s + 's') : (m + 'm');
                        }
                        var h = Math.floor(sec / 3600);
                        var remM = Math.floor((sec % 3600) / 60);
                        return remM > 0 ? (h + 'h ' + iaPad2(remM) + 'm') : (h + 'h');
                    }

                    // Live 1s timeline countdown ticker (reuses server offset)
                    function iaTickTimelineCountdowns() {
                        var nowSec = Math.floor(Date.now() / 1000) + (window.__iaServerOffsetSec || 0);
                        panelEl.querySelectorAll('.js-mv-tl-countdown').forEach(function (el) {
                            var arrTs = parseInt(el.getAttribute('data-arrival-ts') || '0', 10);
                            if (!arrTs) {
                                return;
                            }
                            var rem = Math.max(0, arrTs - nowSec);
                            var text = rem > 0 ? iaFormatDuration(rem) : '0s';
                            if (el.textContent !== text) {
                                el.textContent = text;
                            }
                        });
                    }
                    iaTickTimelineCountdowns();
                    if (window.__iaTimelineCountdownTimer) {
                        clearInterval(window.__iaTimelineCountdownTimer);
                    }
                    window.__iaTimelineCountdownTimer = setInterval(iaTickTimelineCountdowns, 1000);

                    // Wave filter pills (All / Outbound / Returning) with dynamic landing-gap recomputation
                    var tightBadgeEl = document.getElementById('iaMvTightGapBadge');
                    var emptyEl = document.getElementById('iaMvTimelineEmpty');

                    function applyTimelineFilter(filterMode) {
                        var nodes = Array.prototype.slice.call(panelEl.querySelectorAll('.js-mv-tl-node'));
                        var gaps = Array.prototype.slice.call(panelEl.querySelectorAll('.ia-mv-tl-gap'));
                        var gapByFleetId = {};
                        gaps.forEach(function (gapEl) {
                            gapEl.hidden = true;
                            gapByFleetId[gapEl.getAttribute('data-for-fleet') || ''] = gapEl;
                        });

                        var visibleNodes = [];
                        nodes.forEach(function (node) {
                            var dir = node.getAttribute('data-direction') || 'outbound';
                            var show = filterMode === 'all' || dir === filterMode;
                            node.hidden = !show;
                            if (show) {
                                visibleNodes.push(node);
                            }
                        });

                        var tightCount = 0;
                        for (var i = 1; i < visibleNodes.length; i++) {
                            var prevNode = visibleNodes[i - 1];
                            var currNode = visibleNodes[i];
                            var currId = currNode.getAttribute('data-fleet-id') || '';
                            var gapEl = gapByFleetId[currId];
                            if (!gapEl) {
                                continue;
                            }

                            var prevTs = parseInt(prevNode.getAttribute('data-arrival-ts') || '0', 10);
                            var currTs = parseInt(currNode.getAttribute('data-arrival-ts') || '0', 10);
                            var gapSec = Math.max(0, currTs - prevTs);
                            var gapText = '+' + iaFormatDuration(gapSec);
                            var prevDest = prevNode.getAttribute('data-dest-coords') || '';
                            var currDest = currNode.getAttribute('data-dest-coords') || '';
                            var sameDest = prevDest !== '' && prevDest === currDest;

                            var severity = 'normal';
                            if (gapSec === 0) {
                                severity = 'same';
                                tightCount += 1;
                            } else if (gapSec <= 10) {
                                severity = 'tight';
                                tightCount += 1;
                            } else if (gapSec <= 60) {
                                severity = 'close';
                            }

                            gapEl.hidden = false;
                            gapEl.textContent = gapText;
                            gapEl.setAttribute('data-gap-seconds', String(gapSec));
                            gapEl.className = 'ia-mv-tl-gap is-' + severity + (sameDest ? ' is-same-dest' : '');
                            gapEl.setAttribute('title', sameDest
                                ? iaInterpolate(bulkLabels.gapSameDestTitle, { coords: currDest, gap: gapText })
                                : iaInterpolate(bulkLabels.gapTitle, { gap: gapText })
                            );
                        }

                        if (tightBadgeEl) {
                            tightBadgeEl.setAttribute('data-tight-count', String(tightCount));
                            tightBadgeEl.textContent = iaInterpolate(bulkLabels.tightGaps, { count: tightCount });
                            tightBadgeEl.hidden = tightCount === 0;
                        }
                        if (emptyEl) {
                            emptyEl.hidden = visibleNodes.length > 0;
                        }
                    }

                    $(panelEl).off('click.iaMvTlFilter', '.js-mv-tl-filter').on('click.iaMvTlFilter', '.js-mv-tl-filter', function (e) {
                        e.preventDefault();
                        var mode = String($(this).attr('data-tl-filter') || 'all');
                        $(panelEl).find('.js-mv-tl-filter').each(function () {
                            var active = String($(this).attr('data-tl-filter') || '') === mode;
                            $(this).toggleClass('is-active', active).attr('aria-pressed', active ? 'true' : 'false');
                        });
                        applyTimelineFilter(mode);
                    });

                    // Click timeline node -> scroll to & highlight matching fleet row
                    $(panelEl).off('click.iaMvTlNode', '.js-mv-tl-node').on('click.iaMvTlNode', '.js-mv-tl-node', function () {
                        var fleetId = $(this).attr('data-fleet-id');
                        if (!fleetId) {
                            return;
                        }
                        var rowEl = document.getElementById('fleet' + fleetId);
                        if (!rowEl) {
                            return;
                        }
                        rowEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        rowEl.classList.remove('ia-mv-row-highlight');
                        void rowEl.offsetWidth;
                        rowEl.classList.add('ia-mv-row-highlight');
                        window.setTimeout(function () {
                            rowEl.classList.remove('ia-mv-row-highlight');
                        }, 1600);
                    });

                    // Bulk Recall Safeguard (2-click armed confirmation with 6s auto-disarm)
                    var bulkBarEl = document.getElementById('iaMvBulkRecallBar');
                    if (!bulkBarEl) {
                        return;
                    }

                    var selectAllBtn = document.getElementById('iaMvSelectAllBtn');
                    var clearSelBtn = document.getElementById('iaMvClearSelectionBtn');
                    var selectedMetaEl = document.getElementById('iaMvSelectedMeta');
                    var recallSelectedBtn = document.getElementById('iaMvRecallSelectedBtn');
                    var recallAllBtn = document.getElementById('iaMvRecallAllBtn');
                    var cancelArmBtn = document.getElementById('iaMvRecallCancelBtn');
                    var statusEl = document.getElementById('iaMvBulkRecallStatus');

                    var recallableTotal = parseInt(bulkBarEl.getAttribute('data-recallable-total') || '0', 10);
                    var armedMode = null; // null | 'selected' | 'all'
                    var armTimer = null;
                    var bulkBusy = false;

                    function getCheckboxes() {
                        return Array.prototype.slice.call(document.querySelectorAll('.js-mv-recall-checkbox'));
                    }

                    function getSelectedIds() {
                        return getCheckboxes()
                            .filter(function (cb) { return cb.checked; })
                            .map(function (cb) { return cb.value; });
                    }

                    function setBulkStatus(msg, tone) {
                        if (!statusEl) {
                            return;
                        }
                        if (!msg) {
                            statusEl.hidden = true;
                            statusEl.textContent = '';
                            statusEl.className = 'ia-mv-bulk-status';
                            return;
                        }
                        statusEl.hidden = false;
                        statusEl.textContent = msg;
                        statusEl.className = 'ia-mv-bulk-status' + (tone ? (' is-' + tone) : '');
                    }

                    function disarmRecall(clearMsg) {
                        armedMode = null;
                        if (armTimer) {
                            window.clearTimeout(armTimer);
                            armTimer = null;
                        }
                        if (cancelArmBtn) {
                            cancelArmBtn.hidden = true;
                        }
                        if (recallSelectedBtn) {
                            recallSelectedBtn.classList.remove('is-armed');
                        }
                        if (recallAllBtn) {
                            recallAllBtn.classList.remove('is-armed');
                        }
                        if (clearMsg) {
                            setBulkStatus('', '');
                        }
                        refreshBulkUi();
                    }

                    function refreshBulkUi() {
                        var checkboxes = getCheckboxes();
                        var selectedIds = [];
                        checkboxes.forEach(function (cb) {
                            var rowEl = document.getElementById('fleet' + cb.value);
                            if (rowEl) {
                                rowEl.classList.toggle('ia-mv-row-selected', cb.checked);
                            }
                            if (cb.checked) {
                                selectedIds.push(cb.value);
                            }
                        });

                        var selectedCount = selectedIds.length;
                        if (selectedMetaEl) {
                            selectedMetaEl.textContent = iaInterpolate(bulkLabels.selectedMeta, {
                                selected: selectedCount,
                                total: recallableTotal
                            });
                        }
                        if (clearSelBtn) {
                            clearSelBtn.disabled = bulkBusy || selectedCount === 0;
                        }
                        if (selectAllBtn) {
                            selectAllBtn.disabled = bulkBusy || recallableTotal === 0 || selectedCount === checkboxes.length;
                        }
                        if (recallSelectedBtn) {
                            recallSelectedBtn.disabled = bulkBusy || selectedCount === 0;
                            if (!bulkBusy) {
                                recallSelectedBtn.textContent = armedMode === 'selected'
                                    ? iaInterpolate(bulkLabels.selectedConfirm, { count: selectedCount })
                                    : iaInterpolate(bulkLabels.selectedBtn, { count: selectedCount });
                            }
                        }
                        if (recallAllBtn) {
                            recallAllBtn.disabled = bulkBusy || recallableTotal === 0;
                            if (!bulkBusy) {
                                recallAllBtn.textContent = armedMode === 'all'
                                    ? iaInterpolate(bulkLabels.allConfirm, { count: recallableTotal })
                                    : iaInterpolate(bulkLabels.allBtn, { count: recallableTotal });
                            }
                        }
                    }

                    function armRecall(mode, count) {
                        disarmRecall(false);
                        armedMode = mode;
                        if (cancelArmBtn) {
                            cancelArmBtn.hidden = false;
                        }
                        if (mode === 'selected' && recallSelectedBtn) {
                            recallSelectedBtn.classList.add('is-armed');
                        } else if (mode === 'all' && recallAllBtn) {
                            recallAllBtn.classList.add('is-armed');
                        }
                        refreshBulkUi();
                        setBulkStatus(iaInterpolate(bulkLabels.armHint, { count: count }), 'warn');
                        armTimer = window.setTimeout(function () {
                            disarmRecall(true);
                        }, 6000);
                    }

                    function executeBulkRecall(mode) {
                        if (bulkBusy) {
                            return;
                        }
                        var ids = mode === 'selected' ? getSelectedIds() : [];
                        if (mode === 'selected' && ids.length === 0) {
                            disarmRecall(false);
                            setBulkStatus(bulkLabels.noneSelected, 'err');
                            return;
                        }

                        if (armTimer) {
                            window.clearTimeout(armTimer);
                            armTimer = null;
                        }
                        armedMode = null;
                        bulkBusy = true;
                        if (cancelArmBtn) {
                            cancelArmBtn.hidden = true;
                        }
                        if (recallSelectedBtn) {
                            recallSelectedBtn.classList.remove('is-armed');
                            if (mode === 'selected') {
                                recallSelectedBtn.textContent = bulkLabels.running;
                            }
                        }
                        if (recallAllBtn) {
                            recallAllBtn.classList.remove('is-armed');
                            if (mode === 'all') {
                                recallAllBtn.textContent = bulkLabels.running;
                            }
                        }
                        refreshBulkUi();

                        var payload = {
                            _token: iaFleetSpyCsrf,
                            mode: mode
                        };
                        if (mode === 'selected') {
                            payload['fleet_mission_ids'] = ids;
                        }

                        $.ajax({
                            url: bulkRecallUrl,
                            method: 'POST',
                            dataType: 'json',
                            data: payload
                        }).done(function (data) {
                            if (data && data.newAjaxToken) {
                                iaFleetSpyCsrf = data.newAjaxToken;
                                if (typeof token !== 'undefined') {
                                    token = data.newAjaxToken;
                                }
                            }
                            if (data && data.success) {
                                setBulkStatus(data.message || bulkLabels.running, 'ok');
                                reloadPage();
                            } else {
                                bulkBusy = false;
                                setBulkStatus((data && data.message) ? data.message : bulkLabels.error, 'err');
                                refreshBulkUi();
                            }
                        }).fail(function (xhr) {
                            var resp = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                            if (resp && resp.newAjaxToken) {
                                iaFleetSpyCsrf = resp.newAjaxToken;
                            }
                            bulkBusy = false;
                            setBulkStatus((resp && resp.message) ? resp.message : bulkLabels.error, 'err');
                            refreshBulkUi();
                        });
                    }

                    $(document).off('change.iaMvRecallCb', '.js-mv-recall-checkbox').on('change.iaMvRecallCb', '.js-mv-recall-checkbox', function () {
                        if (armedMode) {
                            disarmRecall(true);
                        } else {
                            refreshBulkUi();
                        }
                    });

                    if (selectAllBtn) {
                        selectAllBtn.addEventListener('click', function () {
                            if (bulkBusy) {
                                return;
                            }
                            getCheckboxes().forEach(function (cb) {
                                cb.checked = true;
                            });
                            disarmRecall(true);
                        });
                    }

                    if (clearSelBtn) {
                        clearSelBtn.addEventListener('click', function () {
                            if (bulkBusy) {
                                return;
                            }
                            getCheckboxes().forEach(function (cb) {
                                cb.checked = false;
                            });
                            disarmRecall(true);
                        });
                    }

                    if (cancelArmBtn) {
                        cancelArmBtn.addEventListener('click', function () {
                            disarmRecall(true);
                        });
                    }

                    if (recallSelectedBtn) {
                        recallSelectedBtn.addEventListener('click', function () {
                            if (bulkBusy) {
                                return;
                            }
                            var ids = getSelectedIds();
                            if (ids.length === 0) {
                                setBulkStatus(bulkLabels.noneSelected, 'err');
                                return;
                            }
                            if (armedMode === 'selected') {
                                executeBulkRecall('selected');
                            } else {
                                armRecall('selected', ids.length);
                            }
                        });
                    }

                    if (recallAllBtn) {
                        recallAllBtn.addEventListener('click', function () {
                            if (bulkBusy || recallableTotal <= 0) {
                                return;
                            }
                            if (armedMode === 'all') {
                                executeBulkRecall('all');
                            } else {
                                armRecall('all', recallableTotal);
                            }
                        });
                    }

                    refreshBulkUi();
                })();

            });
        </script>
    </div>

@endsection
