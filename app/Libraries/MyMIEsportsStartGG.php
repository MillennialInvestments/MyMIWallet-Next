<?php
namespace App\Libraries;

class MyMIEsportsStartGG
{
    public function verifySignature(array $headers, string $payload): bool
    {
        $secret = env('ESPORTS_WEBHOOK_SECRET', '');
        if ($secret === '') {
            return false;
        }

        $header = $headers['X-Startgg-Signature']
            ?? $headers['x-startgg-signature']
            ?? $headers['X-Hub-Signature-256']
            ?? $headers['x-hub-signature-256']
            ?? null;

        if (! is_string($header)) {
            return false;
        }

        $provided = preg_replace('/^sha256=/i', '', trim($header));
        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $provided);
    }

    public function parseEventPayload(string $payload): array
    {
        $decoded = json_decode($payload, true);
        if (! is_array($decoded)) {
            return [];
        }

        $eventId = $decoded['event_id']
            ?? ($decoded['event']['id'] ?? null)
            ?? ($decoded['data']['event']['id'] ?? null);

        $rawStatus = $decoded['status']
            ?? ($decoded['event']['status'] ?? null)
            ?? ($decoded['data']['event']['state'] ?? null);

        $status = self::normalizeStatus($rawStatus);

        $winners = $decoded['winners'] ?? [];
        if (empty($winners) && isset($decoded['data']['event']['standings']['nodes'])) {
            $winners = $decoded['data']['event']['standings']['nodes'];
        }

        $title = $decoded['title']
            ?? ($decoded['event']['name'] ?? null)
            ?? ($decoded['data']['event']['name'] ?? null);
        $gameTitle = $decoded['game_title']
            ?? ($decoded['event']['videogame']['name'] ?? null)
            ?? ($decoded['data']['event']['videogame']['name'] ?? null)
            ?? 'Esports';
        $startsAt = $decoded['starts_at']
            ?? ($decoded['event']['startAt'] ?? null)
            ?? ($decoded['data']['event']['startAt'] ?? null);

        return [
            'event_id'   => $eventId !== null ? (string) $eventId : null,
            'title'      => is_string($title) ? trim($title) : null,
            'game_title' => is_string($gameTitle) ? trim($gameTitle) : 'Esports',
            'starts_at'  => $startsAt,
            'status'     => $status,
            'disputed'   => (bool) ($decoded['disputed'] ?? ($decoded['event']['disputed'] ?? false)),
            'verified'   => (bool) ($decoded['official_verified'] ?? ($decoded['verified'] ?? true)),
            'winners'    => is_array($winners) ? $winners : [],
            'raw'        => $decoded,
        ];
    }

    public static function normalizeStatus(mixed $rawStatus): string
    {
        if (! is_string($rawStatus) || trim($rawStatus) === '') {
            return 'unknown';
        }

        return match (strtoupper(trim($rawStatus))) {
            'CREATED', 'PENDING', 'UPCOMING', 'OPEN', 'REGISTRATION_OPEN' => 'created',
            'ACTIVE', 'LIVE', 'IN_PROGRESS', 'STARTED'                   => 'active',
            'COMPLETED', 'FINISHED', 'FINAL', 'SETTLED'                  => 'completed',
            'CANCELLED', 'CANCELED', 'VOID'                              => 'cancelled',
            'DISPUTED', 'PROTESTED'                                      => 'disputed',
            default                                                      => 'unknown',
        };
    }

    /**
     * Fail-closed verification of official match outcomes.
     *
     * @return array{verified:bool, outcome:?string, winner_user_id:?int, reason:string}
     */
    public function verifyOfficialResult(array $normalized): array
    {
        if (empty($normalized['event_id'])) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'missing_event_id'];
        }

        $status = (string) ($normalized['status'] ?? 'unknown');
        if ($status !== 'completed') {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'event_not_completed:' . $status];
        }

        if (! empty($normalized['disputed'])) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'event_disputed'];
        }

        if (array_key_exists('verified', $normalized) && $normalized['verified'] === false) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'result_unverified'];
        }

        $winners = $this->getWinners($normalized);
        if ($winners === []) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'missing_winners'];
        }

        $topPlacement = array_values(array_filter(
            $winners,
            static fn (array $w): bool => (int) ($w['placement'] ?? 1) === 1
        ));

        if (count($topPlacement) !== 1) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'ambiguous_top_placement'];
        }

        $winnerId = (int) ($topPlacement[0]['user_id'] ?? 0);
        if ($winnerId <= 0) {
            return ['verified' => false, 'outcome' => null, 'winner_user_id' => null, 'reason' => 'invalid_winner_id'];
        }

        return [
            'verified'       => true,
            'outcome'        => 'YES',
            'winner_user_id' => $winnerId,
            'reason'         => 'official_result_verified',
        ];
    }

    public function getWinners(array $payload): array
    {
        $winners = [];

        if (isset($payload['winners']) && is_array($payload['winners'])) {
            $candidates = $payload['winners'];
        } elseif (isset($payload['standings']['nodes']) && is_array($payload['standings']['nodes'])) {
            $candidates = $payload['standings']['nodes'];
        } elseif (isset($payload['raw']['data']['event']['standings']['nodes'])) {
            $candidates = $payload['raw']['data']['event']['standings']['nodes'];
        } else {
            $candidates = [];
        }

        foreach ($candidates as $node) {
            if (! is_array($node)) {
                continue;
            }

            $userId = $node['user_id']
                ?? $node['entrant']['id']
                ?? $node['player']['id']
                ?? null;

            $amount = $node['amount_cents']
                ?? $node['prize']['value'] ?? 0;

            $currency = $node['currency']
                ?? $node['prize']['currency'] ?? 'MyMIGold';

            if ($userId === null) {
                continue;
            }

            $winners[] = [
                'user_id'      => (int) $userId,
                'amount_cents' => (int) $amount,
                'currency'     => $currency,
                'placement'    => $node['placement'] ?? $node['standing'] ?? null,
            ];
        }

        return $winners;
    }
}