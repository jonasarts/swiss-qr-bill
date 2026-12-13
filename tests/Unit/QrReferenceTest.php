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

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Format;
use jonasarts\SwissQrBill\Internal\Checksum;
use jonasarts\SwissQrBill\Reference\QrReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The QR reference (QRR): generation from prefix and payload, validation and the
 * recursive Modulo 10 check digit (IG 2.3, 4.2.2, element `Ref`; 2.12; FR-INV BR-15;
 * FR-MDM BR-3).
 *
 * The Modulo 10 vectors and the print grouping were moved from tcpdf2-bundle 8.5.1
 * (BankingUtilsTest) unchanged. QB.3 replaced the bundle's generator signature
 * (customer identification, reference number) by (payload, prefix): the six-digit
 * customer identification rule stays in the bundle's deprecated BankingUtils.
 */
final class QrReferenceTest extends TestCase
{
    /** Seed of the pseudo-random sweeps, fixed so a failure can be reproduced. */
    private const int SEED = 20261212;

    /** Number of pseudo-random references in each sweep. */
    private const int SWEEP_SIZE = 1000;

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function modulo10Provider(): iterable
    {
        yield 'zero' => ['0', 0];
        yield 'one' => ['1', 1];
        yield 'digits 1..9' => ['123456789', 4];
        yield 'qr reference 26' => ['210000000003139471430009017', 0];
        yield 'odd length' => ['313947143000901', 8];
    }

    #[DataProvider('modulo10Provider')]
    public function testModulo10(string $number, int $expected): void
    {
        $this->assertSame($expected, Checksum::mod10Recursive($number));
    }

    public function testBreakStringIntoBlocksReferenceRightAligned(): void
    {
        // default: 5-char blocks, aligned from the right
        $this->assertSame(
            '21 00000 00003 13947 14300 09017',
            Format::blocks('210000000003139471430009017'),
        );
    }

    public function testBreakStringIntoBlocksIbanLeftAligned(): void
    {
        // IBAN: 4-char blocks, aligned from the left
        $this->assertSame(
            'CH44 3199 9123 0008 8901 2',
            Format::blocks('CH4431999123000889012', 4, false),
        );
    }

    /**
     * FR-INV BR-15: payload = document-type digit + invoice number, optionally behind the
     * account's reference prefix, left-padded with zeros to 26 digits, plus the check digit.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function specExampleProvider(): iterable
    {
        yield 'FR-INV BR-15, no prefix' => ['12026000042', '', '000000000000000120260000428'];
        yield 'FR-INV BR-15, prefix 123456' => ['12026000042', '123456', '000000000123456120260000422'];
        yield 'IG 2.3 example, 26 digits' => ['21000000000313947143000901', '', '210000000003139471430009017'];
        yield 'moved from tcpdf2-bundle 8.5.1' => ['3139471430009017', '', '000000000031394714300090175'];
    }

    #[DataProvider('specExampleProvider')]
    public function testSpecExamplesAreGenerated(string $payload, string $prefix, string $expected): void
    {
        $this->assertSame($expected, QrReference::generate($payload, $prefix));
        $this->assertTrue(QrReference::isValid($expected));
    }

    /**
     * The example QR reference of the IG is valid, in its encoded and its printed form.
     */
    public function testIgExampleIsValid(): void
    {
        $this->assertTrue(QrReference::isValid('210000000003139471430009017'));
        $this->assertTrue(QrReference::isValid('21 00000 00003 13947 14300 09017'));
    }

