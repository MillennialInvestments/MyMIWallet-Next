<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * The membership sales switch an operator can flip with `php spark memberships:sales on|off`.
 *
 * It is a small JSON file in the shared writable folder, so the switch takes effect on the
 * next request without editing .env or redeploying, and `www-data` can write it. When the
 * file exists it wins over FEATURE_MEMBERSHIP_PURCHASES / FEATURE_MEMBERSHIP_SUBSCRIPTIONS
 * in .env (Config\Features applies it); delete it with `memberships:sales reset` to go back
 * to .env alone. Turning sales on still needs working PayPal keys: checkout stays closed
 * without them (PayPalOrderVerifier::configured()).
 */
final class MembershipSalesSwitch
{
    public function __construct(private ?string $path = null)
    {
    }

    public function path(): string
    {
        return $this->path ?? rtrim(WRITEPATH, '/\\') . '/ops/membership-sales.json';
    }

    /**
     * @return array{purchases: bool, subscriptions: bool, at: string, by: string}|null null when no switch is set
     */
    public function read(): ?array
    {
        $file = $this->path();
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file, false, null, 0, 4096), true);
        if (! is_array($data) || ! is_bool($data['purchases'] ?? null) || ! is_bool($data['subscriptions'] ?? null)) {
            return null;
        }

        return [
            'purchases'     => $data['purchases'],
            // Monthly billing never runs without purchases open.
            'subscriptions' => $data['purchases'] && $data['subscriptions'],
            'at'            => is_string($data['at'] ?? null) ? $data['at'] : '',
            'by'            => is_string($data['by'] ?? null) ? $data['by'] : '',
        ];
    }

    public function write(bool $purchases, bool $subscriptions, string $by): bool
    {
        $file = $this->path();
        $dir = dirname($file);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return false;
        }
        $json = json_encode([
            'purchases'     => $purchases,
            'subscriptions' => $purchases && $subscriptions,
            'at'            => gmdate('Y-m-d\TH:i:s\Z'),
            'by'            => substr(preg_replace('/[^A-Za-z0-9_.@-]/', '', $by) ?? '', 0, 64),
        ], JSON_PRETTY_PRINT) . "\n";
        $tmp = $file . '.tmp-' . getmypid();
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0664);
        if (! @rename($tmp, $file)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    public function clear(): bool
    {
        $file = $this->path();

        return ! is_file($file) || @unlink($file);
    }
}
