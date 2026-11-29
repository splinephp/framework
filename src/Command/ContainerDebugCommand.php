<?php

declare(strict_types=1);

namespace Spline\Framework\Command;

use Spline\Framework\Core\AppInterface;
use Spline\Framework\DependencyInjection\ServiceDescription;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Answers "where does this service come from?": for every id, the source
 * that serves it on get() — config/services.php, a module, the kernel's core,
 * a repository, the Symfony container behind the kernel — what it overrides
 * or shadows, and whether it is shared or built fresh.
 *
 * Nothing is resolved: the kernel describes its tables, so the command works
 * on a service whose factory would fail.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
#[AsCommand(
    name: 'debug:container',
    description: 'Shows which source answers each service id, what it overrides, and its lifetime'
)]
final class ContainerDebugCommand extends Command
{
    public function __construct(private readonly AppInterface $app)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('id', InputArgument::OPTIONAL, 'A service id, or part of one, to describe')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'List only ids answered by this source: '.implode(', ', self::sources()))
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'List only ids declared by this module');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $source = $input->getOption('source');
        if (\is_string($source) && !\in_array($source, self::sources(), true)) {
            $io->error(sprintf('Unknown source "%s". Use one of: %s.', $source, implode(', ', self::sources())));

            return Command::INVALID;
        }

        $module = $input->getOption('module');
        $descriptions = array_values(array_filter(
            $this->app->describeServices(),
            static fn (ServiceDescription $d): bool => (!\is_string($source) || $d->source === $source)
                && (!\is_string($module) || $d->module === $module),
        ));

        $id = $input->getArgument('id');
        if (!\is_string($id) || '' === $id) {
            return $this->listAll($io, $descriptions);
        }

        $id = ltrim($id, '\\');

        // An exact id is described even when the listing does not contain it:
        // an autowirable class is answered by name only.
        if (null !== $exact = $this->app->describeService($id)) {
            $this->describe($io, $exact);

            return Command::SUCCESS;
        }

        $matches = array_values(array_filter(
            $descriptions,
            static fn (ServiceDescription $d): bool => false !== stripos($d->id, $id),
        ));

        if (1 === \count($matches)) {
            $this->describe($io, $matches[0]);

            return Command::SUCCESS;
        }

        if ([] !== $matches) {
            $io->title(sprintf('Services matching "%s"', $id));
            $this->table($io, $matches);

            return Command::SUCCESS;
        }

        $io->error(sprintf('No service matches "%s".%s', $id, $this->suggestions($id, $descriptions)));

        return Command::FAILURE;
    }

    /**
     * @param list<ServiceDescription> $descriptions
     */
    private function listAll(SymfonyStyle $io, array $descriptions): int
    {
        $io->title('Service container');

        if ([] === $descriptions) {
            $io->warning('No services match.');

            return Command::SUCCESS;
        }

        $this->table($io, $descriptions);
        $io->text([
            'Sources are checked in this order; the first that knows an id answers it:',
            '  '.implode(' → ', self::sources()),
            'Pass an id (or part of one) for the full description.',
        ]);

        return Command::SUCCESS;
    }

    /**
     * @param list<ServiceDescription> $descriptions
     */
    private function table(SymfonyStyle $io, array $descriptions): void
    {
        $rows = [];
        foreach ($descriptions as $d) {
            $notes = [];
            if (null !== $d->aliasOf) {
                $notes[] = 'alias of '.$d->aliasOf;
            }
            if ([] !== $d->overrides) {
                $notes[] = 'overrides '.implode(', ', $d->overrides);
            }
            if ([] !== $d->shadows) {
                $notes[] = 'shadows '.implode(', ', $d->shadows);
            }
            if (null !== $d->deprecation) {
                $notes[] = '<comment>deprecated</comment>';
            }

            $rows[] = [$d->id, $d->sourceLabel(), self::lifetimeShort($d), implode('; ', $notes)];
        }

        $io->table(['Id', 'Source', 'Lifetime', 'Notes'], $rows);
    }

    private function describe(SymfonyStyle $io, ServiceDescription $d): void
    {
        $io->title($d->id);

        $rows = [
            ['Source', $d->sourceLabel()],
            ['Lifetime', self::lifetimeLong($d)],
        ];
        if (null !== $d->aliasOf) {
            $rows[] = ['Alias of', $d->aliasOf];
        }
        if (null !== $d->deprecation) {
            $rows[] = ['Deprecated', $d->deprecation];
        }
        if ([] !== $d->overrides) {
            $rows[] = ['Overrides', implode(' → ', $d->overrides).' → '.$d->sourceLabel().' (this one wins)'];
        }
        if ([] !== $d->shadows) {
            $rows[] = ['Shadows', implode(', ', $d->shadows).' (also know this id, never reached for it)'];
        }
        if (null !== $d->accessor) {
            $rows[] = ['Accessor', \in_array($d->source, [ServiceDescription::SOURCE_APPLICATION, ServiceDescription::SOURCE_MODULE], true)
                ? sprintf("%s(), a #[Service] accessor of this type. '@%s' and direct calls use the method, not this definition.", $d->accessor, $d->accessor)
                : sprintf("%s(), a #[Service] accessor of this type: '@%s' calls it directly.", $d->accessor, $d->accessor)];
        }

        $io->horizontalTable(array_column($rows, 0), [array_column($rows, 1)]);
    }

    private static function lifetimeShort(ServiceDescription $d): string
    {
        return ServiceDescription::LIFETIME_SOURCE === $d->lifetime ? '—' : $d->lifetime;
    }

    private static function lifetimeLong(ServiceDescription $d): string
    {
        return match ($d->lifetime) {
            ServiceDescription::LIFETIME_SHARED => 'shared: built once, then the same object for the rest of the request',
            ServiceDescription::LIFETIME_FRESH => 'fresh: built again on every get()',
            default => match ($d->source) {
                ServiceDescription::SOURCE_CORE => 'decided by the kernel accessor behind it',
                ServiceDescription::SOURCE_REPOSITORY => 'the entity manager\'s repository, one per entity manager',
                ServiceDescription::SOURCE_SYMFONY => 'decided by its Symfony definition (shared unless declared otherwise)',
                ServiceDescription::SOURCE_INSTANCE => 'an object already held by the kernel',
                default => 'built by its factory on every get()',
            },
        };
    }

    /**
     * Near-miss ids, compared on the short class name, the way the kernel's
     * not-found message compares them.
     *
     * @param list<ServiceDescription> $descriptions
     */
    private function suggestions(string $id, array $descriptions): string
    {
        $short = substr((string) strrchr('\\'.$id, '\\'), 1);
        $close = [];
        foreach ($descriptions as $d) {
            $candidate = substr((string) strrchr('\\'.$d->id, '\\'), 1);
            if (levenshtein(strtolower($short), strtolower($candidate)) <= max(1, intdiv(\strlen($short), 3))) {
                $close[] = '"'.$d->id.'"';
            }
        }

        return [] === $close ? '' : ' Did you mean '.implode(', ', \array_slice($close, 0, 3)).'?';
    }

    /**
     * The sources in lookup order.
     *
     * @return list<string>
     */
    private static function sources(): array
    {
        return [
            ServiceDescription::SOURCE_APPLICATION,
            ServiceDescription::SOURCE_MODULE,
            ServiceDescription::SOURCE_CORE,
            ServiceDescription::SOURCE_INSTANCE,
            ServiceDescription::SOURCE_AUTHENTICATOR,
            ServiceDescription::SOURCE_REPOSITORY,
            ServiceDescription::SOURCE_SYMFONY,
            ServiceDescription::SOURCE_AUTOWIRED,
        ];
    }
}
