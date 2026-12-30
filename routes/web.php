<?php

use Illuminate\Support\Facades\Route;
use OGame\Http\Controllers\Admin\BotsController;
use OGame\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use OGame\Http\Controllers\Admin\DeveloperShortcutsController;
use OGame\Http\Controllers\Admin\FleetTimingController;
use OGame\Http\Controllers\Admin\RulesController as AdminRulesController;
use OGame\Http\Controllers\Admin\ServerAdministrationController;
use OGame\Http\Controllers\Admin\ServerSettingsController as AdminServerSettingsController;
use OGame\Http\Controllers\Admin\UniverseEventsController;
use OGame\Http\Controllers\AllianceController;
use OGame\Http\Controllers\AllianceDepotController;
use OGame\Http\Controllers\AllianceDiplomacyController;
use OGame\Http\Controllers\AuctionController;
use OGame\Http\Controllers\BuddiesController;
use OGame\Http\Controllers\ChangeNickController;
use OGame\Http\Controllers\CharacterClassController;
use OGame\Http\Controllers\ChatController;
use OGame\Http\Controllers\CombatSimulatorController;
use OGame\Http\Controllers\CommanderProfileController;
use OGame\Http\Controllers\DefenseController;
use OGame\Http\Controllers\DirectivesController;
use OGame\Http\Controllers\EmpireController;
use OGame\Http\Controllers\FacilitiesController;
use OGame\Http\Controllers\FleetCalculatorController;
use OGame\Http\Controllers\FleetController;
use OGame\Http\Controllers\FleetEventsController;
use OGame\Http\Controllers\GalaxyController;
use OGame\Http\Controllers\GuideController;
use OGame\Http\Controllers\HallOfFameController;
use OGame\Http\Controllers\HighscoreController;
use OGame\Http\Controllers\HomeController;
use OGame\Http\Controllers\ImportExportController;
use OGame\Http\Controllers\JumpGateController;
use OGame\Http\Controllers\LanguageController;
use OGame\Http\Controllers\MerchantController;
use OGame\Http\Controllers\MessagesController;
use OGame\Http\Controllers\NotesController;
use OGame\Http\Controllers\OptionsController;
use OGame\Http\Controllers\OverviewController;
use OGame\Http\Controllers\PhalanxController;
use OGame\Http\Controllers\PlanetAbandonController;
use OGame\Http\Controllers\PlanetMoveController;
use OGame\Http\Controllers\PublicHighscoreController;
use OGame\Http\Controllers\ResearchController;
use OGame\Http\Controllers\ResourcesController;
use OGame\Http\Controllers\RewardsController;
use OGame\Http\Controllers\RulesController;
use OGame\Http\Controllers\SearchController;
use OGame\Http\Controllers\SeoController;
use OGame\Http\Controllers\ServerSettingsController;
use OGame\Http\Controllers\SharedReportController;
use OGame\Http\Controllers\ShipyardController;
use OGame\Http\Controllers\TargetIntelController;
use OGame\Http\Controllers\TechtreeController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/guide', [GuideController::class, 'index'])->name('guide');

// Language switcher — accessible to both guests and authenticated users.
Route::get('/lang/{lang}', [LanguageController::class, 'switchLang'])->name('language.switch');

// Public AJAX endpoints (no auth required).
Route::get('/ajax/main/rules', [RulesController::class, 'ajaxRules'])->name('rules.ajax');
Route::get('/ajax/main/legal', [RulesController::class, 'ajaxLegal'])->name('legal.ajax');
Route::get('/ajax/main/privacy-policy', [RulesController::class, 'ajaxPrivacyPolicy'])->name('privacypolicy.ajax');
Route::get('/ajax/main/terms', [RulesController::class, 'ajaxTerms'])->name('terms.ajax');
Route::get('/ajax/main/contact', [RulesController::class, 'ajaxContact'])->name('contact.ajax');

// Search engine files (served dynamically so URLs follow the canonical domain).
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

// Public read-only top 10 feed for outside sites (the xLAx clan website).
Route::get('/api/public/highscores', [PublicHighscoreController::class, 'top'])
    ->middleware('throttle:60,1')
    ->name('public.highscores');

