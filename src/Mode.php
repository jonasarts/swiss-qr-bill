<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

/**
 * How strictly a QR-bill is checked against the Implementation Guidelines.
 *
 * Decision E-QB4 (prerequisite QB, README §6): the strict mode reports every violation and
 * changes no data; the lenient mode keeps the behaviour of `tcpdf2-bundle` 8.5.1. Only the
 * lenient mode exists so far - the strict one follows with QB.5.
 */
enum Mode
{
    /**
     * The behaviour of `tcpdf2-bundle` 8.5.1, bit for bit (E-QB4): over-long texts are cut
     * and marked with "...", the character set is not checked, and the combined address
     * type is still accepted.
     */
    case LENIENT;
}
