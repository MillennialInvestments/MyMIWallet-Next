# MyMI Sports: NFL running back props (Goldilocks)

Status: LIVE (#803, #805). Real-data import added in this change. Analytics only. No wagering, no money.

## What it does

- Stores per-game running back logs (rush att/yds/TD, targets, receptions, rec yds/TD) and opponent defense ranks.
- Tags every game with the opponent's tier, using the rank published **before** that week (no look-ahead), else the season rank:
  top = rank 1-10, mid = 11-22, bottom = 23-32. Rushing uses the rush-defense rank; receiving uses the rank vs RB receiving.
- Averages, medians and game counts for rushing, receiving and rush+rec yards: season, last 5, vs top / mid / bottom defenses.
- Projection for the next opponent = 50% tier average (shrunk toward the season average by 3 games of prior) + 30% last 5 + 20% season.
- Hit chance for a line = 65% normal model (spread floored at 12 / 8 / 15 yds) + 35% Laplace-smoothed tier hit rate.
- **Goldilocks pick:** hit chance between 55% and 75% (not too risky, not too safe), at least 3 points better than the no-vig sportsbook price, and positive EV. Highest EV wins; otherwise the verdict is "Pass".
- With no sportsbook lines, it suggests the highest over line and lowest under line that each hit about 65% of the time.

## Where

| Piece | Path |
|---|---|
| Pages (login required) | `/MyMISports/NFL`, `/MyMISports/NFL/Player/{id}?opponent=KC&market[]=rush_yds&line[]=65.5&over[]=-115&under[]=-105` |
| JSON | `/MyMISports/NFL/API/Goldilocks?player_id={id}&opponent=KC&lines=rush_yds:65.5:-115:-105` |
| Math | `app/Modules/Sports/Libraries/RbSplitsCalculator.php`, `GoldilocksEngine.php` |
| Storage | `SportsPropsService.php`, migration `2026-11-27-000100_CreateSportsPropAnalyticsTables` (`bf_sports_players`, `bf_sports_rb_game_logs`, `bf_sports_defense_ranks`) |
| Data | `Providers/StatsProviderInterface.php`, `CsvStatsProvider.php`, bundled fictional sample set in `app/Modules/Sports/Data/` |
| CLI | `php spark sports:import --provider sample`, `sports:import --logs FILE --defense FILE`, `sports:import --remove-sample --approve`, `sports:goldilocks --player Alpha --opponent KC --lines "rush_yds:65.5:-115:-105"` |
| Real data | `Providers/NflverseStatsProvider.php`, `PropLinesService.php`, `php spark sports:import --provider nflverse`, `php spark sports:lines` |
| Tests | `tests/unit/Sports/` (24 tests), `tests/smoke/sports-rb-props-smoke.sh` |

The sidebar's existing "My Sports" links (`/MyMISports`, `/MyMISports/NFL`, `/MyMISports/NBA`) now resolve; NBA goes to the NFL page until NBA work exists.

## Smoke test (staging, after merge)

One block, read-only checks first. Replace `<MERGE_SHA>` with the squash-merge commit on main before running.

```bash
cd /apps/TBI/repos/mymiwallet-next && git fetch -q origin && git log --oneline -1 origin/main
MIGRATE='2026-11-27-000100_CreateSportsPropAnalyticsTables' sudo bash scripts/ops/staging/mymi-staging.sh deploy <MERGE_SHA>
sudo rm -f /apps/TBI/www/mymiwallet-staging/shared/writable/cache/FileLocatorCache
bash /apps/TBI/www/mymiwallet-staging/current/tests/smoke/sports-rb-props-smoke.sh; echo "smoke exit=$?"
```

Good result: `RESULT PASS 4 FAIL 0` and `smoke exit=0`. To include the web-route check (3 more PASS lines, `PASS 7`), export `STAGING_AUTH=staging:<password>` from `~/mymi-staging-credentials.txt` first.

### Browser checklist (staging, signed in)

1. Open `/MyMISports/NFL`. Three "Sample RB … (sample)" players show with a "sample data" badge and the gambling disclaimer.
2. Click **Splits & Goldilocks** for Alpha. The "Averages by opponent defense rank" table shows bottom-10 rushing average above top-10.
3. Pick opponent **CHI** (sample #32 rush D), enter `rush yds / 70.5 / -115 / -105`, press **Find the Goldilocks bet**. Expect an OVER pick highlighted green.
4. Change the opponent to **CAR** (sample #1 rush D) and submit. Expect the projection to drop and the pick to flip to UNDER or Pass.
5. Leave the lines blank and submit. Expect "No sportsbook lines given" and suggested over/under lines per market.
6. Sign out and open `/MyMISports/NFL`. Expect the login page, not a 404.

Remove the sample players when done: `cd /apps/TBI/www/mymiwallet-staging/current && sudo -u www-data php spark sports:import --remove-sample --approve`.

## Real data

### Stats: nflverse (free, no key)

`php spark sports:import --provider nflverse [--season 2026]` downloads the free weekly player stats CSV
(`https://github.com/nflverse/nflverse-data/releases/download/stats_player/stats_player_week_{season}.csv`, about 5-9 MB) to
`writable/cache/nflverse/`, imports every RB row, and computes defense ranks from the same file: after each week every defense is
ranked by RB rushing yards per game allowed so far (1 = fewest), and separately by RB receiving yards. A week-N game uses the
ranks after week N-1 (no look-ahead); week 1 shows "rank unknown". Re-running updates rows in place. Use `--file PATH` to import a
file you already downloaded. License: CC BY 4.0 (checked against the nflverse-data LICENSE); pages show "Stats: nflverse (CC BY 4.0)".
Checked 2026-11-27 against the real 2026 file (weeks 1-12): 149 RBs, 941 game logs, 32 defenses, import under 1 second.

Cost-efficient schedule: once a day during the season (nflverse refreshes after games). One request per run.

### Sportsbook lines: The Odds API (optional, key in .env)

`php spark sports:lines` fetches RB prop lines (`player_rush_yds`, `player_reception_yds`, `player_rush_reception_yds`;
DraftKings then FanDuel) into `bf_sports_prop_lines` (migration `2026-11-27-000200_CreateSportsPropLinesTable`).
Does nothing unless `ODDS_API_KEY` is set in `.env`. The events list is free; each game costs about 3 credits.
Guards: only games starting in the next `--days 7`, at most `--max-events 16`, stops when remaining credits would fall under
`--reserve 25`, skips games already started. One run a week for a full slate is about 48 credits, so the free 500-credit plan
covers roughly two runs a week. The key is never logged (errors mask `apiKey=`).

With lines stored, a player page with no matchup typed in pre-fills the next opponent and the book's lines, and `/MyMISports/NFL`
lists "This week's Goldilocks picks". Typing your own lines still works and overrides them. Book names are matched to nflverse
names ignoring case, punctuation and Jr/Sr/II/III suffixes.

### Schedules and refresh buttons

- Timers (install once on gq-ai01: `sudo bash scripts/ops/systemd/install-mymi-sports-timers.sh --apply`):
  `mymi-sports-stats` daily 08:30 Chicago (`sports:import --provider nflverse`), `mymi-sports-lines` Tue+Sat 10:00 Chicago
  (`sports:lines --reserve 120`, about 300 credits a month). Remove with `--remove`.
- **Refresh stats now** (NFL page, POST `/MyMISports/NFL/Refresh`): re-downloads nflverse; one refresh per 15 minutes site-wide.
  nflverse publishes after games, so stats are never more current than its last update.
- **Refresh live lines** (player page, POST `/MyMISports/NFL/RefreshLines/{id}`): that team's next game only (free events list +
  about 3 credits), one per team per 15 minutes, never below a 100-credit reserve. Both need login + CSRF.

### CSV

Import a CSV export (columns in `CsvStatsProvider.php`; sample files show the format) with `sports:import --logs FILE --defense FILE --provider csv`.

## Gates and risks

- **Legal:** this is educational analytics. Taking, placing or brokering wagers, paid picks, or affiliate sportsbook links need a separate legal/compliance review per state before any build. Not enabled here.
- **Exposed key:** `app/Libraries/MyMISports.php` had an API-Sports key hardcoded in this public repo. This change reads `API_SPORTS_KEY` from `.env` instead, but the old key is in git history: **rotate it at api-sports.io**.
- Model weights are heuristics, not back-tested. Treat picks as a research aid.
- Production: deploy through `mymi-release.sh` with the named migrations in `MIGRATE=` after staging passes. Never plain `spark migrate`.

## Rollback

Revert the PR. Tables are additive; to drop them run the migration's `down()` (drops only `bf_sports_*`), or leave them unused.

## Accuracy audit, December 2026

Everything a user sees now comes from a real source, or says plainly that it is demo data.

| Page | Source | Refresh |
|---|---|---|
| NFL players, splits, Goldilocks | nflverse weekly stats | daily `mymi-sports-stats`, Refresh button |
| Next games, game pages (`/MyMISports/NFL/Game/{event}`) | stored Odds API lines + nflverse | `mymi-sports-lines` Tue/Sat, per-team Refresh |
| Line Shopping (`/My-Bets/Odds`) | stored Odds API lines only (DraftKings, FanDuel) | same as lines |
| +EV Radar (`/My-Bets/Value-Finder`) | arbitrage, middles and better-than-consensus prices computed from stored lines | same as lines |
| Prediction Markets (`/My-Predictions`) | Polymarket Gamma + Kalshi public APIs, no key | hourly `mymi-sports-markets` (`sports:markets`), Refresh button (15-min cooldown) |
| Leaderboard | users' settled paper trades only, names masked | settles inside `sports:markets` |
| NHL, MLB | NHL.com public API, MLB Stats API, no key | daily `mymi-sports-leagues` (`sports:leagues`, a few minutes) |
| NBA, Soccer, College | demo data, banner on every page | needs an approved feed key (see below) |

Removed or switched off:

- Real-money prediction orders (`Predictions/Order`, `Confirm`) return 403. They built "unsigned transactions" to placeholder addresses; there was never a real Polymarket or Kalshi order integration. `PredictionMarketsService::liveOrdersEnabled()` is hard `false`.
- Crypto on-ramp: page redirects, checkout returns 403 (placeholder MoonPay/Stripe partner ids).
- Invented markets (six seeded 2025 markets), leaderboard traders and the "1,500 USDC" weekly tournament. Open paper trades on the invented markets are refunded and the markets are marked `delisted` by `sports:markets`.
- Hard-coded odds boards and +EV "edges".

Paper trades settle when the source market resolves (won pays 1 credit per share). Paper trades are refused on closed markets, past close time, or prices older than 24 hours.

Feeds that still need an owner decision (each needs an account and key): NBA (balldontlie.io), soccer (football-data.org), college football (collegefootballdata.com).

Migration: `2026-12-04-000100_AddPredictionMarketSourceFields` (additive: source_url, resolved_outcome, synced_at).

## Keyed league feeds (NBA, soccer, college football), December 2026

`sports:leagues` (daily timer `mymi-sports-leagues`) also imports three keyed feeds when their key is in `shared/.env`. Without a key, that feed is reported as SKIPPED and the tab keeps its demo banner.

| Tab | Source | `.env` key | Notes |
| --- | --- | --- | --- |
| NBA | balldontlie.io | `BALLDONTLIE_API_KEY` | Player box scores from the last 30 days, and defense ranks from what opponents scored. Game stats need balldontlie's paid plan; the free plan fails with a clear reason and keeps the old data. |
| Soccer | football-data.org | `FOOTBALL_DATA_API_KEY` | Premier League and Champions League: team form from finished matches, fixtures for the next 14 days. No xG on this feed, so the page labels the columns "Goals". |
| College football | CollegeFootballData.com | `CFBD_API_KEY` | FBS SP+ ratings and the latest AP rank. |
| College basketball (`--league=ncaab`) | CollegeBasketballData.com | same `CFBD_API_KEY` | Division I adjusted offense, defense and net ratings (per 100 possessions), pace, and the latest AP rank. Season is the ending year (2025-26 is 2026). |

Each run is recorded in `bf_sports_feed_runs` (migration `2026-12-04-000300_CreateSportsFeedRunsTable`), which decides whether a tab shows its source line or the demo banner. Run one by hand with `php spark sports:leagues --league=nba|soccer|college`.

### API-Sports is the primary source (Tim's choice, 2026-12-04)

The dedicated keys above are used first. API-Sports (`API_SPORTS_KEY`, `ApiSportsLeagueImporter`) is only a fallback for a league whose own key is not set, because the free API-Sports plan only covers older seasons (2022 to 2024). The free plan allows 100 requests a day per sport, and the imports stay well under that:

| League | Requests per run | What it loads |
| --- | --- | --- |
| NBA (`v2.nba.api-sports.io`) | 31: the season schedule plus one per team | Box scores for finished regular-season games in the last 30 days, and defense ranks |
| Soccer (`v3.football.api-sports.io`) | 2: EPL (39) and UCL (2), one each | Team form from results, and fixtures for the next 14 days. Goals, not xG |
| College football (`v1.american-football.api-sports.io`) | 1: NCAA (league 2) | Points for, points against and margin per game, for teams with 4 or more games. No AP rank |

API-Sports reports plan limits, such as a season the plan does not cover, in its `errors` field. The import fails with that message and keeps the old data.

## Today's SGPs (`/My-Bets/Todays-SGPs`)

Ranks the best two-leg same-game parlays and the best single bets on the next slate (today in US Eastern time, or the next game day if today is over), with filters for All games, NFL, NBA, NHL and college basketball. MLB, soccer and college football have no sportsbook lines on the free odds plan, so their filters are shown but disabled.

- **Legs:** NFL player props from the Goldilocks model, plus moneylines, spreads and totals from `GameLinesService`. A leg needs its chance to beat the price by 3 points or more and positive expected value.
- **Game model:** each team's points (goals) scored and allowed per game this season, plus home edge, through a normal curve around the projected margin and total. The result is blended 50/50 with the books' no-vig price.
- **Team stats sources:** ESPN standings for NFL and NBA, `api-web.nhle.com` standings for NHL, and the stored CollegeBasketballData ratings for college basketball. All are free and need no key.
- **Parlays:** legs are treated as independent, and pairs that clearly move together are skipped. Those are a moneyline with a spread, two totals, or two bets on one player. The parlay price is the two decimal prices multiplied. Books usually pay less than that on same-game parlays, and the page says so.
- **Lines:** `php spark sports:gamelines --sport all` runs daily at 09:00 Chicago (`mymi-sports-gamelines` timer). It uses the free `/events` call to price only leagues that have games in the next 36 hours, at 2 or 3 credits per league. It skips a league when credits would drop below 60. NFL props (`sports:lines`) now run on Saturdays only. Together they use about 500 credits a month, which is the free plan's limit.
- **Credit management:** every Odds API call (free or paid, scheduled or a Refresh click) is logged to `bf_sports_odds_credits` with its cost and the credits left (migration `2026-12-06-000200_CreateSportsOddsCreditsTable`). `OddsApiBudget` blocks a paid call when it would break the job's reserve or the monthly pace: credits used may not exceed a straight line from 0 on the 1st to 500 at month end, plus 120 so a Saturday prop pull still fits. Skipped calls show as `monthly_pace` / `skipped: monthly credit pace`. `php spark sports:credits` prints credits left, the pace limit and spend per job without calling the API. Today's SGPs and Line Shopping show a credits-left line, with a warning when low (<100) or ahead of pace. `ODDS_API_MONTHLY_CREDITS` overrides 500 if the plan changes.
- **Tables:** `bf_sports_games` and `bf_sports_game_lines` (migration `2026-12-06-000100_CreateSportsGameLinesTables`).
