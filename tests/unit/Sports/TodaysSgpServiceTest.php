<?php

declare(strict_types=1);

namespace Tests\Unit\Sports;

use App\Modules\Sports\Libraries\TodaysSgpService;
use CodeIgniter\Test\CIUnitTestCase;

final class TodaysSgpServiceTest extends CIUnitTestCase
{
    // Sunday Dec 7 2025, 12:00 Eastern.
    private int $now = 1765126800;

    private function game(string $sport, string $id, string $utc): array
    {
        return ['sport' => $sport, 'event_id' => $id, 'home_team' => 'Home ' . $id, 'away_team' => 'Away ' . $id, 'commence_time' => $utc];
    }

    private function leg(string $sport, string $id, string $kind, string $subject, string $sel, int $odds, float $p, string $utc): array
    {
        $dec = $odds > 0 ? 1 + $odds / 100 : 1 + 100 / abs($odds);

        return ['sport' => $sport, 'event_id' => $id, 'event' => 'Away ' . $id . ' @ Home ' . $id, 'commence_time' => $utc, 'kind' => $kind, 'subject' => $subject,
            'selection' => $sel, 'bet_type' => 'Prop', 'line' => null, 'odds' => $odds, 'book' => 'DraftKings', 'book_key' => 'draftkings', 'model_prob' => $p, 'market_prob' => 0.5,
            'ev_per_dollar' => round($p * $dec - 1, 4), 'why' => '', 'url' => null];
    }

    public function testSlateIsTodayAndParlaysPairCompatibleLegsOnly(): void
    {
        $t1 = '2025-12-07 18:00:00'; // 1 PM ET today
        $t2 = '2025-12-08 01:20:00'; // 8:20 PM ET today
        $tomorrow = '2025-12-09 01:15:00'; // Monday night
        $games = [$this->game('NFL', 'a', $t1), $this->game('NBA', 'b', $t2), $this->game('NFL', 'c', $tomorrow)];
        $legs = [
            $this->leg('NFL', 'a', 'prop', 'player:1', 'RB1 Over 60.5', -110, 0.60, $t1),
            $this->leg('NFL', 'a', 'prop', 'player:1', 'RB1 Over 20.5 rec', -110, 0.58, $t1), // same player: not paired with the first
            $this->leg('NFL', 'a', 'side', 'side:a', 'Home a moneyline', 120, 0.50, $t1),
            $this->leg('NFL', 'a', 'side', 'side:a', 'Home a -2.5', -105, 0.56, $t1),   // moneyline + spread: never paired
            $this->leg('NFL', 'a', 'total', 'total:a', 'Over 44.5', -110, 0.57, $t1),
            $this->leg('NBA', 'b', 'side', 'side:b', 'Home b moneyline', 150, 0.45, $t2),
            $this->leg('NBA', 'b', 'total', 'total:b', 'Under 221.5', -110, 0.40, $t2), // negative EV: dropped
            $this->leg('NFL', 'c', 'prop', 'player:9', 'Next day pick', -110, 0.65, $tomorrow),
        ];

        $r = TodaysSgpService::build($legs, $games, $this->now);
        $this->assertSame('Today', $r['slate_label']);
        $this->assertTrue($r['is_today']);
        $this->assertSame(['NFL' => 1, 'NBA' => 1], $r['counts']);
        $this->assertNotContains('Next day pick', array_column($r['singles'], 'selection'));
        $this->assertNotContains('Under 221.5', array_column($r['singles'], 'selection'));

        foreach ($r['parlays'] as $p) {
            [$a, $b] = $p['legs'];
            $this->assertNotSame($a['subject'], $b['subject']);
            $this->assertFalse($a['kind'] === $b['kind'] && $a['kind'] !== 'prop');
            $this->assertSame($a['event_id'], $b['event_id']);
            $this->assertEqualsWithDelta($a['model_prob'] * $b['model_prob'], $p['hit_prob'], 0.0001);
        }
        // Game a: 2 props x (2 sides + total) + sides x total = 2*3 + 2 = 8 pairs, capped at 4.
        $this->assertCount(TodaysSgpService::MAX_PER_GAME, $r['parlays']);
        $evs = array_column($r['parlays'], 'ev_per_dollar');
        $sorted = $evs;
        rsort($sorted);
        $this->assertSame($sorted, $evs);
        $top = $r['parlays'][0];
        $this->assertSame(TodaysSgpService::decimalToAmerican($top['decimal']), $top['odds']);
    }

