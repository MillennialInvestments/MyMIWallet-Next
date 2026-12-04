<?php

declare(strict_types=1);

namespace App\Modules\Sports\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Line shopping and cross-book edges built only from real sportsbook lines
 * already stored by PropLinesService (The Odds API: DraftKings and FanDuel,
 * NFL running back yardage props). Nothing here is invented: when no lines
 * are stored, the board and the edge list are empty.
 */
final class LineShoppingService
{
    public const BOOK_NAMES = ['draftkings' => 'DraftKings', 'fanduel' => 'FanDuel', 'betmgm' => 'BetMGM', 'williamhill_us' => 'Caesars', 'caesars' => 'Caesars'];

    /** Minimum expected value (percent) for a "better than consensus" price. */
    public const MIN_VALUE_EV = 2.0;

    public function __construct(private readonly BaseConnection $db)
    {
    }

    public static function decimal(int $american): float
    {
        return $american > 0 ? 1 + $american / 100 : 1 + 100 / max(1, abs($american));
    }

    public static function fmtOdds(?int $a): string
    {
        return $a === null ? '—' : ($a > 0 ? '+' . $a : (string) $a);
    }

    public static function bookName(string $key): string
    {
        return self::BOOK_NAMES[strtolower($key)] ?? ucfirst($key);
    }

    /**
     * One row per player prop on a game that has not started yet.
     *
     * @return list<array<string,mixed>>
     */
    public function board(?string $eventId = null): array
    {
        $out = [];
        foreach ($this->groups($eventId) as $g) {
            $books = $g['books'];
            $lines = array_column($books, 'line');
            sort($lines);
            $consensus = $lines[intdiv(count($lines), 2)];

            [$overKey, $over] = self::bestSide($books, 'over');
            [$underKey, $under] = self::bestSide($books, 'under');

            $discrepancy = null;
            if ($over !== null && $under !== null && $under['line'] - $over['line'] >= 1.0) {
                $discrepancy = sprintf('%.1f-yard line gap (%s %.1f vs %s %.1f)', $under['line'] - $over['line'], self::bookName($overKey), $over['line'], self::bookName($underKey), $under['line']);
            } elseif (count($books) > 1 && max($lines) === min($lines)) {
                $o = array_filter(array_column($books, 'over_odds'), 'is_int');
                if (count($o) > 1 && (max($o) - min($o)) >= 10) {
                    $discrepancy = sprintf('Over price differs by %d cents', max($o) - min($o));
                }
            }

            $out[] = [
                'name'            => $g['player_name'],
                'event'           => $g['away_team'] . ' @ ' . $g['home_team'],
                'event_id'        => $g['event_id'],
                'commence_time'   => $g['commence_time'],
                'market'          => $g['market'],
                'market_label'    => GoldilocksEngine::marketLabel($g['market']),
                'consensus_line'  => $consensus,
                'books'           => $books,
                'best_over_book'  => $overKey,
                'best_over'       => $over,
                'best_under_book' => $underKey,
                'best_under'      => $under,
                'discrepancy'     => $discrepancy,
                'fetched_at'      => $g['fetched_at'],
            ];
        }
        usort($out, static fn ($a, $b) => [$a['commence_time'], $a['event'], $a['name']] <=> [$b['commence_time'], $b['event'], $b['name']]);

        return $out;
    }

