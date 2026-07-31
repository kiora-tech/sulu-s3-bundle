<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Exception;

/**
 * Marker interface implemented by every exception thrown by this bundle.
 *
 * Allows consumers to catch all bundle failures with a single catch block.
 */
interface SuluS3ExceptionInterface extends \Throwable
{
}
