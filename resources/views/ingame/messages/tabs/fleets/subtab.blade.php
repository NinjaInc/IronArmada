<div id="fleetsgenericpage">
    <div id="messagecontainercomponent">
    <!-- TODO: implement trash -->
    <!--<ul class="tab_inner ctn_with_trash clearfix"> -->
    <ul class="tab_inner clearfix">
        @php
            /** @var array{currentPage: int, totalPages: int, totalCount: int, perPage: int} $pagination */
            $currentPage = $pagination['currentPage'];
            $totalPages = max(1, $pagination['totalPages']);
            $firstPage = 1;
            $prevPage = max(1, $currentPage - 1);
            $nextPage = min($totalPages, $currentPage + 1);
            $lastPage = $totalPages;
        @endphp
        <ul class="pagination">
            <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="20" data-page="{{ $firstPage }}">|&lt;&lt;</li>
            <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="20" data-page="{{ $prevPage }}">&lt;</li>
            <li class="curPage" data-tab="20">{{ $currentPage }}/{{ $totalPages }}</li>
            <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="20" data-page="{{ $nextPage }}">&gt;</li>
            <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="20" data-page="{{ $lastPage }}">&gt;&gt;|</li>
        </ul>
        <input type="hidden" name="token"
               value="d99f68937305e0b2c3ff3f059259fcec">
        @php
            /** @var OGame\GameMessages\Abstracts\GameMessage[] $messages */
            $activeSubtab = $subtab ?? '';
            $isTriageSubtab = in_array($activeSubtab, ['espionage', 'combat_reports'], true) && count($messages) > 0;
            $triageMap = [];
            $triageTotal = count($messages);
            $triageCounts = [
                'high_loot' => 0,
                'undefended' => 0,
                'has_debris' => 0,
                'unshared' => 0,
                'stale' => 0,
                'moon_created' => 0,
            ];
            $triageHasAllianceShare = false;
            if ($isTriageSubtab) {
                foreach ($messages as $triageMessage) {
                    $attrs = $triageMessage->getTriageAttributes();
                    $triageMap[$triageMessage->getId()] = $attrs;
                    foreach ($triageCounts as $triageKey => $unusedCount) {
                        if ((int)($attrs[$triageKey] ?? 0) === 1) {
                            $triageCounts[$triageKey]++;
                        }
                    }
                    if ((int)($attrs['can_share'] ?? 0) === 1) {
                        $triageHasAllianceShare = true;
                    }
                }
            }
        @endphp
        @if ($isTriageSubtab)
            <li class="ia-msg-triage-bar js-msg-triage-bar"
                id="iaMsgTriageBar-{{ $activeSubtab }}"
                data-triage-subtab="{{ $activeSubtab }}"
                role="region"
                aria-label="{{ __('t_ingame.messages.triage_label') }}">
                <div class="ia-msg-triage-pills">
                    <span class="ia-msg-triage-label">{{ __('t_ingame.messages.triage_label') }}</span>
                    <button type="button"
                            class="ia-msg-triage-pill js-msg-triage-pill is-active"
                            data-triage-filter="all"
                            aria-pressed="true">
                        <span>{{ __('t_ingame.messages.triage_all') }}</span>
                        <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="all">{{ $triageTotal }}</span>
                    </button>
                    @if ($activeSubtab === 'espionage')
                        <button type="button"
                                class="ia-msg-triage-pill is-loot js-msg-triage-pill {{ $triageCounts['high_loot'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="high_loot"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_high_loot_title') }}">
                            <span>{{ __('t_ingame.messages.triage_high_loot') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="high_loot">{{ $triageCounts['high_loot'] }}</span>
                        </button>
                        <button type="button"
                                class="ia-msg-triage-pill is-undefended js-msg-triage-pill {{ $triageCounts['undefended'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="undefended"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_undefended_title') }}">
                            <span>{{ __('t_ingame.messages.triage_undefended') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="undefended">{{ $triageCounts['undefended'] }}</span>
                        </button>
                        <button type="button"
                                class="ia-msg-triage-pill is-debris js-msg-triage-pill {{ $triageCounts['has_debris'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="has_debris"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_has_debris_title') }}">
                            <span>{{ __('t_ingame.messages.triage_has_debris') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="has_debris">{{ $triageCounts['has_debris'] }}</span>
                        </button>
                        @if ($triageHasAllianceShare)
                            <button type="button"
                                    class="ia-msg-triage-pill is-unshared js-msg-triage-pill {{ $triageCounts['unshared'] === 0 ? 'is-zero' : '' }}"
                                    data-triage-filter="unshared"
                                    aria-pressed="false"
                                    title="{{ __('t_ingame.messages.triage_unshared_title') }}">
                                <span>{{ __('t_ingame.messages.triage_unshared') }}</span>
                                <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="unshared">{{ $triageCounts['unshared'] }}</span>
                            </button>
                        @endif
                        <button type="button"
                                class="ia-msg-triage-pill is-stale js-msg-triage-pill {{ $triageCounts['stale'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="stale"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_stale_title') }}">
                            <span>{{ __('t_ingame.messages.triage_stale') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="stale">{{ $triageCounts['stale'] }}</span>
                        </button>
                    @elseif ($activeSubtab === 'combat_reports')
                        <button type="button"
                                class="ia-msg-triage-pill is-debris js-msg-triage-pill {{ $triageCounts['has_debris'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="has_debris"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_has_debris_title') }}">
                            <span>{{ __('t_ingame.messages.triage_has_debris') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="has_debris">{{ $triageCounts['has_debris'] }}</span>
                        </button>
                        <button type="button"
                                class="ia-msg-triage-pill is-loot js-msg-triage-pill {{ $triageCounts['high_loot'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="high_loot"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_high_loot_title') }}">
                            <span>{{ __('t_ingame.messages.triage_high_loot') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="high_loot">{{ $triageCounts['high_loot'] }}</span>
                        </button>
                        <button type="button"
                                class="ia-msg-triage-pill is-moon js-msg-triage-pill {{ $triageCounts['moon_created'] === 0 ? 'is-zero' : '' }}"
                                data-triage-filter="moon_created"
                                aria-pressed="false"
                                title="{{ __('t_ingame.messages.triage_moon_created_title') }}">
                            <span>{{ __('t_ingame.messages.triage_moon_created') }}</span>
                            <span class="ia-msg-triage-pill-count js-triage-pill-count" data-count-for="moon_created">{{ $triageCounts['moon_created'] }}</span>
                        </button>
                    @endif
                </div>
                <div class="ia-msg-triage-meta">
                    <span class="ia-msg-triage-showing js-msg-triage-showing"
                          data-template="{{ __('t_ingame.messages.triage_showing', ['visible' => '__VISIBLE__', 'total' => '__TOTAL__']) }}">
                        {{ __('t_ingame.messages.triage_showing', ['visible' => $triageTotal, 'total' => $triageTotal]) }}
                    </span>
                    <button type="button" class="ia-msg-triage-reset js-msg-triage-reset" hidden>
                        {{ __('t_ingame.messages.triage_reset') }}
                    </button>
                </div>
                <div class="ia-msg-triage-bulk">
                    @if ($activeSubtab === 'espionage' && $triageHasAllianceShare)
                        <button type="button"
                                class="ia-msg-triage-bulk-btn is-share js-msg-bulk-share"
                                data-template="{{ __('t_ingame.messages.triage_bulk_share', ['count' => '__COUNT__']) }}"
                                title="{{ __('t_ingame.messages.triage_bulk_share_title') }}"
                                @if ($triageCounts['unshared'] === 0) disabled @endif>
                            {{ __('t_ingame.messages.triage_bulk_share', ['count' => $triageCounts['unshared']]) }}
                        </button>
                    @endif
                    <button type="button"
                            class="ia-msg-triage-bulk-btn is-delete js-msg-bulk-delete"
                            data-template-filtered="{{ __('t_ingame.messages.triage_bulk_delete_filtered', ['count' => '__COUNT__']) }}"
                            data-template-visible="{{ __('t_ingame.messages.triage_bulk_delete_visible', ['count' => '__COUNT__']) }}"
                            data-confirm-filtered="{{ __('t_ingame.messages.triage_bulk_delete_confirm_filtered', ['count' => '__COUNT__']) }}"
                            data-confirm-visible="{{ __('t_ingame.messages.triage_bulk_delete_confirm_visible', ['count' => '__COUNT__']) }}"
                            title="{{ __('t_ingame.messages.triage_bulk_delete_title') }}"
                            @if ($triageTotal === 0) disabled @endif>
                        {{ __('t_ingame.messages.triage_bulk_delete_visible', ['count' => $triageTotal]) }}
                    </button>
                    <span class="ia-msg-triage-status js-msg-triage-status" role="status" aria-live="polite" hidden></span>
                </div>
            </li>
        @endif
        @if (count($messages) === 0)
            <li class="no_msg">
                {{ __('t_ingame.messages.no_messages') }}
            </li>
            <br>
        @endif
        @foreach ($messages as $message)
            @php
                $triage = $isTriageSubtab ? ($triageMap[$message->getId()] ?? []) : [];
            @endphp
            <li class="msg @if ($message->isUnread()) msg_new @endif"
                data-msg-id="{{ $message->getId() }}"
                @if ($isTriageSubtab)
                    data-triage-kind="{{ $triage['kind'] ?? 'other' }}"
                    data-triage-report-id="{{ (int)($triage['report_id'] ?? 0) }}"
                    data-triage-loot="{{ (int)($triage['loot'] ?? 0) }}"
                    data-triage-high-loot="{{ (int)($triage['high_loot'] ?? 0) }}"
                    data-triage-undefended="{{ (int)($triage['undefended'] ?? 0) }}"
                    data-triage-debris="{{ (int)($triage['debris'] ?? 0) }}"
                    data-triage-has-debris="{{ (int)($triage['has_debris'] ?? 0) }}"
                    data-triage-stale="{{ (int)($triage['stale'] ?? 0) }}"
                    data-triage-can-share="{{ (int)($triage['can_share'] ?? 0) }}"
                    data-triage-shared="{{ (int)($triage['shared'] ?? 0) }}"
                    data-triage-unshared="{{ (int)($triage['unshared'] ?? 0) }}"
                    data-triage-moon-created="{{ (int)($triage['moon_created'] ?? 0) }}"
                @endif>
                <div class="msg_status"></div>
                <div class="msg_head">
                    @if ($message->getSubtab() === 'combat_reports' && $message->getKey() !== 'fleet_lost_contact')
                        <span class="msg_title middlemark">{!! $message->getSubject() !!}</span>
                    @else
                        <span class="msg_title blue_txt">{!! $message->getSubject() !!}</span>
                    @endif
                    <span class="fright">
                        <a href="javascript: void(0);" class="fright">
                            <span class="icon_nf icon_refuse js_actionKill tooltip js_hideTipOnMobile tpd-hideOnClickOutside" title=""></span>
                        </a>

                        <span class="msg_date fright">{{ $message->getDateFormatted() }}</span>
                    </span>
                    <br>
                    <span class="msg_sender_label">{{ __('t_ingame.messages.from') }}:</span>
                    <span class="msg_sender">{{ $message->getFrom() }}</span>
                </div>
                <span class="msg_content">
                  {!! $message->getBody() !!}
                </span>
                <message-footer class="msg_actions">
                    <message-footer-actions>
                        {!! $message->getFooterActions() !!}
                    </message-footer-actions>
                    <message-footer-details>
                        {!! $message->getFooterDetails() !!}
                    </message-footer-details>
                </message-footer>
                <script type="text/javascript">
                    initOverlays();
                </script>

            </li>
        @endforeach
        @if ($isTriageSubtab)
            <li class="ia-msg-triage-empty js-msg-triage-empty" hidden>
                <span>{{ __('t_ingame.messages.triage_empty') }}</span>
                <button type="button" class="ia-msg-triage-reset js-msg-triage-reset">
                    {{ __('t_ingame.messages.triage_show_all') }}
                </button>
            </li>
        @endif
        <ul class="pagination">
            <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="20" data-page="{{ $firstPage }}">|&lt;&lt;</li>
            <li class="paginator @if($currentPage <= 1) disabled @endif" data-tab="20" data-page="{{ $prevPage }}">&lt;</li>
            <li class="curPage" data-tab="20">{{ $currentPage }}/{{ $totalPages }}</li>
            <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="20" data-page="{{ $nextPage }}">&gt;</li>
            <li class="paginator @if($currentPage >= $totalPages) disabled @endif" data-tab="20" data-page="{{ $lastPage }}">&gt;&gt;|</li>
        </ul>
    </ul>
    @include('ingame.messages.tabs.subtab-init-js')
</div>
</div>