    /**
     * Cross-book edges, best first:
     *  arbitrage  over at one book + under at another, same line, combined price under 100%
     *  middle     over line at one book is at least a yard below the under line at another
     *  value      a price better than the books' average no-vig fair price
     *
     * @return list<array<string,mixed>>
     */
    public function edges(): array
    {
        $out = [];
        foreach ($this->groups() as $g) {
            $books = $g['books'];
            $label = GoldilocksEngine::marketLabel($g['market']);
            $event = $g['away_team'] . ' @ ' . $g['home_team'];
            $base = ['sport' => 'NFL', 'player' => $g['player_name'], 'event' => $event, 'market_label' => $label, 'commence_time' => $g['commence_time'], 'fetched_at' => $g['fetched_at']];

            // Arbitrage and middles need two different books.
            foreach ($books as $ka => $a) {
                foreach ($books as $kb => $b) {
                    if ($ka === $kb || $a['over_odds'] === null || $b['under_odds'] === null) {
                        continue;
                    }
                    if (abs($a['line'] - $b['line']) < 1e-9) {
                        $sum = 1 / self::decimal($a['over_odds']) + 1 / self::decimal($b['under_odds']);
                        if ($sum < 1.0) {
                            $out[] = $base + [
                                'type'      => 'arbitrage',
                                'metric'    => round((1 / $sum - 1) * 100, 2),
                                'metric_label' => 'Locked return',
                                'legs'      => [
                                    sprintf('Over %.1f %s at %s', $a['line'], self::fmtOdds($a['over_odds']), self::bookName($ka)),
                                    sprintf('Under %.1f %s at %s', $b['line'], self::fmtOdds($b['under_odds']), self::bookName($kb)),
                                ],
                                'rationale' => sprintf('Staking %.0f%% on the over and %.0f%% on the under returns the same amount either way, if both books still offer these prices.', 100 / self::decimal($a['over_odds']) / $sum, 100 / self::decimal($b['under_odds']) / $sum),
                            ];
                        }
                    } elseif ($b['line'] - $a['line'] >= 1.0) {
                        $out[] = $base + [
                            'type'      => 'middle',
                            'metric'    => round($b['line'] - $a['line'], 1),
                            'metric_label' => 'Yards of middle',
                            'legs'      => [
                                sprintf('Over %.1f %s at %s', $a['line'], self::fmtOdds($a['over_odds']), self::bookName($ka)),
                                sprintf('Under %.1f %s at %s', $b['line'], self::fmtOdds($b['under_odds']), self::bookName($kb)),
                            ],
                            'rationale' => sprintf('If %s finishes between %.1f and %.1f yards, both sides win. Outside that range one side loses, so this is not risk-free.', $g['player_name'], $a['line'], $b['line']),
                        ];
                    }
                }
            }

            // Value against the books' average fair price, at the most common line.
            $lineCounts = array_count_values(array_map(static fn ($b) => (string) $b['line'], $books));
            arsort($lineCounts);
            $line = (float) array_key_first($lineCounts);
            $fair = [];
            foreach ($books as $b) {
                if (abs($b['line'] - $line) < 1e-9 && $b['over_odds'] !== null && $b['under_odds'] !== null) {
                    $io = 1 / self::decimal($b['over_odds']);
                    $iu = 1 / self::decimal($b['under_odds']);
                    $fair[] = $io / ($io + $iu);
                }
            }
            if (count($fair) < 2) {
                continue; // one book alone cannot show a better-than-market price
            }
            $pOver = array_sum($fair) / count($fair);
            foreach ($books as $k => $b) {
                if (abs($b['line'] - $line) >= 1e-9) {
                    continue;
                }
                foreach (['over' => $pOver, 'under' => 1 - $pOver] as $side => $p) {
                    $odds = $b[$side . '_odds'];
                    if ($odds === null) {
                        continue;
                    }
                    $ev = ($p * self::decimal($odds) - 1) * 100;
                    if ($ev >= self::MIN_VALUE_EV) {
                        $out[] = $base + [
                            'type'         => 'value',
                            'metric'       => round($ev, 1),
                            'metric_label' => 'Expected value',
                            'legs'         => [sprintf('%s %.1f %s at %s', ucfirst($side), $line, self::fmtOdds($odds), self::bookName($k))],
                            'track_book'   => self::bookName($k),
                            'track_odds'   => $odds,
                            'track_line'   => $line,
                            'track_side'   => ucfirst($side),
                            'rationale'    => sprintf('The books together price %s at %.1f%% (vig removed). At %s this price is worth about %+.1f%% per bet over time.', $side, $p * 100, self::fmtOdds($odds), $ev),
                        ];
                    }
                }
            }
        }

        $rank = ['arbitrage' => 0, 'value' => 1, 'middle' => 2];
        usort($out, static fn ($a, $b) => [$rank[$a['type']], -$a['metric']] <=> [$rank[$b['type']], -$b['metric']]);

        return $out;
    }

    /** Latest time any stored line was fetched ("Y-m-d H:i"), or null. */
    public function lastFetched(): ?string
    {
        if (! $this->db->tableExists(PropLinesService::TABLE, false)) {
            return null;
        }
        $row = $this->db->table(PropLinesService::TABLE)->selectMax('fetched_at', 'last')->get()->getRowArray();

        return ! empty($row['last']) ? substr((string) $row['last'], 0, 16) : null;
    }

    /** @return array{0:?string,1:?array} best book key and its row for one side */
    private static function bestSide(array $books, string $side): array
    {
        $bestKey = null;
        $best = null;
        foreach ($books as $k => $b) {
            if ($b[$side . '_odds'] === null) {
                continue;
            }
            if ($best === null) {
                [$bestKey, $best] = [$k, $b];
                continue;
            }
            // Over: lower line is better; under: higher line is better; then the better price.
            $lineBetter = $side === 'over' ? $b['line'] < $best['line'] : $b['line'] > $best['line'];
            $sameLine = abs($b['line'] - $best['line']) < 1e-9;
            if ($lineBetter || ($sameLine && self::decimal($b[$side . '_odds']) > self::decimal($best[$side . '_odds']))) {
                [$bestKey, $best] = [$k, $b];
            }
        }

        return [$bestKey, $best];
    }

    /**
     * Stored lines for games not started yet, grouped per event, player and market.
     *
     * @return list<array<string,mixed>>
     */
    private function groups(?string $eventId = null): array
    {
        if (! $this->db->tableExists(PropLinesService::TABLE, false)) {
            return [];
        }
        $q = $this->db->table(PropLinesService::TABLE)
            ->where('commence_time >', gmdate('Y-m-d H:i:s'));
        if ($eventId !== null) {
            $q->where('event_id', $eventId);
        }
        $rows = $q->orderBy('commence_time', 'ASC')
            ->get()->getResultArray();

        $groups = [];
        foreach ($rows as $r) {
            $k = $r['event_id'] . '|' . $r['player_key'] . '|' . $r['market'];
            $groups[$k] ??= [
                'event_id' => (string) $r['event_id'], 'player_name' => $r['player_name'], 'home_team' => $r['home_team'], 'away_team' => $r['away_team'],
                'commence_time' => $r['commence_time'], 'market' => $r['market'], 'fetched_at' => $r['fetched_at'], 'books' => [],
            ];
            $groups[$k]['books'][(string) $r['bookmaker']] = [
                'line'       => (float) $r['line'],
                'over_odds'  => $r['over_odds'] !== null ? (int) $r['over_odds'] : null,
                'under_odds' => $r['under_odds'] !== null ? (int) $r['under_odds'] : null,
            ];
            if ((string) $r['fetched_at'] > (string) $groups[$k]['fetched_at']) {
                $groups[$k]['fetched_at'] = $r['fetched_at'];
            }
        }

        return array_values($groups);
    }
}
