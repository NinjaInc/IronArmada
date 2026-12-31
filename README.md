<p align="center"><img src="docs/images/hero.jpg" alt="Iron Armada" width="880" /></p>

<p align="center"><img src="public/img/iron-armada/logo-iron-armada.png" alt="Iron Armada" width="420" /></p>

<p align="center"><strong>A self-hosted, browser-based space strategy MMO.</strong><br/>Build an economy, research technology, command fleets and fight for the top of the highscore.</p>

<p align="center">
<a href="#whats-new">What's new</a> • <a href="#features">Features</a> • <a href="#installation">Installation</a> • <a href="#upgrading">Upgrading</a> • <a href="#admin">Admin</a> • <a href="#public-highscore-feed">Highscore API</a>
</p>

<p align="center"><img src="docs/images/banners.jpg" alt="Iron Armada page banners" width="880" /></p>

Iron Armada is a private fork of [OGameX](https://github.com/lanedirt/OGameX), the open-source Laravel recreation of OGame, re-skinned and extended into its own game by Archon Tech. The strategy engine (planets, buildings, research, fleets, battles, moons, alliances) comes from OGameX. Everything on top of that is ours: a new visual identity, computer-controlled empires, pirate raids, daily directives, Discord integration, a mobile layout and a public highscore feed.

Stack: Laravel (PHP 8.5), Blade + legacy jQuery front end, Vite, MariaDB, Laravel Reverb (websockets), queue worker and scheduler, optional Rust battle engine. Runs in Docker and is published through a Cloudflare Tunnel.

## <a name="whats-new"></a>What's new

Latest first. Full history is in the commit log.

**Art pass and UI**
- Custom art for every page: banners for Facilities, Research, Shipyard, Defence, Fleet (Dispatch & Movement), Galaxy, Highscore, Hall of Fame, Empire Overview, Combat Simulator, Commander Dossier, Character Class, Alliance, Merchant, Directives, Messages, Battle Reports and Salvage Auction; menu icons; class and alliance-class emblems; intact & destroyed moon, debris-field, supply crate and missile icons; planet thumbnails for every biome; building, ship, defence and research tiles; resource, auction gavel and mission icons (including pirate raids and returning fleets).
- Chamfered panels with amber HUD corner brackets and angled title plates, tile state rings (available / building / locked), planet list hover states, vignette and polished buttons.
- New logo, favicons, space-battle login page and Android/iOS PWA launch splash screens.

**Gameplay**
- **War Room Live Target Integration, Unscouted Enemy Roster & Battle Feed (`/wars` ↔ `/intel` ↔ `/galaxy`):** active war scoreboard cards on `/wars` and in Alliance → Diplomacy display live enemy scan counts and loot totals (both Alliance Shared Intel and Personal Scans, visible strictly to participating warring alliances) with 1-click links straight into `/intel?scope=alliance&diplomacy=war&target_alliance=...` and `/intel?diplomacy=war&target_alliance=...` for immediate multi-wave raid launches, plus an opponent filter banner and War Room shortcut on `/intel`. Each participating active war card also includes an **Unscouted Enemy Roster** digest showing alliance `<24h` scan coverage (`covered/total · %`, automatically excluding vacation-mode accounts), prioritizing completely unscouted and stale (`>=24h`) rival members with 1-click **Galaxy `[G:S:P]`** jump links (and a **Share My Scan** shortcut whenever you already hold a fresh personal scan). Each active war card also surfaces a live **Recent War Battles & Plunder Feed** showing recent recorded engagements between the warring alliances (attacker/defender alliance tags, commander profile links, coordinates, Moon/Moon-Formed badges, destruction dealt/lost & net trade deltas, plundered loot & debris totals, signed public Battle Report links, and 1-click **Intel** shortcuts pre-filtered to the target).
- **Multi-Wave Raid Follow-Up Planner & Messages Quick Triage Bar (in `/intel`, `/simulator` & `/messages`):** expand any target on the Target Intel Board (My Intel or Alliance Intel), Combat Simulator, or directly inside individual `/messages` espionage report cards and full overlays into staggered farming waves (e.g., `50% -> 25% -> 12.5%` standard or `75% -> 18.8% -> 4.7%` Discoverer; in `/simulator`, follow-up waves dynamically adjust from the exact resources left behind after your simulated Wave 1 attack), showing cumulative plunder, remaining resources, exact Hyperspace-adjusted Small/Large Cargo counts, and 1-click Dispatch links per wave. Individual espionage reports in `/messages` also include 1-click **Raid (LC/SC)**, inline AJAX **Re-spy** (highlighting stale >24h scans), **Simulate**, **Share to Alliance Intel**, and **Open in Intel Board** (pre-filtered to the target's coordinates) action shortcuts, while Battle Report cards and full overlays expose 1-click **Dispatch Recyclers** (`mission=8`, `type=2`, exact `am209` count for remaining debris), inline AJAX **Re-spy**, and **Open in Intel Board** shortcuts. Both the **Espionage** and **Combat Reports** subtabs feature a combinable **Quick Triage Filter Bar** with live badge counts (`High Loot (>100K)`, `Undefended`, `Has Debris (>0)`, `Unshared`, `Stale (>24h)`, and `Moon Formed`, plus `Showing X / Y` readout and 1-click Reset), 1-click **Share All Visible Unshared** (for alliance commanders) and **Delete Filtered / Delete Visible** bulk actions (backed by ownership-checked batch AJAX endpoints), and automatic live state sync when reports are shared or deleted.
- **Espionage Target Intel Board & Alliance Shared Intel Feed (`/intel`):** linked from the top header bar and Messages header; includes both **My Intel** and an opt-in **Alliance Intel** tab (`?scope=alliance`, alliance-only visibility with configurable `24h` / `48h` / `72h` / `7d` TTL expiry, optional tactical callout notes, sharer attribution, sharer/officer inline tactical note editing & 1-click `+24h` / `+48h` TTL extend up to the 7d cap, sharer/officer revoke controls, live freshness indicators & `+N` tab badge whenever you hold a newer personal scan for a shared coordinate, expiring-soon `<=6h` highlights, and 1-click **Update Shared Report** / **Update All** refresh that replaces stale or expiring alliance scans while preserving tactical callout notes). Deduplicates espionage reports to the latest scan per planet and moon into a sortable farming & raid board (sort by lootable resources, activity, report age, live diplomacy status, fleet/defense value, or coordinates; filter by search, diplomacy, activity/inactivity, report freshness, min loot, undefended-only, or the 1-click **Stale Targets (>24h)** preset), with live **`WAR`/`ALLY`/`NAP`** overlays, visual **`STALE`** (>24h) badges, inline Quick-Spy default probe count controls (persisted to your user Options), a sequential **Stale Sweep** batch Re-spy action bar (`Re-spy Stale (up to free slots)`) with live progress bar and Stop control that respects remaining fleet slots and available probes, a 1-click **Share All Filtered Unshared** bulk action bar with TTL selector (`24h`/`48h`/`72h`/`7d`) on My Intel to push an entire filtered raid list straight to Alliance Intel, exact Small/Large Cargo counts, inline 1-click AJAX **Re-spy**, 1-click **Share to Alliance Intel** from `/intel` or Messages, and 1-click **Raid SC/LC**, **Simulate** (authorized for active alliance-shared reports), **Flight Calc**, and signed **Report** links.
- **Galaxy Diplomatic, Target Intelligence & Quick-Spy System Sweep (`/galaxy`):** Galaxy system rows display live **`WAR`**, **`ALLY`**, and **`NAP`** diplomatic badges and row accent highlights based on your alliance's active diplomatic relations (with status links straight into the War Room or Alliance Diplomacy), a subtle clickable **scan freshness pill** (`4h` fresh, alliance-shared blue, or `STALE 2d` >=24h) next to scouted planet names, plus quick **Open in Intel Board** (showing the scan age pill and linking straight to the target in My Intel or Alliance Intel), **Simulate Battle** (automatically pre-filling your latest personal or active alliance-shared Espionage Report for that planet or moon when available), and **Flight Calculator** shortcuts (auto-filling target coordinates and mission) inside Planet, Moon, and Player Galaxy tooltips. The Galaxy header also includes a 1-click **Quick-Spy System Sweep** bar with persisted target filter pills (`Inactive / Unscouted`, `Inactive Only`, or `Unscouted Only` with live per-mode target counts), an inline **Probes / Spy** preference selector (`1` / `3` / `5` / `10` presets or custom count, synced directly with `/intel` and user Options and applied live to both individual spy icons and system sweeps), and live progress & Stop controls that sequentially dispatch probes while respecting remaining fleet slots and safely skipping own worlds, teammates, buddies, Allied/NAP pacts, vacation players, admins, and protected targets.
- **Fleet Movement & Event Bar Quick Actions (`/fleet/movement` & Fleet Events widget):** active outbound fleet rows include a live UTC **Recall Return Clock** (showing the exact UTC return time if recalled right now, matching OGame's outbound-elapsed mirror and ACS hold mechanics), plus 1-click inline AJAX **Re-spy Target** (using your configured default espionage probe count) and **Open in Intel Board** (pre-filtered to target coordinates) shortcuts on outbound missions targeting foreign planets or moons. `/fleet/movement` also features a compact **Multi-Fleet Arrival Timeline** bar (grouping `All` / `Outbound` / `Returning` waves in arrival order with live countdowns, click-to-jump row highlights, and color-coded landing gap indicators flagging tight `≤10s` and same-target wave stacks) alongside a 2-click armed **Bulk Recall Safeguard** (`Recall Selected` and `Recall All Returnable`) backed by ownership- and rule-checked batch recall (`POST /ajax/fleet/dispatch/recall-bulk`).
- **Fleet Flight / Resource Calculator, Transport Helper & Fleetsave Planner:** `/fleet/calculator` (linked from Fleet Dispatch, Galaxy tooltips, and Empire Overview) includes a **Flight & Fuel Matrix** across every speed step (`100%`–`10%`, `5%` for General) with per-speed Dispatch links, a **Cargo & Transport Planner**, an **Empire Resource Consolidator**, and a **Fleetsave & Recall Planner** (Deployment, Moon Save, Colonisation Bounce, and Debris Harvest) that solves the optimal target and speed `%` for your wake-up duration or UTC return clock, highlights Phalanx safety and exact recall windows, and launches Fleet Dispatch pre-filled with ships, target, mission, fuel-deducted resources (`?metal=&crystal=&deuterium=`), and speed slider (`?speed=`). Step 3 of Fleet Dispatch (`/fleet`) also includes a live **Cargo & Plunder Auto-Balance Helper** with 1-click **Load Optimal Mix** (proportional Metal/Crystal/Deuterium split reserving flight fuel automatically), **Fill Remaining** (additive Deut -> Crystal -> Metal top-up for leftover bay space), **Clear**, live cargo utilisation meter, reserved-fuel readout, and Attack/ACS plunder bay indicator, a live 1-second **Return-Time & Recall Preview** right beside the speed slider showing **Arrival (UTC)**, **Round-Trip Return (UTC)** (or one-way Deployment indicator, with ACS Union sync and Expedition/ACS Defend holding time), and **Recall at Midpoint (UTC)** with exact home-landing time and UTC day-offset (`+Nd`) chips, and an **ACS Union Quick-Join & Arrival Sync Preview** (with 1-click Quick-Join union cards, optional `?union=` deep-link pre-selection, live Union Arrival UTC, Max `+30%` Slow-Down Window UTC, delay budget bar, post-sync landing clock, and 1-click **Auto-Fit Speed** solver when your current speed exceeds the 30% slow-down cap).
- **Alliance Diplomacy & Wars:** alliances can propose/accept Non-Aggression Pacts (NAP) and Military Alliances, unilaterally declare war (automatically dissolving any active pact), track live head-to-head war scoreboards (enemy destruction, loot plundered, and battle count automatically recorded on combat between warring alliances), view active/concluded conflicts at `/wars` and on public alliance pages, resolve wars via 2-step mutual peace treaties or surrender, and broadcast war declarations and outcomes to Discord.
- **Universe Events:** admin-toggleable temporary universe boosts (`/admin/events` with quick presets, auto-expiry, Discord announcement, and live in-game HUD banner) for 2× Expedition Finds, bonus Fleet-to-Debris %, and 2× Directive Dark Matter.
- **Commander Dossier & Service Medals:** `/profile` and `/profile/{userId}` career stats pages (linked directly from Highscore, Galaxy player tooltips, Alliance member lists, Buddies, Search, and Hall of Fame) showing rankings, character & alliance class emblems, combat record, 16 tiered Service Medals (Bronze/Silver/Gold/Mythic across Combat, Empire, Economy, and Command with live progress bars and one-time Dark Matter honorariums), directives completed, auctions won, and top battles without exposing private coordinates.
- **In-Game Combat Simulator:** `/simulator` runs multi-iteration battles directly on Iron Armada's real Rust/PHP battle engine with win/draw/loss odds, loot & cargo counts, debris & recyclers needed (with a 1-click **Dispatch Recyclers** shortcut pre-filling `mission=8`, `type=2`, target coords, and exact `am209` count), moon chance, OGame-accurate flight & recycler deuterium fuel estimates with fuel-adjusted net profit, **Save & Compare Scenarios / Quick Round Diff** (pin any run as a baseline, keep up to 6 saved scenario snapshots with 1-click fleet & tech restore, compare win rate, rounds, losses, loot, debris, fuel, and net profit deltas side-by-side with automatic fleet/tech tweak pills, and inspect an expandable round-by-round diff), Multi-Wave Raid Follow-Up Planner, reusable **Attacker Fleet Preset Profiles** (save/overwrite/delete up to 12 named compositions like *"Fast Farm"*, *"Cruiser Swarm"*, or *"RIP Clear"* with 1-click Load or Load & Run, plus 1-click **Load Planet Fleet** / **Planet Fleet & Run**), a 1-click **Dispatch This Fleet** shortcut (carrying all entered attacker ships `am202..am219` plus target coordinates & Attack mission straight into `/fleet`), and 1-click "Simulate Battle" prefill straight from any Espionage Report or Alliance Shared Intel target.
- **Merchant — Import / Export:** `/merchant/import-export` completes the Merchant with daily Bronze/Silver/Gold mystery supply containers purchasable with Metal (1×), Crystal (1.5×), or Deuterium (3×), up to 2 Dark Matter re-rolls, and instant delivery of resource caches, salvage ships, or Dark Matter.
- **Hall of Fame & Shareable Reports:** in-game `/hall-of-fame` archive (All-Time & This Week leaderboards, battle detail views) plus cryptographically signed public report URLs (`/reports/battle/{id}`, `/reports/espionage/{id}`) shareable from in-game reports and posted directly in Discord Hall of Fame announcements.
- **Empire Overview:** single-page `/empire` command dashboard summarizing all colonies & moons, stored resources, hourly/daily empire-wide production, used fields, building levels, ship counts, defenses, active Consolidation Hub summary, and per-colony/moon 1-click **Consolidate to Current** and **Send Transports** shortcuts linking straight into `/fleet` with exact Hyperspace-adjusted Large/Small Cargo counts, destination coordinates, `mission=3`, and fuel-deducted `?metal=&crystal=&deuterium=` pre-fill.
- **Alliance Classes:** alliances can choose between Warriors, Traders and Researchers (first selection free, 400k DM to switch, gated by alliance rank permissions), with real OGame-accurate passive gameplay bonuses (Traders: +5% mine & energy production, +10% planet/moon storage, +10% transporter speed; Warriors: +1 combat & espionage tech levels, +10% alliance-member flight speed; Researchers: +5% larger colonised planets, +10% expedition flight speed) and real alliance class emblems in espionage reports.
- **Armada Salvage Auction:** daily dark-matter auctions with live countdown, anti-sniping extensions, escrow/instant outbid refunds, unclaimed lot delivery onto any planet, Discord announcements and optional bot bidders.
- **Bots (NPC empires):** computer-controlled players with economy, research and fleet logic, difficulty levels and personalities. They colonise free slots, launch deep-space expeditions once Astrophysics is unlocked, harvest nearby debris fields with recyclers, scout targets with espionage probes before raiding, fleetsave when attacked (Hard bots), bid in auctions (when enabled) and raid clearly weaker targets on randomized schedules. Bot names end in `(NPC)`.
- **Pirate raids:** a raid-only bot personality that attacks with a fleet sized relative to the target, so raids are beatable. Protection rules and timing are configurable in Admin > Bots: never admins, banned or vacation players, accounts under N days old or N points; per-target cooldown with random jitter; per-turn raid chance and randomized daily spacing; daily raid cap; global on/off.
- **Directives:** daily and weekly objectives (building and research gains, fleet missions, espionage, expeditions, debris harvesting, plus Daily/Weekly Sweep completion bonuses) that pay dark matter, claimable once per period.
- **Espionage report QoL:** real target status badges (`active` / `inactive` / `vacation`), real planet activity tracking (`<15m`, `15–60m`, `>60m`), real calculated loot (50% standard / 75% Discoverer), exact Small/Large Cargo counts with one-click Fleet Dispatch raid links that pre-select the required ships, 1-click Combat Simulator launch, real fleet/defense resource totals, target character class and alliance class emblem.
- **Expedition fleet templates:** pick a saved standard fleet directly from the Galaxy page to pre-select it on Fleet Dispatch.
- **Queue as many as you can afford:** building and research queues accept every item you can pay for.
- **Options page:** interface preferences are stored per player (events display position, detailed galaxy activity minutes, autofocus, animations, popups, sort order, results per page and more) and the dropdowns work.

**Platform**
- **Admin Health Dashboard & Audit Log:** `/admin/dashboard` shows live queue depth, scheduler heartbeat, failed jobs (with one-click retry/flush), bot activity and an automatic write-action audit trail (with secret redaction); dev shortcuts are gated behind `ADMIN_DEV_SHORTCUTS`.
- **Mobile & PWA:** installable Progressive Web App (`manifest.webmanifest`, service worker, splash screens), responsive in-game shell and card-style Galaxy view.
- **Multi-domain WebSockets & Cloudflare Tunnel real IP:** optional `REVERB_CLIENT_HOST=auto` follows the active domain, and trusted-proxy + `CF-Connecting-IP` handling resolves real visitor IPs behind Docker and Cloudflare Tunnel for logs, bans, multi-account detection and API rate limits.
- **Discord:** new-player, auction, pirate-raid, live Hall of Fame battle announcements (with signed report links) and scheduled weekly universe digests (top commanders, military leaders, biggest battles, auction winners), plus deduplicated exception alerts with request, user, real IP and commit context via a webhook set in Admin > Server Settings (stored in the database, never in the repo).
- **Search engine setup:** dynamic `robots.txt` and `sitemap.xml`, Open Graph / Twitter card tags and canonical URLs for the login page, `noindex` on everything in-game. Setup steps in [docs/SEO.md](docs/SEO.md).
- **Public highscore feed:** read-only JSON leaderboard for external sites, see [below](#public-highscore-feed).
- **Cleanup:** dead premium, shop, payment and officer pages removed; dead outgame links, Techtree Rapidfire links and buddy/ignored alliance tags fixed; Iron Armada copy and welcome message; legacy fake message placeholders removed and message unread counts consolidated into a single SQL query.
- **Hardening:** build, research and unit requests with a missing CSRF token now answer with a normal error instead of a server exception; interplanetary missile flight speed respects war fleet speed.

## <a name="features"></a>Features

Core game (inherited from OGameX, and still fully tested):

- Planets, buildings, research, shipyard, defence, galaxy, highscores, messages
- Fleet missions: transport, deployment, colonisation, espionage, attack, ACS, recycle, expedition, moon destruction, missile attacks
- Battle engine in Rust (via PHP FFI, up to ~200x faster) with a PHP fallback
- Moons with phalanx and jump gate, debris fields, wreck fields and Space Dock
- Character classes, alliances (with alliance classes), buddies, notes, fleet templates, in-game chat
- Dark matter features (non-commercial): merchant and planet relocation
- Admin panel, multi-language

Iron Armada additions: bots, pirates, directives, Discord notifications, mobile layout, public highscore feed, new art and UI (see above).

<p align="center"><img src="docs/images/menu-icons.jpg" alt="Menu icons" width="880" /></p>

## <a name="installation"></a>Installation

Iron Armada runs in Docker. The first start can take up to 10 minutes (Composer install and Rust compile).

```bash
git clone https://github.com/NinjaInc/IronArmada.git
cd IronArmada

# production
cp .env.example-prod .env        # then edit .env: APP_URL, database passwords, Reverb and Discord settings
docker compose -f docker-compose.prod.yml up -d --build --force-recreate

# development
docker compose up -d
```

The first account you register is made an admin. Production runs in forced-HTTPS mode with a self-signed certificate by default; in our deployment TLS is terminated by the Cloudflare Tunnel in front of it. Change the default database passwords before going live.

Assets are compiled with Vite and the build output in `public/build` is tracked in git. After changing CSS or JS run `npm run build` and commit the result.

## <a name="upgrading"></a>Upgrading

```bash
git pull origin main
docker compose -f docker-compose.prod.yml up -d --build --force-recreate --remove-orphans
```

The entrypoint runs database migrations and refreshes caches on start. If you cache routes, clear them (`php artisan route:clear`) so new routes are picked up. Ask players to hard-refresh after a UI update.

## <a name="admin"></a>Admin

- Make someone an admin: `docker compose exec ogamex-app php artisan ogamex:admin:assign-role {username}` (remove with `ogamex:admin:remove-role`). Add `-f docker-compose.prod.yml` for production.
- **Dashboard (`/admin/dashboard`):** live players online, scheduler heartbeat health, pending/failed queue jobs (with retry & clear buttons), active auction and 24h bot/pirate summary, and an automatic admin action audit log (secrets redacted).
- **Server Settings:** game speed and rules, the Discord webhook URL (masked once saved) and more.
- **Bots:** enable bots and pirates, set difficulty, protection rules, raid caps and timing randomization, and see activity stats and the recent raid log.
- **Production hardening:** Developer Shortcuts and player impersonation are disabled automatically when `APP_ENV=production` unless `ADMIN_DEV_SHORTCUTS=true` is explicitly set in `.env`.

## <a name="public-highscore-feed"></a>Public highscore feed

A read-only leaderboard for external websites. No login, rate limited to 60 requests per minute, cached for 5 minutes.

```
GET /api/public/highscores
```

```json
{
  "game": "Iron Armada",
  "players": 7,
  "updated_at": "2026-11-15T04:30:00+00:00",
  "categories": {
    "general":  [ { "rank": 1, "name": "...", "alliance": "TAG or null", "points": 123, "bot": false } ],
    "economy":  [ "..." ],
    "research": [ "..." ],
    "military": [ "..." ]
  }
}
```

Each category lists up to 10 entries. Admin accounts and Legor are always excluded, bots are included with `"bot": true`, and no emails, IDs or coordinates are exposed. The contract is relied on by the xLAx website, so treat it as stable.

## Development

Run everything through Docker, for example `docker compose run --rm ogamex-app <command>`. After code changes run, in order: `composer run rector`, `composer run cs`, `composer run stan`, `composer run tests`. Schema changes go in new migrations, never edit a merged one. See [CONTRIBUTING.md](CONTRIBUTING.md) and [AGENTS.md](AGENTS.md).

## Credits and licence

- Iron Armada is built on [OGameX](https://github.com/lanedirt/OGameX) by [@lanedirt](https://github.com/lanedirt) and its contributors, licensed under the MIT licence (see [LICENSE](LICENSE)). Their work is the foundation of this game.
- Iron Armada additions and art: Archon Tech.
- Disclaimer: this is a non-commercial fan project. The concepts and rights for OGame belong to GameForge GmbH; support the official game at https://ogame.org.
