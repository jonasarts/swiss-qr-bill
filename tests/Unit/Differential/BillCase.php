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

namespace jonasarts\SwissQrBill\Tests\Unit\Differential;

use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use jonasarts\SwissQrBill\Reference\ReferenceType;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\QrBill as SprainQrBill;

/**
 * One bill of the differential matrix: the same data, built once with this library in
 * Mode::STRICT and once with sprain/swiss-qr-bill (dev dependency, used only through its
 * public API), plus what each library is expected to do with it.
 *
 * Every expected difference is described in docs/06-differences-to-sprain.md, under the id
 * given in {@see $difference}.
 */
final readonly class BillCase
{
    /** sprain writes the same payload (apart from difference D1, the trailing A elements). */
    public const string SPRAIN_SAME = 'same';

    /** sprain refuses the bill: isValid() is false. */
    public const string SPRAIN_REJECTS = 'rejects';

    /** sprain builds the bill and writes {@see $probe} as one payload line, unchanged. */
    public const string SPRAIN_KEEPS = 'keeps';

    /**
     * sprain builds the bill but changes the value: no payload line equals {@see $probe};
     * {@see $sprainWrites} is the line it writes instead.
     */
    public const string SPRAIN_CHANGES = 'changes';

    /**
     * @param list<string> $violations   the violation codes our strict mode reports, in order;
     *                                   empty if it accepts the bill
     * @param string       $sprain       one of the SPRAIN_* constants
     * @param string|null  $probe        the value whose fate {@see SPRAIN_KEEPS} and
     *                                   {@see SPRAIN_CHANGES} describe
     * @param string|null  $difference   the id in docs/06-differences-to-sprain.md
     * @param string|null  $sprainWrites the line sprain writes in place of {@see $probe}
     *                                   ({@see SPRAIN_CHANGES})
     * @param string|null  $oursWrites   the line {@see oursUnchecked()} writes in place of
     *                                   {@see $probe}, where that is not the probe itself:
     *                                   a control character becomes a blank (D3)
     */
    public function __construct(
        public Party $creditor,
        public ?Party $debtor,
        public string $account,
        public ?int $amount,
        public ?string $reference,
        public string $message,
        public string $currency = 'CHF',
        public array $violations = [],
        public string $sprain = self::SPRAIN_SAME,
        public ?string $probe = null,
        public ?string $difference = null,
        public ?string $sprainWrites = null,
        public ?string $oursWrites = null,
    ) {
    }

    /**
     * The bill in our strict mode. One account is passed as QR-IBAN and IBAN alike, so the
     * account rule judges the account given, as sprain does with its single account.
     */
    public function ours(): QrBill
    {
        return QrBill::create(
            AddressType::STRUCTURED,
            $this->creditor,
            $this->debtor ?? new Party(''),
            $this->account,
            $this->account,
            $this->amount,
            $this->reference,
            $this->message,
            Mode::STRICT,
            $this->currency,
        );
    }

    /**
     * The payload this library would write for the data as given, without any check - the
     * yardstick for what sprain does with data our strict mode rejects.
     */
    public function oursUnchecked(): string
    {
        return Payload::encode(AddressType::STRUCTURED, $this->account, $this->creditor, $this->debtor, $this->amount, $this->reference, $this->message, $this->currency);
    }

    /**
     * The same bill with sprain/swiss-qr-bill.
     */
    public function sprain(): SprainQrBill
    {
        $bill = SprainQrBill::create();
        $bill->setCreditorInformation(CreditorInformation::create($this->account));
        $bill->setCreditor($this->sprainAddress($this->creditor));
        // sprain takes the amount as a float in francs; our side stays in integer centimes
        $bill->setPaymentAmountInformation(PaymentAmountInformation::create($this->currency, null === $this->amount ? null : $this->amount / 100));
        if ($this->debtor instanceof Party) {
            $bill->setUltimateDebtor($this->sprainAddress($this->debtor));
        }

        $bill->setPaymentReference(PaymentReference::create(ReferenceType::detect($this->reference)->value, $this->reference));
        if ('' !== $this->message) {
            $bill->setAdditionalInformation(AdditionalInformation::create($this->message));
        }

        return $bill;
    }

    private function sprainAddress(Party $party): StructuredAddress
    {
        if ('' === $party->street) {
            return StructuredAddress::createWithoutStreet($party->name, $party->postalCode, $party->city, $party->countryCode);
        }

        return StructuredAddress::createWithStreet(
            $party->name,
            $party->street,
            '' === $party->buildingNumber ? null : $party->buildingNumber,
            $party->postalCode,
            $party->city,
            $party->countryCode,
        );
    }
}
