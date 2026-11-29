<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\DependencyInjection;

use Spline\Framework\Tests\App\App;
use Spline\Framework\Tests\App\AppFactory;
use Spline\Framework\Tests\App\Entity\User;
use Spline\Framework\Tests\App\Repository\UserRepository;
use Spline\Framework\Tests\App\Repository\UserTotpSecretRepository;
use Spline\Framework\Tests\Case\AppTestCase;

/**
 * Where the repository => entity map comes from: what the application
 * declared, or the mapping metadata when it declared nothing.
 */
class RepositoryMapTest extends AppTestCase
{
    /** Its own app: the map is process-wide state the shared one shares. */
    private function isolatedApp(): App
    {
        return AppFactory::create($this->app()->baseDir);
    }

    public function testADeclaredMapAnswersOnItsOwn(): void
    {
        $declared = [UserRepository::class => User::class];

        $app = $this->isolatedApp();
        $app->configureRepositories($declared);

        // Exactly what was declared: nothing was read from the metadata, which
        // would also have contributed Doctrine's own default EntityRepository.
        self::assertSame($declared, $app->repositories());
    }

    /**
     * The regression this guards: config/repositories.php is loaded with an
     * empty-array fallback, so a missing file used to seed the map empty and
     * leave every repository unresolvable, with discovery unable to run.
     */
    public function testAnEmptyDeclarationDiscoversFromTheMappingMetadata(): void
    {
        $app = $this->isolatedApp();
        $app->configureRepositories([]);

        $repositories = $app->repositories();

        self::assertNotSame([], $repositories, 'Declaring none must discover, not answer for no repository at all.');
        self::assertArrayHasKey(UserRepository::class, $repositories);
        self::assertArrayHasKey(UserTotpSecretRepository::class, $repositories);
    }

    /** has() promises not to disagree with get(); an undeclared map is where it used to. */
    public function testHasAndGetAgreeForARepositoryWhenNothingWasDeclared(): void
    {
        $app = $this->isolatedApp();
        $app->configureRepositories([]);

        self::assertTrue($app->has(UserRepository::class));
        self::assertInstanceOf(UserRepository::class, $app->get(UserRepository::class));
    }

    /**
     * A container behind this one is handed the declared ids at boot, so the
     * declared repositories have to be in that list without the entity
     * manager being built to produce it.
     */
    public function testDeclaredServiceIdsListTheDeclaredRepositories(): void
    {
        $app = $this->isolatedApp();
        $app->configureRepositories([UserRepository::class => User::class]);

        self::assertContains(UserRepository::class, $app->declaredServiceIds());
    }

    public function testConfiguringAgainReplacesTheMapAlreadyAnswered(): void
    {
        $app = $this->isolatedApp();

        $app->configureRepositories([UserRepository::class => User::class]);
        self::assertArrayNotHasKey(UserTotpSecretRepository::class, $app->repositories());

        $app->configureRepositories([
            UserRepository::class => User::class,
            UserTotpSecretRepository::class => \Spline\Framework\Tests\App\Entity\UserTotpSecret::class,
        ]);
        self::assertArrayHasKey(UserTotpSecretRepository::class, $app->repositories());
    }
}
