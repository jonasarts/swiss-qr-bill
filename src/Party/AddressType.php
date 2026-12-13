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

namespace jonasarts\SwissQrBill\Party;

use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;

/**
 * The address type used for both parties of a QR-bill.
 *
 * Implementation Guidelines 2.3, 4.2.2, element `AdrTp`: "S" for a structured address,
 * "K" for a combined one.
 */
enum AddressType: string
{
    /** Structured address: street, building number, postal code and town in their own fields. */
    case STRUCTURED = 'S';

    /**
     * Combined address: two free-form address lines.
     *
     * Deprecated. The Swiss Implementation Guidelines 2.3, in force since 21 November
     * 2025, removed the option for combined address fields; the standard now defines the
     * structured address as the only address type. Bills built with this type still work
     * but no longer conform. Use {@see STRUCTURED} with {@see Party::structured()}.
     *
     * Decision E-QB3 (prerequisite QB, README §6): accepted in the lenient mode only, for
     * existing data; the strict mode reports it as `address_type`.
     *
     * @deprecated since 1.0, removed in 3.0 — use Mode::STRICT (with {@see STRUCTURED}).
     *             {@see Party::combined()}, {@see QrBill::create()} and
     *             {@see Payload::build()} raise a silenced E_USER_DEPRECATED for it.
     */
    case COMBINED = 'K';
}
