<?php

declare(strict_types=1);

namespace Tests\Unit\Solana;

use App\Services\Solana\WalletOwnershipVerifier;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class WalletOwnershipVerifierTest extends CIUnitTestCase
{
    private static function base58Encode(string $bin): string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $digits = [0];
        foreach (str_split($bin) as $ch) {
            $carry = ord($ch);
            foreach ($digits as $i => $d) {
                $carry += $d << 8;
                $digits[$i] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }
        $out = '';
        foreach (array_reverse($digits) as $d) {
            $out .= $alphabet[$d];
        }
        $out = ltrim($out, '1');

        return str_repeat('1', strspn($bin, "\0")) . $out;
    }

    /** @return array{string, string} [address, secretKey] */
    private static function wallet(): array
    {
        $kp = sodium_crypto_sign_keypair();

        return [self::base58Encode(sodium_crypto_sign_publickey($kp)), sodium_crypto_sign_secretkey($kp)];
    }

    public function testBase58RoundTrip(): void
    {
        $bin = "\0\0" . random_bytes(30);
        $this->assertSame($bin, WalletOwnershipVerifier::base58Decode(self::base58Encode($bin)));
        $this->assertNull(WalletOwnershipVerifier::base58Decode('0OIl'));
    }

    public function testValidSignatureInBase58AndBase64(): void
    {
        [$address, $secret] = self::wallet();
        $message = WalletOwnershipVerifier::challenge(42)['message'];
        $sig = sodium_crypto_sign_detached($message, $secret);

        $this->assertTrue(WalletOwnershipVerifier::verify($address, self::base58Encode($sig), $message));
        $this->assertTrue(WalletOwnershipVerifier::verify($address, base64_encode($sig), $message));
    }

    public function testRejectsWrongKeyMessageOrGarbage(): void
    {
        [$address, $secret] = self::wallet();
        [$otherAddress] = self::wallet();
        $message = WalletOwnershipVerifier::challenge(42)['message'];
        $sig = base64_encode(sodium_crypto_sign_detached($message, $secret));

        $this->assertFalse(WalletOwnershipVerifier::verify($otherAddress, $sig, $message));
        $this->assertFalse(WalletOwnershipVerifier::verify($address, $sig, $message . 'x'));
        $this->assertFalse(WalletOwnershipVerifier::verify($address, 'not-a-signature', $message));
        $this->assertFalse(WalletOwnershipVerifier::verify('bad', $sig, $message));
        $this->assertFalse(WalletOwnershipVerifier::verify($address, $sig, ''));
    }

    public function testChallengeIsUniqueAndExpires(): void
    {
        $a = WalletOwnershipVerifier::challenge(7, 1000);
        $b = WalletOwnershipVerifier::challenge(7, 1000);
        $this->assertNotSame($a['message'], $b['message']);
        $this->assertStringContainsString('User: 7', $a['message']);
        $this->assertSame(1000 + WalletOwnershipVerifier::CHALLENGE_TTL, $a['expires']);
    }

    public function testSolanaModelStubNoLongerAcceptsEverything(): void
    {
        $src = (string) file_get_contents(APPPATH . 'Models/SolanaModel.php');
        $this->assertStringContainsString('WalletOwnershipVerifier::verify', $src);
    }
}