    public function testLeagueFilterAndNextGameDayWhenTodayIsOver(): void
    {
        $tomorrow = '2025-12-09 01:15:00';
        $games = [$this->game('NFL', 'c', $tomorrow), $this->game('NHL', 'h', '2025-12-07 15:00:00')]; // NHL game already started
        $legs = [$this->leg('NFL', 'c', 'prop', 'player:9', 'Next day pick', -110, 0.65, $tomorrow)];

        $r = TodaysSgpService::build($legs, $games, $this->now);
        $this->assertSame('Tomorrow', $r['slate_label']);
        $this->assertSame('Tuesday, Dec 9', TodaysSgpService::dayLabel('2025-12-09', $this->now));
        $this->assertFalse($r['is_today']);
        $this->assertCount(1, $r['singles']);

        $nhl = TodaysSgpService::build($legs, $games, $this->now, 'NHL');
        $this->assertNull($nhl['slate_day']);
        $this->assertSame([], $nhl['singles']);
    }

    public function testDayLabelsAndOdds(): void
    {
        $this->assertSame('Tomorrow', TodaysSgpService::dayLabel('2025-12-08', $this->now));
        $this->assertSame('2025-12-07', TodaysSgpService::localDay('2025-12-08 03:00:00')); // 10 PM ET
        $this->assertSame(264, TodaysSgpService::decimalToAmerican(3.64));
        $this->assertSame(-125, TodaysSgpService::decimalToAmerican(1.8));
        $groups = TodaysSgpService::groupByDay([['t' => '2025-12-07 18:00:00'], ['t' => '2025-12-07 21:00:00'], ['t' => null]], static fn ($r) => $r['t'], $this->now);
        $this->assertSame(['Today', 'Time to be announced'], array_column($groups, 'label'));
        $this->assertCount(2, $groups[0]['rows']);
    }

    public function testPagesRenderParlaysAndGroupedGames(): void
    {
        $now = time();
        $utc = gmdate('Y-m-d H:i:s', $now + 3600);
        $games = [$this->game('NFL', 'a', $utc)];
        $legs = [
            $this->leg('NFL', 'a', 'prop', 'player:1', 'RB1 Over 60.5 Rush yds', -110, 0.60, $utc),
            $this->leg('NFL', 'a', 'total', 'total:a', 'Over 44.5', -110, 0.57, $utc),
        ];
        $board = TodaysSgpService::build($legs, $games, $now);
        $html = view('App\\Modules\\Sports\\Views\\sgp\\today', ['league' => 'ALL', 'board' => $board, 'counts' => $board['counts']]);
        $this->assertStringContainsString('RB1 Over 60.5 Rush yds', $html);
        $this->assertStringContainsString('Top same-game parlays', $html);
        $this->assertStringContainsString('value="SGP"', $html);
        $this->assertStringContainsString('My-Bets/Todays-SGPs?league=NBA', $html);

        $row = ['name' => 'RB1', 'market_label' => 'Rush yds', 'event' => 'Away a @ Home a', 'discrepancy' => 'Lines differ by 3.0',
            'books' => ['draftkings' => ['line' => 60.5, 'over_odds' => -110, 'under_odds' => -110]],
            'best_over' => ['line' => 60.5, 'over_odds' => -110, 'under_odds' => -110], 'best_over_book' => 'draftkings',
            'best_under' => ['line' => 60.5, 'over_odds' => -110, 'under_odds' => -110], 'best_under_book' => 'draftkings'];
        $odds = view('App\\Modules\\Sports\\Views\\odds\\index', ['games' => [['event' => 'Away a @ Home a', 'event_id' => 'abcdef123456', 'commence_time' => $utc, 'rows' => [$row]]], 'lastFetched' => null]);
        $this->assertStringContainsString('sports-day-heading', $odds);
        $this->assertStringContainsString('1 price gap', $odds);
        $this->assertStringContainsString('Track Over', $odds);
    }

