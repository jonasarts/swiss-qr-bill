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

/**
 * An argument the QR-bill rules do not allow.
 *
 * Extends the SPL {@see \InvalidArgumentException}, which `tcpdf2-bundle` 8.5.1 threw for
 * the same inputs, so callers catching that keep working.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements SwissQrBillException
{
}