// Signed read-only shareable battle & espionage reports (safe for Discord / alliance links).
Route::get('/reports/battle/{battleReport}', [SharedReportController::class, 'battle'])
    ->middleware('signed')
    ->name('reports.shared.battle');
Route::get('/reports/espionage/{espionageReport}', [SharedReportController::class, 'espionage'])
    ->middleware('signed')
    ->name('reports.shared.espionage');

// Group: all logged in pages:
Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])->group(function () {
    // Overview
    Route::get('/overview', [OverviewController::class, 'index'])->name('overview.index');

    // Resources
    Route::get('/resources', [ResourcesController::class, 'index'])->name('resources.index');
    Route::get('/resources/settings', [ResourcesController::class, 'settings'])->name('resources.settings');
    Route::post('/resources/settings', [ResourcesController::class, 'settingsUpdate'])->name('resources.settingsUpdate');
    Route::get('/ajax/resources', [ResourcesController::class, 'ajax'])->name('resources.ajax');
    Route::get('/resources/add-buildrequest', [ResourcesController::class, 'addBuildRequest'])->name('resources.addbuildrequest');
    Route::post('/resources/add-buildrequest', [ResourcesController::class, 'addBuildRequest'])->name('resources.addbuildrequest.post');
    Route::post('/resources/downgrade', [ResourcesController::class, 'downgradeBuildRequest'])->name('resources.downgrade');
    Route::post('/resources/cancel-buildrequest', [ResourcesController::class, 'cancelBuildRequest'])->name('resources.cancelbuildrequest');

    // Facilities
    Route::get('/facilities', [FacilitiesController::class, 'index'])->name('facilities.index');
    Route::get('/ajax/facilities', [FacilitiesController::class, 'ajax'])->name('facilities.ajax');
    Route::get('/facilities/add-buildrequest', [FacilitiesController::class, 'addBuildRequest'])->name('facilities.addbuildrequest');
    Route::post('/facilities/add-buildrequest', [FacilitiesController::class, 'addBuildRequest'])->name('facilities.addbuildrequest.post');
    Route::post('/facilities/downgrade', [FacilitiesController::class, 'downgradeBuildRequest'])->name('facilities.downgrade');
    Route::post('/facilities/cancel-buildrequest', [FacilitiesController::class, 'cancelBuildRequest'])->name('facilities.cancelbuildrequest');
    Route::post('/ajax/facilities/halve-building', [FacilitiesController::class, 'halveBuilding'])->name('facilities.halvebuilding');
    Route::post('/ajax/facilities/complete-building', [FacilitiesController::class, 'completeBuilding'])->name('facilities.completebuilding');
    Route::post('/ajax/facilities/start-repairs', [FacilitiesController::class, 'startRepairs'])->name('facilities.startrepairs');
    Route::post('/ajax/facilities/complete-repairs', [FacilitiesController::class, 'completeRepairs'])->name('facilities.completerepairs');
    Route::post('/ajax/facilities/burn-wreck-field', [FacilitiesController::class, 'burnWreckField'])->name('facilities.burnwreckfield');
    Route::get('/ajax/facilities/wreck-field-status', [FacilitiesController::class, 'getWreckFieldStatus'])->name('facilities.wreckfieldstatus');
    Route::get('/ajax/facilities/destroy-rockets', [FacilitiesController::class, 'destroyRocketsOverlay'])->name('facilities.destroy-rockets-overlay');
    Route::post('/ajax/facilities/destroy-rockets', [FacilitiesController::class, 'destroyRockets'])->name('facilities.destroy-rockets');

    // Research
    Route::get('/research', [ResearchController::class, 'index'])->name('research.index');
    Route::get('/ajax/research', [ResearchController::class, 'ajax'])->name('research.ajax');
    Route::get('/research/add-buildrequest', [ResearchController::class, 'addBuildRequest'])->name('research.addbuildrequest');
    Route::post('/research/add-buildrequest', [ResearchController::class, 'addBuildRequest'])->name('research.addbuildrequest.post');
    Route::post('/research/cancel-buildrequest', [ResearchController::class, 'cancelBuildRequest'])->name('research.cancelbuildrequest');
    Route::post('/ajax/research/halve-research', [ResearchController::class, 'halveResearch'])->name('research.halveresearch');

    // Shipyard
    Route::get('/shipyard', [ShipyardController::class, 'index'])->name('shipyard.index');
    Route::get('/ajax/shipyard', [ShipyardController::class, 'ajax'])->name('shipyard.ajax');
    Route::post('/shipyard/add-buildrequest', [ShipyardController::class, 'addBuildRequest'])->name('shipyard.addbuildrequest');
    Route::post('/ajax/shipyard/halve-unit', [ShipyardController::class, 'halveUnit'])->name('shipyard.halveunit');
    Route::post('/ajax/shipyard/complete-unit', [ShipyardController::class, 'completeUnit'])->name('shipyard.completeunit');

    // Defense
    Route::get('/defense', [DefenseController::class, 'index'])->name('defense.index');
    Route::get('/ajax/defense', [DefenseController::class, 'ajax'])->name('defense.ajax');
    Route::post('/defense/add-buildrequest', [DefenseController::class, 'addBuildRequest'])->name('defense.addbuildrequest');

    // Techtree
    Route::get('/ajax/techtree', [TechtreeController::class, 'ajax'])->name('techtree.ajax');

    // Fleet
    Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::get('/fleet/movement', [FleetController::class, 'movement'])->name('fleet.movement');
    Route::get('/fleet/calculator', [FleetCalculatorController::class, 'index'])->name('fleet.calculator.index');
    Route::post('/fleet/calculator/flight', [FleetCalculatorController::class, 'calculateFlight'])->name('fleet.calculator.flight');
    Route::post('/fleet/calculator/transport', [FleetCalculatorController::class, 'calculateTransport'])->name('fleet.calculator.transport');
    Route::post('/fleet/calculator/consolidate', [FleetCalculatorController::class, 'consolidate'])->name('fleet.calculator.consolidate');
    Route::post('/fleet/calculator/fleetsave', [FleetCalculatorController::class, 'planFleetsave'])->name('fleet.calculator.fleetsave');

    Route::post('/ajax/fleet/dispatch/check-target', [FleetController::class, 'dispatchCheckTarget'])->name('fleet.dispatch.checktarget');
    Route::post('/ajax/fleet/dispatch/send-fleet', [FleetController::class, 'dispatchSendFleet'])->name('fleet.dispatch.sendfleet');
    Route::post('/ajax/fleet/dispatch/send-mini-fleet', [FleetController::class, 'dispatchSendMiniFleet'])->name('fleet.dispatch.sendminifleet');
    Route::post('/ajax/fleet/dispatch/recall-fleet', [FleetController::class, 'dispatchRecallFleet'])->name('fleet.dispatch.recallfleet');
    Route::post('/ajax/fleet/dispatch/recall-bulk', [FleetController::class, 'dispatchRecallBulk'])->name('fleet.dispatch.recallbulk');
    Route::post('/ajax/fleet/tactical-retreat', [FleetController::class, 'updateTacticalRetreat'])->name('fleet.tacticalretreat');

    // ACS Fleet Unions
    Route::post('/ajax/fleet/union/create', [FleetController::class, 'createUnion'])->name('fleet.union.create');
    Route::post('/ajax/fleet/union/join', [FleetController::class, 'joinUnion'])->name('fleet.union.join');
    Route::get('/ajax/fleet/union/available', [FleetController::class, 'getAvailableUnions'])->name('fleet.union.available');
    Route::get('/overlay/fleet/federation', [FleetController::class, 'federationOverlay'])->name('fleet.federation.overlay');

    // Fleet Templates (Standard Fleets)
    Route::get('/ajax/fleet/templates', [FleetController::class, 'getTemplates'])->name('fleet.templates.index');
    Route::post('/ajax/fleet/templates', [FleetController::class, 'saveTemplate'])->name('fleet.templates.store');
    Route::delete('/ajax/fleet/templates/{id}', [FleetController::class, 'deleteTemplate'])->name('fleet.templates.delete');

    Route::get('/ajax/fleet/eventbox/fetch', [FleetEventsController::class, 'fetchEventBox'])->name('fleet.eventbox.fetch');
    Route::get('/ajax/fleet/eventlist/fetch', [FleetEventsController::class, 'fetchEventList'])->name('fleet.eventlist.fetch');
    Route::post('/ajax/fleet/eventlist/checkevents', [FleetEventsController::class, 'checkEvents'])->name('fleet.eventlist.checkevents');

    // Galaxy
    Route::get('/galaxy', [GalaxyController::class, 'index'])->name('galaxy.index');
    Route::post('/ajax/galaxy', [GalaxyController::class, 'ajax'])->name('galaxy.ajax');
    Route::post('/ajax/galaxy/sweep-mode', [GalaxyController::class, 'updateSweepMode'])->name('galaxy.sweep-mode');
    Route::get('/overlay/galaxy/missile-attack', [GalaxyController::class, 'missileAttackOverlay'])->name('galaxy.missile-attack.overlay');
    Route::post('/ajax/galaxy/missile-attack', [GalaxyController::class, 'missileAttack'])->name('galaxy.missile-attack');

    // Phalanx
    Route::post('/ajax/phalanx/scan', [PhalanxController::class, 'scan'])->name('phalanx.scan');

    // Jump Gate
    Route::get('/ajax/jumpgate', [JumpGateController::class, 'index'])->name('jumpgate.index');
    Route::post('/ajax/jumpgate/execute', [JumpGateController::class, 'executeJump'])->name('jumpgate.execute');
    Route::post('/ajax/jumpgate/set-default-target', [JumpGateController::class, 'setDefaultTarget'])->name('jumpgate.setdefaulttarget');

    // Alliance Depot
    Route::get('/ajax/alliance-depot', [AllianceDepotController::class, 'index'])->name('alliance-depot.index');
    Route::post('/ajax/alliance-depot/send-supply-rocket', [AllianceDepotController::class, 'sendSupplyRocket'])->name('alliance-depot.send-supply-rocket');

    // Messages
    Route::get('/messages', [MessagesController::class, 'index'])->name('messages.index');
    // For handling message delete requests
    Route::post('/messages', [MessagesController::class, 'post'])->name('messages.post');
    // For handling tab change AJAX requests
    Route::get('/ajax/messages', [MessagesController::class, 'ajaxGetTabContents'])->name('messages.ajax.gettabcontents');
    // For bulk deleting filtered messages
    Route::post('/ajax/messages/bulk-delete', [MessagesController::class, 'bulkDelete'])->name('messages.ajax.bulk_delete');
    // For handling individual message AJAX requests by ID
    Route::get('/ajax/messages/{messageId}', [MessagesController::class, 'ajaxGetMessage'])->name('messages.ajax.getmessage');

    // Misc
    Route::get('/merchant', [MerchantController::class, 'index'])->name('merchant.index');
    Route::get('/merchant/resource-market', [MerchantController::class, 'resourceMarket'])->name('merchant.resource-market');
    Route::get('/merchant/market/{type}', [MerchantController::class, 'showMarket'])->name('merchant.market');
    Route::post('/merchant/call', [MerchantController::class, 'callMerchant'])->name('merchant.call');
    Route::post('/merchant/trade', [MerchantController::class, 'executeTrade'])->name('merchant.trade');
    Route::post('/merchant/dismiss', [MerchantController::class, 'dismissMerchant'])->name('merchant.dismiss');
    Route::get('/merchant/scrap', [MerchantController::class, 'scrap'])->name('merchant.scrap');
    Route::post('/merchant/scrap/bargain', [MerchantController::class, 'scrapBargain'])->name('merchant.scrap.bargain');
    Route::post('/merchant/scrap/execute', [MerchantController::class, 'scrapExecute'])->name('merchant.scrap.execute');
    // Armada Salvage Auction
    Route::get('/merchant/auction', [AuctionController::class, 'index'])->name('merchant.auction.index');
    Route::get('/ajax/merchant/auction/state', [AuctionController::class, 'state'])->name('merchant.auction.state');
    Route::post('/ajax/merchant/auction/bid', [AuctionController::class, 'bid'])->middleware('throttle:20,1')->name('merchant.auction.bid');
    Route::post('/merchant/auction/claim', [AuctionController::class, 'claim'])->name('merchant.auction.claim');

    Route::get('/merchant/import-export', [ImportExportController::class, 'index'])->name('merchant.import-export.index');
    Route::post('/merchant/import-export/purchase', [ImportExportController::class, 'purchase'])->name('merchant.import-export.purchase');
    Route::post('/merchant/import-export/reroll', [ImportExportController::class, 'reroll'])->name('merchant.import-export.reroll');
    Route::post('/merchant/import-export/claim', [ImportExportController::class, 'claim'])->name('merchant.import-export.claim');

    Route::get('/alliance', [AllianceController::class, 'index'])->name('alliance.index');
    Route::get('/alliance/apply/{alliance_id}', [AllianceController::class, 'showApplicationForm'])->name('alliance.application.form');
    Route::get('/alliance/info/{alliance_id}', [AllianceController::class, 'info'])->name('alliance.info');
    Route::get('/ajax/alliance/create', [AllianceController::class, 'ajaxCreate'])->name('alliance.ajax.create');
    Route::get('/ajax/alliance/overview', [AllianceController::class, 'ajaxOverview'])->name('alliance.ajax.overview');
    Route::get('/ajax/alliance/management', [AllianceController::class, 'ajaxManagement'])->name('alliance.ajax.management');
    Route::get('/ajax/alliance/broadcast', [AllianceController::class, 'ajaxBroadcast'])->name('alliance.ajax.broadcast');
    Route::get('/ajax/alliance/applications', [AllianceController::class, 'ajaxApplications'])->name('alliance.ajax.applications');
    Route::get('/ajax/alliance/classes', [AllianceController::class, 'ajaxClasses'])->name('alliance.ajax.classes');
    Route::post('/ajax/alliance/select-class', [AllianceController::class, 'selectClass'])->name('alliance.action.select_class');
    Route::get('/ajax/alliance/new-application', [AllianceController::class, 'ajaxNewApplication'])->name('alliance.ajax.new-application');
    Route::get('/ajax/alliance/handle-application/{alliance_id}', [AllianceController::class, 'ajaxHandleApplication'])->name('alliance.ajax.handleapplication');
    Route::post('/alliance/store', [AllianceController::class, 'store'])->name('alliance.store');
    Route::post('/alliance/apply', [AllianceController::class, 'apply'])->name('alliance.apply');
    Route::post('/alliance/action', [AllianceController::class, 'action'])->name('alliance.action');
    Route::post('/alliance/rank/create', [AllianceController::class, 'createRank'])->name('alliance.rank.create');
    Route::post('/alliance/members/kick', [AllianceController::class, 'kickMemberAction'])->name('alliance.members.kick');
    Route::post('/alliance/members/assign-rank', [AllianceController::class, 'assignRankAction'])->name('alliance.members.assign-rank');
    Route::post('/alliance/text/update', [AllianceController::class, 'updateAllianceText'])->name('alliance.text.update');

    // Alliance Diplomacy & Wars
    Route::get('/wars', [AllianceDiplomacyController::class, 'warsIndex'])->name('wars.index');
    Route::get('/ajax/alliance/diplomacy', [AllianceDiplomacyController::class, 'ajaxTab'])->name('alliance.ajax.diplomacy');
    Route::post('/ajax/alliance/diplomacy/propose', [AllianceDiplomacyController::class, 'proposePact'])->name('alliance.diplomacy.propose');
    Route::post('/ajax/alliance/diplomacy/accept', [AllianceDiplomacyController::class, 'acceptPact'])->name('alliance.diplomacy.accept');
    Route::post('/ajax/alliance/diplomacy/dissolve', [AllianceDiplomacyController::class, 'dissolveRelation'])->name('alliance.diplomacy.dissolve');
    Route::post('/ajax/alliance/diplomacy/declare-war', [AllianceDiplomacyController::class, 'declareWar'])->name('alliance.diplomacy.declare_war');
    Route::post('/ajax/alliance/diplomacy/peace', [AllianceDiplomacyController::class, 'peace'])->name('alliance.diplomacy.peace');
    Route::post('/ajax/alliance/diplomacy/surrender', [AllianceDiplomacyController::class, 'surrender'])->name('alliance.diplomacy.surrender');

    // Empire Overview
    Route::get('/empire', [EmpireController::class, 'index'])->name('empire.index');

    // Character Class
    Route::get('/characterclass', [CharacterClassController::class, 'index'])->name('characterclass.index');
    Route::post('/characterclass/select', [CharacterClassController::class, 'selectClass'])->name('characterclass.select');
    Route::post('/characterclass/deselect', [CharacterClassController::class, 'deselectClass'])->name('characterclass.deselect');

    Route::get('/options', [OptionsController::class, 'index'])->name('options.index');
    Route::post('/options', [OptionsController::class, 'save'])->name('options.save');

    Route::get('/highscore', [HighscoreController::class, 'index'])->name('highscore.index');
    Route::post('/ajax/highscore', [HighscoreController::class, 'ajax'])->name('highscore.ajax');

    Route::impersonate();

    // Chat
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/chat/send', [ChatController::class, 'sendMessage'])->name('chat.send');
    Route::post('/chat/history', [ChatController::class, 'getHistory'])->name('chat.history');
    Route::post('/chat/more', [ChatController::class, 'loadMore'])->name('chat.more');
    Route::post('/chat/read', [ChatController::class, 'markRead'])->name('chat.read');
    Route::post('/chat/visibility', [ChatController::class, 'toggleVisibility'])->name('chat.visibility');

    Route::get('/buddies', [BuddiesController::class, 'index'])->name('buddies.index');
    Route::post('/buddies', [BuddiesController::class, 'post'])->name('buddies.post');
    Route::get('/buddies/request-dialog', [BuddiesController::class, 'showRequestDialog'])->name('buddies.requestdialog');
    Route::post('/buddies/send-request', [BuddiesController::class, 'sendRequest'])->name('buddies.sendrequest');
    Route::post('/buddies/ignore', [BuddiesController::class, 'ignorePlayer'])->name('buddies.ignore');
    Route::post('/buddies/unignore', [BuddiesController::class, 'unignorePlayer'])->name('buddies.unignore');
    Route::get('/buddies/online', [BuddiesController::class, 'getOnlineBuddies'])->name('buddies.online');

    Route::get('/rewards', [RewardsController::class, 'index'])->name('rewards.index');
    Route::get('/directives', [DirectivesController::class, 'index'])->name('directives.index');
    Route::post('/directives/claim', [DirectivesController::class, 'claim'])->name('directives.claim');
    Route::get('/hall-of-fame', [HallOfFameController::class, 'index'])->name('halloffame.index');
    Route::get('/hall-of-fame/{battleReportId}', [HallOfFameController::class, 'show'])->whereNumber('battleReportId')->name('halloffame.show');
    Route::get('/simulator', [CombatSimulatorController::class, 'index'])->name('simulator.index');
    Route::post('/simulator/run', [CombatSimulatorController::class, 'run'])->name('simulator.run');
    Route::post('/simulator/presets', [CombatSimulatorController::class, 'savePreset'])->name('simulator.presets.save');
    Route::delete('/simulator/presets/{presetId}', [CombatSimulatorController::class, 'deletePreset'])->name('simulator.presets.delete');
    Route::get('/intel', [TargetIntelController::class, 'index'])->name('intel.index');
    Route::post('/ajax/intel/share', [TargetIntelController::class, 'share'])->name('intel.share');
    Route::post('/ajax/intel/share-bulk', [TargetIntelController::class, 'shareBulk'])->name('intel.share.bulk');
    Route::post('/ajax/intel/update', [TargetIntelController::class, 'updateShare'])->name('intel.update');
    Route::post('/ajax/intel/refresh', [TargetIntelController::class, 'refresh'])->name('intel.refresh');
    Route::post('/ajax/intel/unshare', [TargetIntelController::class, 'unshare'])->name('intel.unshare');
    Route::post('/ajax/intel/probes', [TargetIntelController::class, 'updateProbeCount'])->name('intel.probes');
    Route::get('/profile', [CommanderProfileController::class, 'self'])->name('profile.self');
    Route::get('/profile/{userId}', [CommanderProfileController::class, 'show'])->whereNumber('userId')->name('profile.show');
    Route::post('/profile/medals/claim', [CommanderProfileController::class, 'claimMedal'])->name('profile.medals.claim');
    Route::post('/profile/medals/claim-all', [CommanderProfileController::class, 'claimAllMedals'])->name('profile.medals.claim_all');
    Route::get('/planet-move', [PlanetMoveController::class, 'index'])->name('planetMove.index');
    Route::post('/ajax/planet-move', [PlanetMoveController::class, 'move'])->name('planetMove.move');
    Route::get('/ajax/planet-move/cancel', [PlanetMoveController::class, 'cancel'])->name('planetMove.cancel');

    Route::get('/overlay/search', [SearchController::class, 'overlay'])->name('search.overlay');
    Route::post('/ajax/search', [SearchController::class, 'search'])->name('search.ajax');

    Route::match(['get', 'post'], '/overlay/notes', [NotesController::class, 'overlay'])->name('notes.overlay');
    Route::get('/overlay/notes/view', [NotesController::class, 'view'])->name('notes.view');
    Route::post('/ajax/notes/create', [NotesController::class, 'ajaxCreate'])->name('notes.ajax.create');

    Route::get('/overlay/planet-abandon', [PlanetAbandonController::class, 'overlay'])->name('planetabandon.overlay');
    Route::post('ajax/planet-abandon/rename', [PlanetAbandonController::class, 'rename'])->name('planetabandon.rename');
    Route::post('ajax/planet-abandon/abandon-confirm', [PlanetAbandonController::class, 'abandonConfirm'])->name('planetabandon.abandon.confirm');
    Route::post('ajax/planet-abandon/abandon', [PlanetAbandonController::class, 'abandon'])->name('planetabandon.abandon');

    Route::get('/overlay/changenick', [ChangeNickController::class, 'overlay'])->name('changenick.overlay');
    Route::post('ajax/changenick/rename', [ChangeNickController::class, 'rename'])->name('changenick.rename');

    Route::get('/overlay/server-settings', [ServerSettingsController::class, 'overlay'])->name('serversettings.overlay');
});

