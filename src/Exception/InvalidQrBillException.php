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

use InvalidArgumentException;
use jonasarts\SwissQrBill\Validation\Violation;

/**
 * A QR-bill the strict mode rejects, with every rule it breaks (E-QB4: a list of
 * violations, no change to the data).
 *
 * Thrown by {@see \jonasarts\SwissQrBill\QrBill::create()} in strict mode. Like the
 * library's other rejections of input it extends the SPL {@see InvalidArgumentException}
 * (the global class imported above, not the final sibling of the same name).
 */
final class InvalidQrBillException extends InvalidArgumentException implements SwissQrBillException
{
    /**
     * @param list<Violation> $violations every breach, in the order the checks found them
     */
    public function __construct(
        public readonly array $violations,
    ) {
        parent::__construct(sprintf(
            'The QR-bill breaks %d rule(s): %s',
            count($violations),
            implode('; ', array_map(
                static fn (Violation $violation): string => sprintf('%s [%s] %s', $violation->field, $violation->code, $violation->detail),
                $violations,
            )),
        ));
    }
}
