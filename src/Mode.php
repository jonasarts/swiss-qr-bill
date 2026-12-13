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

namespace jonasarts\SwissQrBill;

use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;

/**
 * How strictly a QR-bill is checked against the Implementation Guidelines.
 *
 * Decision E-QB4 (prerequisite QB, README §6): the strict mode reports every violation and
 * changes no data; the lenient mode keeps the behaviour of `tcpdf2-bundle` 8.5.1.
 */
enum Mode
{
    /**
     * The behaviour of `tcpdf2-bundle` 8.5.1, bit for bit (E-QB4): over-long texts are cut
     * and marked with "...", the character set is not checked, and the combined address
     * type is still accepted.
     *
     * @deprecated since 1.0, removed in 3.0 — use Mode::STRICT. Every
     *             {@see QrBill::create()} in this mode raises a silenced E_USER_DEPRECATED.
     */
    case LENIENT;

    /**
     * The Implementation Guidelines, no less (E-QB4): {@see QrBill::create()} either returns
     * a bill whose payload is valid or throws
     * {@see Exception\InvalidQrBillException} with every {@see Violation} {@see Validator::bill()}
     * finds. No value is cut, replaced or trimmed.
     */
    case STRICT;
}
