<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Exception;

use Throwable;

/**
 * Base interface of every exception this library throws.
 *
 * Catch it to handle any rejection by the library in one place; the concrete classes
 * additionally extend the matching SPL exception, so existing `catch` blocks for those
 * keep working.
 */
interface SwissQrBillException extends Throwable
{
}
