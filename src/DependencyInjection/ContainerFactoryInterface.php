<?php

declare(strict_types=1);

namespace Spline\Framework\DependencyInjection;

use Psr\Container\ContainerInterface;
use Spline\Framework\Core\Kernel;

/**
 * Builds the optional second container that sits behind the kernel.
 *
 * The kernel resolves every id it knows itself — core accessors,
 * config/services.php, module services, repositories — and only then asks the
 * fallback container. A factory registered with
 * {@see Kernel::configureContainer()} produces that fallback during boot(),
 * once the parameter bag and the module parameters exist and before any
 * module's boot() runs, so a module can reach the finished container there.
 *
 * The bundled implementation is
 * {@see Symfony\ContainerFactory}; any
 * PSR-11 container can be adapted the same way.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
interface ContainerFactoryInterface
{
    /**
     * The id under which a fallback container exposes the kernel to its own
     * services, as a PSR-11 container. The kernel hands itself back under
     * this id after a reset that dropped service instances.
     */
    public const KERNEL_ID = 'spline.kernel';

    /**
     * The tag a module (or container.php) puts on the service that is to be
     * the firewall's user provider, and the id the fallback container then
     * publishes it under for the application's userProvider() to fetch.
     */
    public const USER_PROVIDER_ID = 'spline.user_provider';

    /**
     * The id the fallback container publishes its PSR-14 dispatcher under.
     * Symfony's own name, because Symfony's RegisterListenersPass looks for
     * exactly this id when it wires tagged listeners.
     *
     * The kernel asks the fallback container for this id — never for
     * EventDispatcherInterface, which the bridge would answer by calling
     * back into the kernel. An application that declares the interface in
     * config/services.php still wins; see {@see Kernel::eventDispatcher()}.
     */
    public const DISPATCHER_ID = 'event_dispatcher';

    /**
     * The parameter listing the ids the fallback container answers only by
     * calling back into the kernel. `debug:container` reads it so a kernel
     * service is not reported as shadowing its own bridge; an id a
     * container.php definition took first is not in it.
     */
    public const BRIDGED_IDS_PARAMETER = 'spline.bridged_ids';

    public function create(Kernel $kernel): ContainerInterface;
}
