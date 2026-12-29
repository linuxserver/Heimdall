<?php

declare(strict_types=1);

namespace Http\Client\Common\Exception;

use Http\Client\Exception\HttpException;

/**
 * Thrown when the target of a redirection is not allowed by the configuration of the RedirectPlugin.
 */
final class DisallowedRedirectionException extends HttpException
{
}
