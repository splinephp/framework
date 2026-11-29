<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Security\TwoFactor;

use OTPHP\TOTP;
use Spline\Framework\Security\TwoFactor\TwoFactorException;
use Spline\Framework\Security\TwoFactor\TwoFactorSecret;
use Spline\Framework\Tests\App\Entity\User;
use Spline\Framework\Tests\Case\AppTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Unit coverage for the TOTP hardening in TotpService: the replay guard and the
 * time-based lockout. Both are time-sensitive, so the service's injected clock
 * is frozen with the ClockSensitiveTrait to make step accounting deterministic.
 */
class TotpServiceTest extends AppTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refreshDatabase();
        $this->loadFixtures();
    }

    /**
     * Enabling an already-enabled secret would silently regenerate the
     * backup codes the user saved. Refuse it, as generateSecret() does.
     */
    public function testEnableTwoFactorRefusesAnAlreadyEnabledSecret(): void
    {
        self::mockTime('2024-01-01 00:00:00');

        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());
        $this->assertTrue($service->enableTwoFactor($secret, $this->codeFor($secret)));
        $backupCodes = $secret->getBackupCodes();

        self::mockTime('2024-01-01 00:01:00');

        try {
            $service->enableTwoFactor($secret, $this->codeFor($secret));
            $this->fail('Expected a TwoFactorException.');
        } catch (TwoFactorException) {
            $this->assertSame($backupCodes, $secret->getBackupCodes(), 'backup codes untouched');
        }
    }

    public function testVerifyCodeRejectsAReplayedStep(): void
    {
        self::mockTime('2024-01-01 00:00:00');

        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());
        $code = $this->codeFor($secret);

        // First presentation of the code is accepted.
        $this->assertTrue($service->verifyCode($secret, $code));

        // Replaying the same code within its window is rejected — and must not
        // count as a brute-force failure, so a benign double-submit can't push
        // the user toward a lockout.
        $this->assertFalse($service->verifyCode($secret, $code));
        $this->assertSame(0, $secret->getFailedAttempts());
    }

    public function testVerifyCodeLocksOutAfterTooManyFailures(): void
    {
        self::mockTime('2024-01-01 00:00:00');

        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());

        // Five wrong codes trip the lockout.
        for ($i = 0; $i < 5; ++$i) {
            $this->assertFalse($service->verifyCode($secret, '000000'));
        }

        $this->assertSame(5, $secret->getFailedAttempts());
        $this->assertNotNull($secret->getLockedUntil());

        // While locked, any further attempt throws regardless of correctness.
        $this->expectException(TwoFactorException::class);
        $service->verifyCode($secret, '000000');
    }

    public function testLockoutClearsAfterItsWindowElapses(): void
    {
        $clock = self::mockTime('2024-01-01 00:00:00');

        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());

        for ($i = 0; $i < 5; ++$i) {
            $service->verifyCode($secret, '000000');
        }
        $this->assertNotNull($secret->getLockedUntil());

        // Advance past the 15-minute lockout window. The next attempt clears the
        // expired lockout and a fresh, valid code succeeds.
        $clock->sleep(900);

        $this->assertTrue($service->verifyCode($secret, $this->codeFor($secret)));
        $this->assertNull($secret->getLockedUntil());
        $this->assertSame(0, $secret->getFailedAttempts());
    }

    public function testInvalidBackupCodeCountsTowardLockout(): void
    {
        self::mockTime('2024-01-01 00:00:00');

        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());

        // Wrong backup codes are brute-forceable too, so they share the lockout.
        for ($i = 0; $i < 5; ++$i) {
            $this->assertFalse($service->verifyBackupCode($secret, 'not-a-real-code'));
        }
        $this->assertNotNull($secret->getLockedUntil());

        $this->expectException(TwoFactorException::class);
        $service->verifyBackupCode($secret, 'not-a-real-code');
    }

    /**
     * otphp's own default is 64 bytes, which yields a 103-character secret:
     * dense enough to hurt QR scanning and miserable to type by hand, with no
     * strength gained (HMAC-SHA1 folds anything over its block size back down).
     * The service overrides that, so pin the size the RFC recommends.
     */
    public function testGeneratedSecretIsOneHundredAndSixtyBits(): void
    {
        $secret = $this->app()->totpService()->generateSecret($this->fixtureUser());

        // 20 bytes of base32 is 32 characters, unpadded.
        $this->assertSame(32, strlen($secret->getSecret()));
    }

    /**
     * endroid/qr-code is a suggested package, not a pinned one, so the QR code
     * a user scans is checked against whatever version resolves.
     */
    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('gd')]
    public function testQrCodeIsAPngDataUriOfTheProvisioningUri(): void
    {
        $service = $this->app()->totpService();
        $secret = $service->generateSecret($this->fixtureUser());

        $qr = $service->generateQrCode($secret);

        $this->assertStringStartsWith('data:image/png;base64,', $qr);
        $png = base64_decode(substr($qr, \strlen('data:image/png;base64,')), true);
        $this->assertNotFalse($png);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8), 'a PNG image');
        $this->assertSame([300 + 2 * 10, 300 + 2 * 10], \array_slice(getimagesizefromstring($png) ?: [], 0, 2), '300px plus a 10px margin on each side');
    }

    /**
     * A currently-valid TOTP code for the secret, computed against the frozen
     * clock (MockClock leaves PHP's native time() untouched).
     */
    private function codeFor(TwoFactorSecret $secret): string
    {
        $now = Clock::get()->now()->getTimestamp();

        $secretValue = $secret->getSecret();

        if ('' === $secretValue) {
            self::fail('TOTP secret must not be empty');
        }

        return TOTP::createFromSecret($secretValue)->at(max(0, $now));
    }

    private function fixtureUser(): User
    {
        $user = $this->app()->entityManager()
            ->getRepository(User::class)
            ->findOneBy(['email' => 'johndoe@example.com']);

        $this->assertNotNull($user, 'Fixture user not found.');

        return $user;
    }
}
