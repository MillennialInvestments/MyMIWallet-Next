<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

/**
 * "Today's SGPs": the best two-leg same-game parlays on the next slate of games,
 * plus the best single bets, ranked by expected value per $1, across leagues.
 *
 * Analytics only. Every leg is a pick where our model's chance is above the
 * price, from real sportsbook lines we store: NFL player props
 * (GoldilocksEngine) and moneylines, spreads and totals (GameLinesService).
 * Nothing here places a bet.
 *
 * How a parlay is scored:
 *  - Chance both legs hit = leg A chance x leg B chance. Legs are treated as
 *    independent: we have no measured correlation between them, and we don't
 *    make one up. Pairs that are obviously tied together (a moneyline with a
 *    spread in the same game, two totals, two bets on one player) are skipped.
 *  - Price = leg A decimal odds x leg B decimal odds, what the parlay pays if a
 *    book prices it as two separate bets. Books usually shade same-game parlays
 *    below that, so the page tells people to check the book's own SGP price.
 *  - Expected value per $1 = chance x price - 1.
 */
final class TodaysSgpService
{
    /** Schedules and the "today" cut-off follow US Eastern time, like the kickoff labels. */
    public const TZ = 'America/New_York';

    /** League filters. "lines" says which bets we have prices for. */
    public const LEAGUES = [
        'NFL'   => ['label' => 'NFL', 'lines' => 'Player props, moneyline, spread, total'],
        'NBA'   => ['label' => 'NBA', 'lines' => 'Moneyline, spread, total'],
        'NHL'   => ['label' => 'NHL', 'lines' => 'Moneyline, total'],
        'NCAAB' => ['label' => 'College basketball', 'lines' => 'Moneyline, spread, total'],
        'MLB'   => ['label' => 'MLB', 'lines' => null],
        'SOCCER' => ['label' => 'Soccer', 'lines' => null],
        'NCAAF' => ['label' => 'College football', 'lines' => null],
    ];

    public const MAX_PARLAYS  = 20;
    public const MAX_SINGLES  = 15;
    public const MAX_PER_GAME = 4;

