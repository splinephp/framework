<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Command;

use Spline\Framework\Command\ContainerDebugCommand;
use Spline\Framework\Tests\App\Module\Demo\DemoService;
use Spline\Framework\Tests\Case\AppTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class ContainerDebugCommandTest extends AppTestCase
{
    public function testListsEveryServiceWithItsSource(): void
    {
        $tester = $this->tester();
        $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $output = $tester->getDisplay();
        $this->assertStringContainsString(DemoService::class, $output);
        $this->assertStringContainsString('module "demo"', $output);
        $this->assertStringContainsString(SessionInterface::class, $output);
        $this->assertStringContainsString('application → module → core', $output);
    }

    public function testBridgedKernelIdsAreNotReportedAsShadowingSymfony(): void
    {
        $tester = $this->tester();
        $tester->execute([]);

        $this->assertStringNotContainsString('shadows symfony', $tester->getDisplay());
    }

    public function testDescribesAnExactId(): void
    {
        $tester = $this->tester();
        $tester->execute(['id' => '\\'.DemoService::class]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $output = $tester->getDisplay();
        $this->assertStringContainsString('Source', $output);
        $this->assertStringContainsString('module "demo"', $output);
        $this->assertStringContainsString('fresh: built again on every get()', $output);
    }

    public function testAPartOfAnIdMatchingOneServiceDescribesIt(): void
    {
        $tester = $this->tester();
        $tester->execute(['id' => 'demoservice']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Lifetime', $tester->getDisplay());
    }

    public function testAPartMatchingSeveralServicesListsThem(): void
    {
        $tester = $this->tester();
        $tester->execute(['id' => 'Session']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $output = $tester->getDisplay();
        $this->assertStringContainsString('Services matching "Session"', $output);
        $this->assertStringContainsString(SessionInterface::class, $output);
    }

    public function testAServiceAccessorIsShown(): void
    {
        $tester = $this->tester();
        $tester->execute(['id' => \Spline\Framework\Security\TwoFactor\TotpService::class]);

        $this->assertStringContainsString("'@totpService'", $tester->getDisplay());
    }

    public function testAnUnknownIdFailsWithANearMiss(): void
    {
        $tester = $this->tester();
        $tester->execute(['id' => 'DemoServise']);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $output = $tester->getDisplay();
        $this->assertStringContainsString('No service matches "DemoServise"', $output);
        $this->assertStringContainsString('Did you mean', $output);
    }

    public function testFiltersBySource(): void
    {
        $tester = $this->tester();
        $tester->execute(['--source' => 'core']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $output = $tester->getDisplay();
        $this->assertStringContainsString(SessionInterface::class, $output);
        $this->assertStringNotContainsString(DemoService::class, $output);
    }

    public function testFiltersByModule(): void
    {
        $tester = $this->tester();
        $tester->execute(['--module' => 'demo']);

        $output = $tester->getDisplay();
        $this->assertStringContainsString(DemoService::class, $output);
        $this->assertStringNotContainsString(SessionInterface::class, $output);
    }

    public function testAnUnknownSourceIsRejected(): void
    {
        $tester = $this->tester();
        $tester->execute(['--source' => 'nowhere']);

        $this->assertSame(Command::INVALID, $tester->getStatusCode());
        $this->assertStringContainsString('Unknown source "nowhere"', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new ContainerDebugCommand($this->app()));
    }
}
