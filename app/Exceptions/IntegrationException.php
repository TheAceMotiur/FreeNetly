<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A third-party service (FreeNetly panel, ResellerClub) failed or refused a
 * request. The message is safe to show to an administrator.
 */
class IntegrationException extends RuntimeException
{
}