    /**
     * @param list<array> $legs  see leg shape in fromPropPick() / GameLinesService::legs()
     * @param list<array> $games {sport, event_id, home_team, away_team, commence_time}
     * @return array{slate_day:?string, slate_label:string, is_today:bool, games:list<array>, parlays:list<array>, singles:list<array>, counts:array<string,int>}
     */
    public static function build(array $legs, array $games, ?int $now = null, string $league = 'ALL'): array
    {
        $now ??= time();
        $nowUtc = gmdate('Y-m-d H:i:s', $now);
        if ($league !== 'ALL') {
            $games = array_values(array_filter($games, static fn ($g) => $g['sport'] === $league));
            $legs = array_values(array_filter($legs, static fn ($l) => $l['sport'] === $league));
        }
        usort($games, static fn ($a, $b) => (string) $a['commence_time'] <=> (string) $b['commence_time']);

        // The slate is the earliest Eastern day that still has a game to start.
        $slateDay = null;
        foreach ($games as $g) {
            if ($g['commence_time'] !== null && $g['commence_time'] > $nowUtc) {
                $slateDay = self::localDay((string) $g['commence_time']);
                break;
            }
        }
        if ($slateDay === null) {
            return ['slate_day' => null, 'slate_label' => 'No upcoming games with lines', 'is_today' => false, 'games' => [], 'parlays' => [], 'singles' => [], 'counts' => []];
        }

        $slateGames = [];
        foreach ($games as $g) {
            if ($g['commence_time'] !== null && $g['commence_time'] > $nowUtc && self::localDay((string) $g['commence_time']) === $slateDay) {
                $slateGames[$g['sport'] . ':' . $g['event_id']] = $g;
            }
        }

        $byGame = [];
        $singles = [];
        foreach ($legs as $leg) {
            $gk = $leg['sport'] . ':' . $leg['event_id'];
            if (! isset($slateGames[$gk]) || $leg['ev_per_dollar'] <= 0) {
                continue;
            }
            $byGame[$gk][] = $leg;
            $singleKey = $gk . ':' . $leg['selection'];
            if (! isset($singles[$singleKey]) || $singles[$singleKey]['odds'] < $leg['odds']) {
                $singles[$singleKey] = $leg;
            }
        }

        $parlays = [];
        foreach ($byGame as $gk => $gl) {
            $inGame = [];
            $n = count($gl);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    if (self::compatible($gl[$i], $gl[$j])) {
                        $inGame[] = self::parlay($gl[$i], $gl[$j]);
                    }
                }
            }
            usort($inGame, static fn ($a, $b) => $b['ev_per_dollar'] <=> $a['ev_per_dollar']);
            array_push($parlays, ...array_slice($inGame, 0, self::MAX_PER_GAME));
        }
        usort($parlays, static fn ($a, $b) => [$b['ev_per_dollar'], $b['hit_prob']] <=> [$a['ev_per_dollar'], $a['hit_prob']]);
        usort($singles, static fn ($a, $b) => $b['ev_per_dollar'] <=> $a['ev_per_dollar']);

        $counts = [];
        foreach ($slateGames as $g) {
            $counts[$g['sport']] = ($counts[$g['sport']] ?? 0) + 1;
        }

        return [
            'slate_day'   => $slateDay,
            'slate_label' => self::dayLabel($slateDay, $now),
            'is_today'    => $slateDay === self::localDay($nowUtc),
            'games'       => array_values($slateGames),
            'parlays'     => array_slice($parlays, 0, self::MAX_PARLAYS),
            'singles'     => array_slice($singles, 0, self::MAX_SINGLES),
            'counts'      => $counts,
        ];
    }

    /**
     * An NFL player-prop pick (SportsPropsService::weeklyPicks row) as a leg, or
     * null when it has no Goldilocks pick.
     *
     * @return array<string,mixed>|null
     */
    public static function fromPropPick(array $pk): ?array
    {
        $b = $pk['best'] ?? null;
        if (! is_array($b) || empty($pk['event_id'])) {
            return null;
        }
        $book = is_string($b['bookmaker'] ?? null) ? strtolower(trim($b['bookmaker'])) : '';
        if ($book === '') {
            return null; // no selected, actually offered quote for this slate
        }
        $label = GoldilocksEngine::marketLabel((string) $b['market']);
        $name = (string) $pk['player']['full_name'];

        return [
            'sport'         => 'NFL',
            'event_id'      => (string) $pk['event_id'],
            'event'         => $pk['away_team'] . ' @ ' . $pk['home_team'],
            'commence_time' => $pk['commence_time'],
            'kind'          => 'prop',
            'subject'       => 'player:' . (int) $pk['player']['id'],
            'selection'     => $name . ' ' . ucfirst((string) $b['side']) . ' ' . number_format((float) $b['line'], 1) . ' ' . $label,
            'bet_type'      => 'Prop',
            'line'          => (float) $b['line'],
            'odds'          => (int) $b['odds'],
            'book'          => LineShoppingService::bookName($book),
            'book_key'      => $book,
            'model_prob'    => (float) $b['model_prob'],
            'market_prob'   => (float) $b['market_prob'],
            'ev_per_dollar' => (float) $b['ev_per_dollar'],
            'why'           => sprintf('Model %.0f%% vs %.0f%% priced in', $b['model_prob'] * 100, $b['market_prob'] * 100),
            'url'           => site_url('MyMISports/NFL/Player/' . (int) $pk['player']['id']),
        ];
    }

    /** Eastern calendar day (Y-m-d) of a UTC timestamp string. */
    public static function localDay(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(self::TZ))->format('Y-m-d');
    }

    /** "Today", "Tomorrow" or "Sunday, Dec 7" for an Eastern day. */
    public static function dayLabel(string $day, ?int $now = null): string
    {
        $tz = new \DateTimeZone(self::TZ);
        $today = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone($tz)->format('Y-m-d');

        if ($day === $today) {
            return 'Today';
        }
        if ($day === (new \DateTimeImmutable($today, $tz))->modify('+1 day')->format('Y-m-d')) {
            return 'Tomorrow';
        }

        return (new \DateTimeImmutable($day, $tz))->format('l, M j');
    }

    /**
     * Groups rows by their Eastern day, keeping their order.
     *
     * @param list<array> $rows
     * @return list<array{day:string, label:string, rows:list<array>}>
     */
    public static function groupByDay(array $rows, callable $utcOf, ?int $now = null): array
    {
        $out = [];
        foreach ($rows as $r) {
            $utc = $utcOf($r);
            $day = is_string($utc) && $utc !== '' ? self::localDay($utc) : 'tba';
            $out[$day] ??= ['day' => $day, 'label' => $day === 'tba' ? 'Time to be announced' : self::dayLabel($day, $now), 'rows' => []];
            $out[$day]['rows'][] = $r;
        }

        return array_values($out);
    }

    public static function decimalToAmerican(float $decimal): int
    {
        if ($decimal <= 1.0) {
            return -10000;
        }

        return $decimal >= 2.0 ? (int) round(($decimal - 1) * 100) : (int) round(-100 / ($decimal - 1));
    }

    /** Two legs that clearly move together (or are the same bet) are not paired. */
    private static function compatible(array $a, array $b): bool
    {
        $bookA = $a['book_key'] ?? '';
        $bookB = $b['book_key'] ?? '';
        if ($bookA === '' || $bookB === '' || $bookA !== $bookB) {
            return false; // never combine quotes from unknown or different books
        }

        if ($a['subject'] === $b['subject']) {
            return false; // two bets on one player, or one team's moneyline + spread
        }

        return ! ($a['kind'] === $b['kind'] && in_array($a['kind'], ['side', 'total'], true));
    }

    /** @return array<string,mixed> */
    private static function parlay(array $a, array $b): array
    {
        $prob = $a['model_prob'] * $b['model_prob'];
        $decimal = LineShoppingService::decimal($a['odds']) * LineShoppingService::decimal($b['odds']);

        return [
            'sport'         => $a['sport'],
            'event_id'      => $a['event_id'],
            'event'         => $a['event'],
            'commence_time' => $a['commence_time'],
            'legs'          => [$a, $b],
            'hit_prob'      => round($prob, 4),
            'decimal'       => round($decimal, 3),
            'odds'          => self::decimalToAmerican($decimal),
            'ev_per_dollar' => round($prob * $decimal - 1, 4),
        ];
    }
}