    /**
     * FR-MDM BR-3 allows a reference prefix of up to 15 digits; with the 11-digit payload of
     * FR-INV BR-15 that is the 26 digits of IG 2.3, 4.2.2, element Ref. Swept over every
     * split of 26 digits (accepted) and of 27 digits (rejected) between prefix and payload.
     */
    public function testPrefixAndPayloadMayFillExactly26Digits(): void
    {
        $reference = QrReference::generate('12026000042', '123456789012345');
        $this->assertSame('12345678901234512026000042', substr($reference, 0, 26));
        $this->assertTrue(QrReference::isValid($reference));

        try {
            QrReference::generate('12026000042', '1234567890123456');
            $this->fail('a 16-digit prefix with an 11-digit payload was accepted');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertSame('QR reference prefix and payload must not exceed 26 digits, got 27', $invalidArgumentException->getMessage());
        }

        $digits26 = '12345678901234567890123456';
        $digits27 = $digits26.'7';

        for ($split = 0; $split <= 26; ++$split) {
            $reference = QrReference::generate(substr($digits26, $split), substr($digits26, 0, $split));
            $this->assertSame($digits26.Checksum::mod10Recursive($digits26), $reference, 'split '.$split);
        }

        for ($split = 0; $split <= 27; ++$split) {
            try {
                QrReference::generate(substr($digits27, $split), substr($digits27, 0, $split));
                $this->fail('27 digits were accepted, split '.$split);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('must not exceed 26 digits', $e->getMessage());
            }
        }
    }

    /**
     * A QR reference must not consist of zeros only (IG 2.3, 2.12). Swept over every count
     * of zeros from 0 to 26, split at every position between prefix and payload.
     */
    public function testZerosOnlyAreRejected(): void
    {
        for ($length = 0; $length <= 26; ++$length) {
            $zeros = str_repeat('0', $length);

            for ($split = 0; $split <= $length; ++$split) {
                try {
                    QrReference::generate(substr($zeros, $split), substr($zeros, 0, $split));
                    $this->fail(sprintf('%d zeros (prefix %d) were accepted', $length, $split));
                } catch (InvalidArgumentException $e) {
                    $this->assertSame('QR reference must not consist of zeros only', $e->getMessage());
                }
            }
        }

        // 27 zeros carry the correct check digit 0 - only the zeros rule rejects them
        $this->assertSame(0, Checksum::mod10Recursive(str_repeat('0', 26)));
        $this->assertFalse(QrReference::isValid(str_repeat('0', 27)));

        // a single non-zero digit anywhere is enough
        $this->assertSame('000000000000000000000000011', QrReference::generate('1'));
        $this->assertSame('000000000000000000000000011', QrReference::generate('', '1'));
    }

    /**
     * A QR reference is numeric (IG 2.3, 4.2.2, element Ref), a reference prefix digits only
     * (FR-MDM BR-3). Swept over all 256 bytes and some multi-byte characters, in prefix and
     * payload, at every position of a valid input: exactly the ASCII digits are accepted.
     * The trailing newline matters - "$" in a regular expression also matches before one.
     */
    public function testOnlyDigitsAreAcceptedInPrefixAndPayload(): void
    {
        $chars = array_map(chr(...), range(0, 255));
        $chars[] = 'é';
        $chars[] = "\u{0663}";
        $chars[] = "\u{FF11}";

        $valid = '1234567890123';
        $rejected = 0;

        foreach (['payload', 'prefix'] as $part) {
            foreach ($chars as $char) {
                for ($i = 0; $i <= \strlen($valid); ++$i) {
                    $value = substr($valid, 0, $i).$char.substr($valid, $i);

                    try {
                        $reference = 'payload' === $part ? QrReference::generate($value) : QrReference::generate('1', $value);
                        $this->assertTrue(1 === preg_match('/^[0-9]$/D', $char), sprintf('%s %s was accepted', $part, json_encode($value)));
                        $this->assertTrue(QrReference::isValid($reference));
                    } catch (InvalidArgumentException $e) {
                        $this->assertFalse(1 === preg_match('/^[0-9]$/D', $char), sprintf('%s %s was rejected', $part, json_encode($value)));
                        $this->assertSame(sprintf('QR reference %s must contain digits only', $part), $e->getMessage());
                        ++$rejected;
                    }
                }
            }
        }

        // (256 - 10 + 3) characters, 14 positions, two parts
        $this->assertSame(249 * 14 * 2, $rejected);
    }

    /**
     * Round trip: 1 000 pseudo-random prefix/payload pairs (seeded), each generated reference
     * is valid, 27 digits long, and its first 26 digits are prefix and payload left-padded
     * with zeros (FR-INV BR-15).
     */
    public function testGeneratedReferencesAreValid(): void
    {
        foreach ($this->randomReferences() as [$prefix, $payload, $reference]) {
            $this->assertSame(27, \strlen($reference));
            $this->assertSame(str_pad($prefix.$payload, 26, '0', \STR_PAD_LEFT), substr($reference, 0, 26));
            $this->assertTrue(QrReference::isValid($reference), $reference);
        }
    }