// Group: all logged in pages:
Route::middleware(['auth', 'globalgame', 'locale', 'admin'])->group(function () {
    // Admin Health Dashboard
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard.index');
    Route::post('/admin/dashboard/retry-failed-jobs', [AdminDashboardController::class, 'retryFailedJobs'])->name('admin.dashboard.retry-failed-jobs');
    Route::post('/admin/dashboard/flush-failed-jobs', [AdminDashboardController::class, 'flushFailedJobs'])->name('admin.dashboard.flush-failed-jobs');

    // Universe Events
    Route::get('/admin/events', [UniverseEventsController::class, 'index'])->name('admin.events.index');
    Route::post('/admin/events', [UniverseEventsController::class, 'update'])->name('admin.events.update');
    Route::post('/admin/events/stop', [UniverseEventsController::class, 'stop'])->name('admin.events.stop');

    // Server settings
    Route::get('/admin/server-settings', [AdminServerSettingsController::class, 'index'])->name('admin.serversettings.index');
    Route::post('/admin/server-settings', [AdminServerSettingsController::class, 'update'])->name('admin.serversettings.update');

    // Rules
    Route::get('/admin/rules', [AdminRulesController::class, 'index'])->name('admin.rules.index');
    Route::post('/admin/rules', [AdminRulesController::class, 'update'])->name('admin.rules.update');

    // Fleet Timing Control (test tool)
    Route::get('/admin/fleet-timing', [FleetTimingController::class, 'index'])->name('admin.fleettiming.index');
    Route::post('/admin/fleet-timing/fast-forward', [FleetTimingController::class, 'fastForward'])->name('admin.fleettiming.fast-forward');
    Route::post('/admin/fleet-timing/fast-forward-all', [FleetTimingController::class, 'fastForwardAll'])->name('admin.fleettiming.fast-forward-all');
    Route::post('/admin/fleet-timing/reduce', [FleetTimingController::class, 'reduceTime'])->name('admin.fleettiming.reduce');

    // Bots (computer controlled empires)
    Route::get('/admin/bots', [BotsController::class, 'index'])->name('admin.bots.index');
    Route::post('/admin/bots/global', [BotsController::class, 'saveGlobal'])->name('admin.bots.global');
    Route::post('/admin/bots/pirates', [BotsController::class, 'savePirates'])->name('admin.bots.pirates');
    Route::post('/admin/bots/create', [BotsController::class, 'create'])->name('admin.bots.create');
    Route::post('/admin/bots/{id}', [BotsController::class, 'update'])->whereNumber('id')->name('admin.bots.update');
    Route::post('/admin/bots/{id}/turn', [BotsController::class, 'turn'])->whereNumber('id')->name('admin.bots.turn');

    // Server administration (multi-account detection, bans)
    Route::get('/admin/server-administration', [ServerAdministrationController::class, 'index'])->name('admin.server-administration.index');
    Route::post('/admin/server-administration/ban', [ServerAdministrationController::class, 'ban'])->name('admin.server-administration.ban');
    Route::post('/admin/server-administration/unban', [ServerAdministrationController::class, 'unban'])->name('admin.server-administration.unban');
    Route::post('/admin/server-administration/detection-settings', [ServerAdministrationController::class, 'saveDetectionSettings'])->name('admin.server-administration.detection-settings');
    Route::post('/admin/server-administration/dismiss', [ServerAdministrationController::class, 'dismiss'])->name('admin.server-administration.dismiss');
    Route::post('/admin/server-administration/clear-cache', [ServerAdministrationController::class, 'clearCache'])->name('admin.server-administration.clear-cache');
    Route::post('/admin/server-administration/attack-block', [ServerAdministrationController::class, 'saveAttackBlock'])->name('admin.server-administration.attack-block');
    Route::post('/admin/server-administration/stuck-missions/settings', [ServerAdministrationController::class, 'saveStuckMissionSettings'])->name('admin.server-administration.stuck-missions.settings');
    Route::post('/admin/server-administration/stuck-missions/process', [ServerAdministrationController::class, 'processStuckMission'])->name('admin.server-administration.stuck-missions.process');
    Route::post('/admin/server-administration/stuck-missions/recover-homeworld', [ServerAdministrationController::class, 'recoverStuckMissionToHomeworld'])->name('admin.server-administration.stuck-missions.recover-homeworld');

    // Developer shortcuts and player impersonation (gated off in production by default via ADMIN_DEV_SHORTCUTS)
    Route::middleware(['admin.dev'])->group(function () {
        Route::get('/admin/developer-shortcuts', [DeveloperShortcutsController::class, 'index'])->name('admin.developershortcuts.index');
        Route::post('/admin/developer-shortcuts', [DeveloperShortcutsController::class, 'update'])->name('admin.developershortcuts.update');
        Route::post('/admin/developer-shortcuts/resources', [DeveloperShortcutsController::class, 'updateResources'])->name('admin.developershortcuts.update-resources');
        Route::post('/admin/developer-shortcuts/impersonate', [DeveloperShortcutsController::class, 'impersonate'])->name('admin.developershortcuts.impersonate');
        Route::post('/admin/developershortcuts/create-at-coords', [DeveloperShortcutsController::class, 'createAtCoords'])->name('admin.developershortcuts.create-at-coords');
        Route::post('/admin/developershortcuts/create-debris', [DeveloperShortcutsController::class, 'createDebris'])->name('admin.developershortcuts.create-debris');
        Route::post('/admin/developershortcuts/update-dark-matter', [DeveloperShortcutsController::class, 'updateDarkMatter'])->name('admin.developershortcuts.update-dark-matter');
    });
});
