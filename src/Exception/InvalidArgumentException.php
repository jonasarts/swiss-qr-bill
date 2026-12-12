<?php

declare(strict_types=1);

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
