<?php

declare(strict_types=1);

namespace App\Services;

use Config\Services;

/**
 * Latest prices for the market snapshot table (2026-12-04 completeness audit).
 *
 * The old refresh called Yahoo's v7 quote endpoint, which now needs a session
 * crumb and returns nothing, and it wrote rows with a null price. This uses
 * Yahoo's v8 chart endpoint (no key) and falls back to Finnhub's quote
 * endpoint when FINNHUB_API_KEY is set. Rows are only written for real prices.
 */
final class MarketQuoteService
{
    /** App symbol => Yahoo symbol, for the ones that differ. */
    private const YAHOO_ALIASES = [
        'BTC' => 'BTC-USD',
        'ETH' => 'ETH-USD',
        'SOL' => 'SOL-USD',
        'VIX' => '^VIX',
        'DXY' => 'DX-Y.NYB',
        'SPX' => '^GSPC',
        'NDX' => '^NDX',
        'DJI' => '^DJI',
    ];

    /** Always refreshed: the research report's market board. */
    public const BASE_SYMBOLS = ['SPY', 'QQQ', 'DXY', 'VIX', 'BTC', 'ETH'];

    /** Only plain ticker shapes go into a URL. */
    public static function isValidSymbol(string $symbol): bool
    {
        return (bool) preg_match('/^[A-Z][A-Z0-9.\-]{0,11}$/', $symbol);
    }

    /**
     * @param list<string> $extra
     *
     * @return list<string> upper-case, de-duplicated, valid, at most $max
     */
    public static function symbolList(array $extra, int $max = 60): array
    {
        $out = [];
        foreach (array_merge(self::BASE_SYMBOLS, $extra) as $s) {
            $s = strtoupper(trim((string) $s));
            if ($s !== '' && self::isValidSymbol($s)) {
                $out[$s] = true;
            }
        }

        return array_slice(array_keys($out), 0, max(1, $max));
    }

    public static function yahooSymbol(string $symbol): string
    {
        return self::YAHOO_ALIASES[$symbol] ?? $symbol;
    }

    /** Price from a Yahoo v8 chart response, or null. */
    public static function parseYahooChart(?array $json): ?float
    {
        $price = $json['chart']['result'][0]['meta']['regularMarketPrice'] ?? null;

        return self::positive($price);
    }

    /** Price from a Finnhub /quote response ("c" = current), or null. */
    public static function parseFinnhubQuote(?array $json): ?float
    {
        return self::positive($json['c'] ?? null);
    }

    /**
     * @return array{price: float, source: string}|null
     */
    public function fetch(string $symbol): ?array
    {
        if (! self::isValidSymbol($symbol)) {
            return null;
        }
        $client = Services::curlrequest(['timeout' => 10, 'http_errors' => false], null, null, false);
        $headers = ['User-Agent' => 'Mozilla/5.0 (compatible; MyMIWallet/1.0)', 'Accept' => 'application/json'];

        try {
            $resp = $client->get('https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode(self::yahooSymbol($symbol)), [
                'headers' => $headers,
                'query'   => ['range' => '1d', 'interval' => '1d'],
            ]);
            if ($resp->getStatusCode() === 200) {
                $price = self::parseYahooChart(json_decode((string) $resp->getBody(), true));
                if ($price !== null) {
                    return ['price' => $price, 'source' => 'yahoo_chart'];
                }
            }
        } catch (\Throwable) {
            // fall through to the keyed provider
        }

        $key = trim((string) (env('FINNHUB_API_KEY') ?: ''));
        if ($key === '' || isset(self::YAHOO_ALIASES[$symbol])) {
            return null;
        }
        try {
            $resp = $client->get('https://finnhub.io/api/v1/quote', [
                'headers' => $headers + ['X-Finnhub-Token' => $key],
                'query'   => ['symbol' => $symbol],
            ]);
            if ($resp->getStatusCode() === 200) {
                $price = self::parseFinnhubQuote(json_decode((string) $resp->getBody(), true));
                if ($price !== null) {
                    return ['price' => $price, 'source' => 'finnhub'];
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private static function positive(mixed $v): ?float
    {
        if (! is_numeric($v)) {
            return null;
        }
        $f = (float) $v;

        return is_finite($f) && $f > 0 ? $f : null;
    }

    /**
     * One bf_market_snapshots row, limited to the columns the table has.
     *
     * @param list<string>                      $columns Column names of bf_market_snapshots.
     * @param array{price: float, source: string} $quote
     *
     * @return array<string, mixed>
     */
    public static function snapshotRow(array $columns, string $symbol, array $quote, string $now): array
    {
        $row = [
            'symbol'     => $symbol,
            'price'      => $quote['price'],
            'source'     => $quote['source'],
            'created_at' => $now,
        ];

        return array_intersect_key($row, array_flip($columns));
    }
}
