<div id="eventListWrap">
    <div id="eventHeader">
        <a class="close_details eventToggle" href="javascript:toggleEvents();">
        </a>
        <h2>Events</h2>
    </div>
    <div id="iaEventListSpyStatus" class="ia-ev-spy-status" role="status" aria-live="polite" hidden></div>
    <table id="eventContent">
        <tbody>
        {{-- Parse the fleet events as separate rows --}}
        @foreach ($fleet_events as $fleet_event)
            @if ($fleet_event->is_union_summary)
                @include ('ingame.fleetevents.eventrow-union', ['fleet_event_row' => $fleet_event])
            @else
                @include ('ingame.fleetevents.eventrow', ['fleet_event_row' => $fleet_event])
            @endif
        @endforeach
        </tbody>
    </table>
    <div id="eventFooter"></div>
</div>
<script type="text/javascript">
    var timeDelta = 1713793145000 - (new Date()).getTime();
    var LocalizationStrings = {"timeunits":{"short":{"year":"y","month":"m","week":"w","day":"d","hour":"h","minute":"m","second":"s"}},"status":{"ready":"done"},"decimalPoint":".","thousandSeperator":",","unitMega":"M","unitKilo":"K","unitMilliard":"Bn","question":"Question","error":"Error","loading":"load...","notice":"Reference","yes":"yes","no":"No","ok":"Ok","attention":"Caution","outlawWarning":"You are about to attack a stronger player. If you do this, your attack defences will be shut down for 7 days and all players will be able to attack you without punishment. Are you sure you want to continue?","lastSlotWarningMoon":"This building will use the last available building slot. Expand your Lunar Base to receive more space. Are you sure you want to build this building?","lastSlotWarningPlanet":"This building will use the last available building slot. Expand your Terraformer or buy a Planet Field item to obtain more slots. Are you sure you want to build this building?","forcedVacationWarning":"Confirm your lobby account now and we\u2019ll gift you Dark Matter in each universe!","planetMoveBreakUpWarning":"Caution! This mission may still be running once the relocation period starts and if this is the case, the process will be canceled. Do you really want to continue with this job?","moreDetails":"More details","lessDetails":"Less detail","planetOrder":{"lock":"Lock arrangement","unlock":"Unlock arrangement"},"darkMatter":"Dark Matter","errorNotEnoughDM":"Not enough Dark Matter available!","activateItem":{"upgradeItemQuestion":"Would you like to replace the existing item? The old bonus will be lost in the process.","upgradeItemQuestionHeader":"Replace item?"},"characterClassItem":{"buyAndActivateItemQuestion":"Do you want to activate the #characterClassName# class for #darkmatter# Dark Matter? In doing so, you will lose your current class.","activateItemQuestion":"Do you want to activate the #characterClassName# class? In doing so, you will lose your current class."},"allianceClassItem":{"buyAndActivateItemQuestion":"Do you want to activate the alliance class #allianceClassName# for #darkmatter# Dark Matter? In doing so, you will lose your current alliance class.","activateItemQuestion":"Do you want to activate the alliance class #allianceClassName#? In doing so, you will lose your current alliance class.","appendCurrentClassQuestion":"<br><br>Current alliance class: #currentAllianceClassName#<br><br>Last changed on: #lastAllianceClassChange#"},"LOCA_ALL_NETWORK_ATTENTION":"Caution","LOCA_ALL_YES":"yes","LOCA_ALL_NO":"No","redirectMessage":"By following this link, you will leave OGame. Do you wish to continue?"};
    $("a.icon_link.recallFleet").click(function (e) {
        e.preventDefault();
        var fleetId = $(this).attr("data-fleet-id");
        errorBoxDecision(
            "Recall",
            "Recall fleet",
            "yes",
            "No",
            function() {
                $.post(ajaxRecallFleetURI, {fleet_mission_id: fleetId, _token: '{{ csrf_token() }}'}, (data) => {
                    token = data.newAjaxToken

                    if (data.success) {
                        let currentUrl = window.location.href
                        let params = new URLSearchParams(currentUrl)
                        let currentComponent = params.get("component")

                        switch (currentComponent) {
                            case "movement":
                                window.location.reload()
                                return;
                            case "galaxy":
                                if (
                                    submitForm &&
                                    typeof submitForm === "function" &&
                                    typeof galaxy !== "undefined" &&
                                    typeof system !== "undefined"
                                ) {
                                    submitForm();
                                }
                                break;
                        }

                        getAjaxEventbox()
                        refreshFleetEvents()
                    }
                })
            }
        );
        return false;
    });

    (function ($) {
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

        var iaEventSpyUrl = @json(route('fleet.dispatch.sendminifleet'));
        var iaEventSpyCsrf = @json(csrf_token());
        var iaSpySending = @json(__('t_ingame.intel.respy_sending'));
        var iaSpySent = @json(__('t_ingame.intel.respy_sent'));
        var iaSpySentPrefix = @json(__('t_ingame.intel.respy_toast_sent'));
        var iaSpyRetry = @json(__('t_ingame.fleet.quick_respy_short'));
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
                url: iaEventSpyUrl,
                method: 'POST',
                dataType: 'json',
                data: {
                    _token: iaEventSpyCsrf,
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
                    iaEventSpyCsrf = data.newAjaxToken;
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
    })(jQuery);
</script>


