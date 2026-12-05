<?php

declare(strict_types=1);

namespace App\Services\Solana;

/**
 * Proves a user controls a Solana address: the wallet signs a one-time message
 * (Phantom/Solflare signMessage) and we check the ed25519 signature with libsodium.
 * No keys or funds are touched.
 */
final class WalletOwnershipVerifier
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public const CHALLENGE_TTL = 600;

    public static function challenge(int $userId, ?int $now = null): array
    {
        $now ??= time();

        return [
            'message' => "MyMI Wallet ownership check\nUser: {$userId}\nNonce: " . bin2hex(random_bytes(16))
                . "\nIssued: " . gmdate('Y-m-d\TH:i:s\Z', $now),
            'expires' => $now + self::CHALLENGE_TTL,
        ];
    }

    /** Decodes base58 (Bitcoin alphabet); null on any invalid character. */
    public static function base58Decode(string $input): ?string
    {
        $input = trim($input);
        if ($input === '' || strspn($input, self::ALPHABET) !== strlen($input)) {
            return null;
        }

        $bytes = [0];
        foreach (str_split($input) as $char) {
            $carry = strpos(self::ALPHABET, $char);
            foreach ($bytes as $i => $byte) {
                $carry += $byte * 58;
                $bytes[$i] = $carry & 0xff;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xff;
                $carry >>= 8;
            }
        }

        $leadingZeros = strspn($input, '1');
        $out = str_repeat("\0", $leadingZeros);
        $trimmed = array_reverse($bytes);
        while ($trimmed !== [] && $trimmed[0] === 0) {
            array_shift($trimmed);
        }

        return $out . implode('', array_map('chr', $trimmed));
    }

    /** Signature may be base58 (wallet default) or base64 (our signing button). */
    public static function decodeSignature(string $signature): ?string
    {
        $signature = trim($signature);
        $raw = self::base58Decode($signature);
        if ($raw !== null && strlen($raw) === SODIUM_CRYPTO_SIGN_BYTES) {
            return $raw;
        }
        $raw = base64_decode($signature, true);

        return ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_BYTES) ? $raw : null;
    }

    public static function verify(string $address, string $signature, string $message): bool
    {
        $key = self::base58Decode($address);
        $sig = self::decodeSignature($signature);
        if ($key === null || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $sig === null || $message === '') {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($sig, $message, $key);
        } catch (\SodiumException) {
            return false;
        }
    }
}
