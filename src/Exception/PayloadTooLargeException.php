<?php

declare(strict_types=1);

namespace Spline\Framework\Exception;

/**
 * A request body over the limit the application accepts. Extends the PSR-7
 * package's exception of the same name, which its body parsers throw, so the
 * exception handler maps both to 413 through one registration.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
class PayloadTooLargeException extends \Spline\Http\Exception\PayloadTooLargeException
{
}
