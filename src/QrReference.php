<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;

/**
 * The QR reference (QRR): 27 digits, the last one a Modulo 10 recursive check digit
 * (Implementation Guidelines 2.3, 4.2.2, element `Ref`).
 */
final class QrReference
{
    /** Length of a QR reference, check digit included. */
    public const LENGTH = 27;

    /** Length of the part the check digit is computed over. */
    private const PAYLOAD_LENGTH = 26;

    /** Length of a banking customer identification. */
    private const CUSTOMER_IDENTIFICATION_LENGTH = 6;

    private function __construct()
    {
    }

    /**
     * Build a QR reference: the optional banking customer identification, the reference
     * number padded with zeros to 26 digits in all, and the check digit.
     *
     * The result has 27 digits (Implementation Guidelines 2.3, 4.2.2, element `Ref`); the
     * 32-digit form of the former orange inpayment slip is no longer produced.
     *
     * @param string|null $bankingCustomerIdentification exactly 6 digits, or null
     * @param string      $referenceNumber               up to 26 digits, or 20 with a customer identification
     *
     * @throws InvalidArgumentException if an input contains anything but the digits 0-9,
     *                                  or has the wrong length
     */
    public static function generate(?string $bankingCustomerIdentification, string $referenceNumber): string
    {
        // a QR reference is digits only (Implementation Guidelines 2.3, 4.2.2, element Ref)
        if (null !== $bankingCustomerIdentification && !Checksum::isDigits($bankingCustomerIdentification)) {
            throw new InvalidArgumentException('banking customer identification must contain digits only');
        }

        if (!Checksum::isDigits($referenceNumber)) {
            throw new InvalidArgumentException('reference number must contain digits only');
        }

        if (null !== $bankingCustomerIdentification) {
            if (strlen($bankingCustomerIdentification) > self::CUSTOMER_IDENTIFICATION_LENGTH) {
                throw new InvalidArgumentException('banking customer identification has wrong size; > 6');
            }

            if (strlen($bankingCustomerIdentification) < self::CUSTOMER_IDENTIFICATION_LENGTH) {
                throw new InvalidArgumentException('banking customer identification has wrong size; < 6');
            }

            if (strlen($referenceNumber) > (self::PAYLOAD_LENGTH - strlen($bankingCustomerIdentification))) {
                throw new InvalidArgumentException('reference number has wrong size; > 26 - 6');
            }
        } elseif (strlen($referenceNumber) > self::PAYLOAD_LENGTH) {
            throw new InvalidArgumentException('reference number has wrong size; > 26');
        }

        if (null !== $bankingCustomerIdentification) {
            // get reference number and fill with zeros
            $completeReferenceNumber = str_pad($referenceNumber, self::PAYLOAD_LENGTH - strlen($bankingCustomerIdentification), '0', \STR_PAD_LEFT);

            // prepend customer identification code
            // 26 =                    6                                26-6=20
            $completeReferenceNumber = $bankingCustomerIdentification.$completeReferenceNumber;
        } else {
            $completeReferenceNumber = str_pad($referenceNumber, self::PAYLOAD_LENGTH, '0', \STR_PAD_LEFT);
        }

        // add check digit          +1
        $completeReferenceNumber .= Checksum::mod10Recursive($completeReferenceNumber);

        //     27
        return $completeReferenceNumber;
    }
}
