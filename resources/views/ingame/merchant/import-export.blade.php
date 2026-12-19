@extends('ingame.layouts.main')

@section('content')
    <div id="eventboxContent" style="display: none">
        <img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif">
    </div>

    <div id="traderOverviewcomponent" class="maincontent">
        <div id="traderOverview">
            <div id="inhalt">
                <div id="planet" style="height: 250px;" class="detail">
                    <div id="header_text" style="display: block;">
                        <h2>{{ __('t_merchant.import_export') }}</h2>
                        <a class="back_to_overview js_backToOverview tooltip js_hideTipOnMobile right" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}" style="display: inline;"></a>
                        <a class="small_back_to_overview js_backToOverview tooltip js_hideTipOnMobile" href="{{ route('merchant.index') }}" data-tooltip-title="{{ __('t_merchant.back') }}"></a>
                    </div>
                </div>
                <div class="c-left c-small"></div>
                <div class="c-right c-small"></div>

                <div id="div_traderImportExport" class="div_trader">
                    <div class="header">
                        <h2>{{ __('t_merchant.import_export') }} — {{ strtoupper($offer->tier) }} {{ __('t_merchant.ie_container') }}</h2>
                    </div>
                    <div class="content" style="padding: 14px;">
                        <p class="stimulus" style="margin-bottom: 14px;">
                            {{ __('t_merchant.ie_intro') }}
                        </p>

                        <div id="iaIeNotice" class="alert" style="display:none;margin-bottom:12px;"></div>

                        <div style="display:grid;grid-template-columns:220px minmax(0,1fr);gap:16px;align-items:start;">
                            <div style="text-align:center;background:rgba(12,20,30,.75);border:1px solid rgba(143,179,209,.3);padding:12px;border-radius:3px;">
                                <img src="/img/iron-armada/ui/import_export_crate.webp" alt="{{ __('t_merchant.import_export') }}" style="width:180px;height:180px;object-fit:cover;border:1px solid rgba(209,133,51,.55);border-radius:3px;">
                                <div style="margin-top:8px;font-weight:bold;color:#f5b942;text-transform:uppercase;letter-spacing:.08em;">
                                    {{ __('t_merchant.ie_tier_' . $offer->tier) }}
                                </div>
                                <div style="font-size:11px;color:#8fb3d1;margin-top:4px;">
                                    {{ __('t_merchant.ie_required_value') }}:
                                    <strong style="color:#fff;">{{ number_format($offer->cost_units) }}</strong>
                                </div>
                                <div style="font-size:11px;color:#8fb3d1;margin-top:4px;">
                                    {{ __('t_merchant.ie_next_offer') }}:
                                    <span id="iaIeCountdown">{{ gmdate('H:i:s', $seconds_until_reset) }}</span>
                                </div>
                            </div>

                            <div style="background:rgba(12,20,30,.75);border:1px solid rgba(143,179,209,.3);padding:14px;border-radius:3px;">
                                @if ($offer->status === \OGame\Models\ImportExportOffer::STATUS_AVAILABLE)
                                    <h3 style="margin:0 0 8px;color:#f5b942;">{{ __('t_merchant.ie_pay_with_resources') }} ({{ $planet_name }})</h3>
                                    <p style="font-size:11px;color:#9ab;margin-bottom:10px;">{{ __('t_merchant.ie_rates_hint') }}</p>

                                    <table class="members bborder" style="width:100%;font-size:12px;margin-bottom:10px;">
                                        <thead>
                                            <tr>
                                                <th>{{ __('t_merchant.ie_resource') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.ie_available') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.ie_weight') }}</th>
                                                <th style="text-align:right;">{{ __('t_merchant.ie_pay_amount') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td>{{ __('t_merchant.metal') }}</td>
                                                <td style="text-align:right;">{{ number_format($planet_metal) }}</td>
                                                <td style="text-align:right;">1.0x</td>
                                                <td style="text-align:right;">
                                                    <input type="number" id="ieMetal" min="0" max="{{ $planet_metal }}" value="0" class="textInput" style="width:110px;text-align:right;">
                                                    <button type="button" class="btn_blue js-ie-fill" data-res="metal" style="padding:2px 6px;font-size:10px;">{{ __('t_merchant.ie_fill') }}</button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('t_merchant.crystal') }}</td>
                                                <td style="text-align:right;">{{ number_format($planet_crystal) }}</td>
                                                <td style="text-align:right;">1.5x</td>
                                                <td style="text-align:right;">
                                                    <input type="number" id="ieCrystal" min="0" max="{{ $planet_crystal }}" value="0" class="textInput" style="width:110px;text-align:right;">
                                                    <button type="button" class="btn_blue js-ie-fill" data-res="crystal" style="padding:2px 6px;font-size:10px;">{{ __('t_merchant.ie_fill') }}</button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('t_merchant.deuterium') }}</td>
                                                <td style="text-align:right;">{{ number_format($planet_deuterium) }}</td>
                                                <td style="text-align:right;">3.0x</td>
                                                <td style="text-align:right;">
                                                    <input type="number" id="ieDeuterium" min="0" max="{{ $planet_deuterium }}" value="0" class="textInput" style="width:110px;text-align:right;">
                                                    <button type="button" class="btn_blue js-ie-fill" data-res="deuterium" style="padding:2px 6px;font-size:10px;">{{ __('t_merchant.ie_fill') }}</button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                                        <div style="font-size:12px;">
                                            {{ __('t_merchant.ie_offered_value') }}:
                                            <strong id="iaIeValue" style="color:#ff9b85;">0</strong> / <strong>{{ number_format($offer->cost_units) }}</strong>
                                        </div>
                                        <button type="button" id="iaIePurchaseBtn" class="btn_blue" disabled>
                                            {{ __('t_merchant.ie_buy_container') }}
                                        </button>
                                    </div>
                                @elseif ($offer->status === \OGame\Models\ImportExportOffer::STATUS_PURCHASED)
                                    <h3 style="margin:0 0 8px;color:#8be38b;">{{ __('t_merchant.ie_container_opened') }}</h3>
                                    <div style="padding:12px;background:rgba(111,207,151,.1);border:1px solid rgba(111,207,151,.45);border-radius:3px;margin-bottom:12px;">
                                        <div style="font-size:11px;color:#8fb3d1;text-transform:uppercase;">{{ __('t_merchant.ie_contents') }}</div>
                                        <div id="iaIeRewardText" style="font-size:18px;font-weight:bold;color:#fff;margin-top:4px;">{{ $reward_description }}</div>
                                    </div>
                                    <p style="font-size:11px;color:#9ab;margin-bottom:12px;">
                                        {{ __('t_merchant.ie_claim_target_note', ['planet' => $planet_name]) }}
                                    </p>
                                    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                                        <button type="button" id="iaIeClaimBtn" class="btn_blue" style="font-weight:bold;">
                                            {{ __('t_merchant.ie_claim_reward') }}
                                        </button>
                                        @if ($next_reroll_cost !== null)
                                            <button type="button" id="iaIeRerollBtn" class="btn_blue" {{ $dark_matter < $next_reroll_cost ? 'disabled' : '' }}>
                                                {{ __('t_merchant.ie_reroll_button', ['cost' => number_format($next_reroll_cost)]) }}
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <h3 style="margin:0 0 8px;color:#8fb3d1;">{{ __('t_merchant.ie_already_claimed_title') }}</h3>
                                    <p style="font-size:12px;color:#dbe7f3;margin-bottom:8px;">
                                        {{ __('t_merchant.ie_todays_reward') }}: <strong style="color:#f5b942;">{{ $reward_description }}</strong>
                                    </p>
                                    <p style="font-size:11px;color:#8fb3d1;">{{ __('t_merchant.ie_come_back_tomorrow') }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        (function () {
            const csrf = @json(csrf_token());
            const requiredCost = {{ (int)$offer->cost_units }};
            const maxRes = {
                metal: {{ (int)$planet_metal }},
                crystal: {{ (int)$planet_crystal }},
                deuterium: {{ (int)$planet_deuterium }}
            };
            const weights = { metal: 1.0, crystal: 1.5, deuterium: 3.0 };

            let secondsLeft = {{ (int)$seconds_until_reset }};
            const cdEl = document.getElementById('iaIeCountdown');
            if (cdEl) {
                setInterval(function () {
                    if (secondsLeft > 0) secondsLeft--;
                    const h = String(Math.floor(secondsLeft / 3600)).padStart(2, '0');
                    const m = String(Math.floor((secondsLeft % 3600) / 60)).padStart(2, '0');
                    const s = String(secondsLeft % 60).padStart(2, '0');
                    cdEl.textContent = h + ':' + m + ':' + s;
                }, 1000);
            }

            function showNotice(msg, isError) {
                const box = document.getElementById('iaIeNotice');
                if (!box) return;
                box.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
                box.textContent = msg;
                box.style.display = 'block';
            }

            const metalInput = document.getElementById('ieMetal');
            const crystalInput = document.getElementById('ieCrystal');
            const deutInput = document.getElementById('ieDeuterium');
            const valueEl = document.getElementById('iaIeValue');
            const purchaseBtn = document.getElementById('iaIePurchaseBtn');

            function recalc() {
                if (!metalInput || !crystalInput || !deutInput || !valueEl || !purchaseBtn) return;
                const m = Math.max(0, Math.min(maxRes.metal, parseInt(metalInput.value, 10) || 0));
                const c = Math.max(0, Math.min(maxRes.crystal, parseInt(crystalInput.value, 10) || 0));
                const d = Math.max(0, Math.min(maxRes.deuterium, parseInt(deutInput.value, 10) || 0));
                const val = Math.floor(m * weights.metal + c * weights.crystal + d * weights.deuterium);
                valueEl.textContent = val.toLocaleString();
                valueEl.style.color = val >= requiredCost ? '#8be38b' : '#ff9b85';
                purchaseBtn.disabled = val < requiredCost;
            }

            [metalInput, crystalInput, deutInput].forEach(function (el) {
                if (el) el.addEventListener('input', recalc);
            });

            document.querySelectorAll('.js-ie-fill').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const res = btn.getAttribute('data-res');
                    const currentM = res === 'metal' ? 0 : (parseInt(metalInput.value, 10) || 0);
                    const currentC = res === 'crystal' ? 0 : (parseInt(crystalInput.value, 10) || 0);
                    const currentD = res === 'deuterium' ? 0 : (parseInt(deutInput.value, 10) || 0);
                    const otherVal = Math.floor(currentM * 1.0 + currentC * 1.5 + currentD * 3.0);
                    const remaining = Math.max(0, requiredCost - otherVal);
                    const needed = Math.min(maxRes[res], Math.ceil(remaining / weights[res]));
                    if (res === 'metal') metalInput.value = needed;
                    if (res === 'crystal') crystalInput.value = needed;
                    if (res === 'deuterium') deutInput.value = needed;
                    recalc();
                });
            });

            if (purchaseBtn) {
                purchaseBtn.addEventListener('click', function () {
                    purchaseBtn.disabled = true;
                    fetch(@json(route('merchant.import-export.purchase')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({
                            metal: parseInt(metalInput.value, 10) || 0,
                            crystal: parseInt(crystalInput.value, 10) || 0,
                            deuterium: parseInt(deutInput.value, 10) || 0,
                        }),
                    })
                    .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                    .then(function (res) {
                        if (!res.ok || res.d.status !== 'success') {
                            showNotice(res.d.message || 'Error', true);
                            purchaseBtn.disabled = false;
                            return;
                        }
                        window.location.reload();
                    })
                    .catch(function () { showNotice('Network error', true); purchaseBtn.disabled = false; });
                });
            }

            const rerollBtn = document.getElementById('iaIeRerollBtn');
            if (rerollBtn) {
                rerollBtn.addEventListener('click', function () {
                    rerollBtn.disabled = true;
                    fetch(@json(route('merchant.import-export.reroll')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    })
                    .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                    .then(function (res) {
                        if (!res.ok || res.d.status !== 'success') {
                            showNotice(res.d.message || 'Error', true);
                            rerollBtn.disabled = false;
                            return;
                        }
                        window.location.reload();
                    })
                    .catch(function () { showNotice('Network error', true); rerollBtn.disabled = false; });
                });
            }

            const claimBtn = document.getElementById('iaIeClaimBtn');
            if (claimBtn) {
                claimBtn.addEventListener('click', function () {
                    claimBtn.disabled = true;
                    fetch(@json(route('merchant.import-export.claim')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    })
                    .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                    .then(function (res) {
                        if (!res.ok || res.d.status !== 'success') {
                            showNotice(res.d.message || 'Error', true);
                            claimBtn.disabled = false;
                            return;
                        }
                        showNotice(res.d.message, false);
                        setTimeout(function () { window.location.reload(); }, 900);
                    })
                    .catch(function () { showNotice('Network error', true); claimBtn.disabled = false; });
                });
            }
        })();
    </script>
@endsection