    /**
     * The public check digit is the 27th digit of every generated reference, computed over
     * its first 26 (IG 2.3, 4.2.2, element Ref) - swept over the 1 000 seeded references -
     * and the example of FR-INV BR-15 gives 8.
     */
    public function testCheckDigitIsTheLastDigitOfTheReference(): void
    {
        foreach ($this->randomReferences() as [, , $reference]) {
            $this->assertSame((int) $reference[26], QrReference::checkDigit(substr($reference, 0, 26)), $reference);
        }

        $this->assertSame(8, QrReference::checkDigit('00000000000000012026000042'));
    }

    /**
     * The check digit is computed over digits only.
     */
    public function testCheckDigitRejectsNonDigits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        QrReference::checkDigit('12345A');
    }

    /**
     * Single-error sweep: for each of 1 000 generated references, every substitution of
     * one digit by another, at each of the 27 positions, is detected by the recursive
     * Modulo 10 check digit (IG 2.3, 4.2.2, element Ref) - 243 000 altered references.
     */
    public function testEverySingleDigitSubstitutionIsDetected(): void
    {
        $checked = 0;

        foreach ($this->randomReferences() as [, , $reference]) {
            for ($position = 0; $position < 27; ++$position) {
                foreach (range(0, 9) as $digit) {
                    if ((string) $digit === $reference[$position]) {
                        continue;
                    }

                    $altered = substr_replace($reference, (string) $digit, $position, 1);
                    $this->assertFalse(QrReference::isValid($altered), sprintf('%s (from %s) was accepted', $altered, $reference));
                    ++$checked;
                }
            }
        }

        $this->assertSame(self::SWEEP_SIZE * 27 * 9, $checked);
    }

    /**
     * Whitespace is removed before validation - a reference copied from a printed bill is
     * grouped (IG 2.3, 3.5.4) - and normalize() returns the encoded form.
     */
    public function testWhitespaceIsIgnored(): void
    {
        $this->assertSame('210000000003139471430009017', QrReference::normalize(" 21 00000\t00003 13947\n14300 09017 "));
        $this->assertTrue(QrReference::isValid(" 21 00000\t00003 13947\n14300 09017 "));
        $this->assertSame('', QrReference::normalize(" \t\n"));
    }

    /**
     * Negative cases of isValid(): the empty string, one digit too few or too many, a
     * letter, a Creditor Reference, a wrong check digit.
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield '26 digits' => ['21000000000313947143000901'];
        yield '28 digits' => ['2100000000031394714300090170'];
        yield 'letter' => ['21000000000313947143000901A'];
        yield 'trailing newline' => ["210000000003139471430009017\n0"];
        yield 'creditor reference' => ['RF3712026000042'];
        yield 'wrong check digit' => ['210000000003139471430009018'];
        yield 'zeros only' => ['000000000000000000000000000'];
        yield 'non-ASCII digit' => ["21000000000313947143000901\u{0667}"];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidReferencesAreRejected(string $reference): void
    {
        $this->assertFalse(QrReference::isValid($reference));
    }

    /**
     * 1 000 pseudo-random references, the same in every run: a prefix of 0-15 digits and a
     * payload filling up to 26 digits in all.
     *
     * @return list<array{string, string, string}>
     */
    private function randomReferences(): array
    {
        $random = new Randomizer(new Mt19937(self::SEED));
        $references = [];

        while (\count($references) < self::SWEEP_SIZE) {
            $prefix = $this->randomDigits($random, $random->getInt(0, 15));
            $payload = $this->randomDigits($random, $random->getInt(1, 26 - \strlen($prefix)));

            if ('' === trim($prefix.$payload, '0')) {
                continue;
            }

            $references[] = [$prefix, $payload, QrReference::generate($payload, $prefix)];
        }

        return $references;
    }

    private function randomDigits(Randomizer $random, int $length): string
    {
        $digits = '';
        for ($i = 0; $i < $length; ++$i) {
            $digits .= (string) $random->getInt(0, 9);
        }

        return $digits;
    }
}