    public function testNflNextGamesRenderAsDayGroupedCards(): void
    {
        $utc = gmdate('Y-m-d H:i:s', time() + 3600);
        $pick = ['player' => ['id' => 7, 'full_name' => 'Test Back', 'team' => 'KC'], 'best' => ['side' => 'over', 'line' => 60.5, 'market' => 'rush_yds', 'odds' => -110, 'model_prob' => 0.6, 'ev_per_dollar' => 0.15]];
        $slate = [['game' => ['event_id' => 'abcdef123456', 'home_team' => 'KC', 'away_team' => 'DEN', 'commence_time' => $utc, 'players' => 4, 'started' => false], 'picks' => [$pick]]];
        $html = view('App\\Modules\\Sports\\Views\\nfl\\index', [
            'tablesReady' => true, 'players' => [['id' => 7, 'full_name' => 'Test Back', 'team' => 'KC', 'position' => 'RB', 'season' => 2025, 'games' => 10, 'rush_avg' => 70, 'rec_avg' => 20, 'pass_avg' => 0, 'provider' => 'nflverse']],
            'teams' => [], 'picks' => [$pick], 'gameSlate' => $slate, 'activePos' => 'ALL', 'disclaimer' => '',
        ]);
        $this->assertStringContainsString('sports-game-card', $html);
        $this->assertStringContainsString('DEN', $html);
        $this->assertStringContainsString('All 4 players in this game', $html);
        $this->assertStringContainsString('1 pick', $html);
        $this->assertStringContainsString('My-Bets/Todays-SGPs?league=NFL', $html);
    }
    public function testParlaysRejectDifferentOrUnknownBooksAndSinglesKeepBestPrice(): void
    {
        $utc = '2025-12-07 18:00:00';
        $games = [$this->game('NFL', 'a', $utc)];
        $side = $this->leg('NFL', 'a', 'side', 'side:a', 'Side A', 120, 0.60, $utc);
        $total = $this->leg('NFL', 'a', 'total', 'total:a', 'Total A', 110, 0.60, $utc);
        $total['book'] = 'FanDuel';
        $total['book_key'] = 'fanduel';
        $this->assertSame([], TodaysSgpService::build([$side, $total], $games, $this->now)['parlays']);
        $unknown = $total;
        $unknown['book_key'] = '';
        $this->assertSame([], TodaysSgpService::build([$side, $unknown], $games, $this->now)['parlays']);

        $sameBookTotal = $total;
        $sameBookTotal['book'] = 'DraftKings';
        $sameBookTotal['book_key'] = 'draftkings';
        $sameBookTotal['odds'] = 100;
        $sameBookTotal['ev_per_dollar'] = 0.20;

        $board = TodaysSgpService::build([$side, $total, $sameBookTotal], $games, $this->now);
        $this->assertCount(1, $board['parlays']);
        $this->assertSame(['draftkings', 'draftkings'], array_column($board['parlays'][0]['legs'], 'book_key'));
        $this->assertCount(2, $board['singles']);
        $this->assertSame('FanDuel', array_column($board['singles'], null, 'selection')['Total A']['book']);
    }

    public function testPropLegUsesSelectedQuoteNotPlayerLevelBook(): void
    {
        helper('url');
        $utc = '2025-12-07 18:00:00';
        $pick = [
            'event_id' => 'a', 'player' => ['id' => 1, 'full_name' => 'Test Player'],
            'away_team' => 'Away a', 'home_team' => 'Home a', 'commence_time' => $utc,
            'bookmaker' => 'draftkings',
            'best' => ['market' => 'rush_yds', 'side' => 'over', 'line' => 68.5,
                'odds' => 120, 'model_prob' => 0.60, 'market_prob' => 0.45,
                'ev_per_dollar' => 0.32, 'bookmaker' => 'fanduel'],
        ];
        $prop = TodaysSgpService::fromPropPick($pick);
        $this->assertNotNull($prop);
        $this->assertSame('fanduel', $prop['book_key']);
        $this->assertSame('FanDuel', $prop['book']);
        $game = $this->game('NFL', 'a', $utc);
        $side = $this->leg('NFL', 'a', 'side', 'side:a', 'Side A', 120, 0.60, $utc);
        $this->assertSame([], TodaysSgpService::build([$prop, $side], [$game], $this->now)['parlays']);
        $side['book_key'] = 'fanduel';
        $side['book'] = 'FanDuel';
        $this->assertCount(1, TodaysSgpService::build([$prop, $side], [$game], $this->now)['parlays']);
        unset($pick['best']['bookmaker']);
        $this->assertNull(TodaysSgpService::fromPropPick($pick));
    }

}
