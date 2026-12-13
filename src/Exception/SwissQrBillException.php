<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/swiss-qr-bill package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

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
