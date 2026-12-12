<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\Checksum;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Format;
use jonasarts\SwissQrBill\QrReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fixed test vectors for the QR-bill reference helpers: the recursive Modulo 10 check
 * digit, the print grouping and the QR reference.
 *
 * Expected values were computed independently from the recursive modulo-10
 * algorithm and the documented padding rules, then locked here as regression.
 *
 * Moved from tcpdf2-bundle 8.5.1 (BankingUtilsTest): modulo10() is
 * Checksum::mod10Recursive(), breakStringIntoBlocks() is Format::blocks(), and
 * generateESRReferenceNumber() is QrReference::generate().
 */
final class QrReferenceTest extends TestCase
{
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

    public function testGenerateQrReferenceWithoutCustomerIdentification(): void
    {
        $result = QrReference::generate(null, '3139471430009017');

        $this->assertSame('000000000031394714300090175', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateQrReferenceWithCustomerIdentification(): void
    {
        $result = QrReference::generate('123456', '12345');

        $this->assertSame('123456000000000000000123456', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateQrReferenceEmptyReference(): void
    {
        $result = QrReference::generate(null, '');

        $this->assertSame('000000000000000000000000000', $result);
        $this->assertSame(27, strlen($result));
    }

    public function testGenerateQrReferenceRejectsTooLongCustomerIdentification(): void
    {
        $this->expectException(InvalidArgumentException::class);

        QrReference::generate('1234567', '12345');
    }

    public function testGenerateQrReferenceRejectsTooShortCustomerIdentification(): void
    {
        $this->expectException(InvalidArgumentException::class);

        QrReference::generate('12345', '12345');
    }

    public function testGenerateQrReferenceRejectsOversizeReferenceWithoutCustomer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 27 digits > 26
        QrReference::generate(null, '123456789012345678901234567');
    }

    public function testGenerateQrReferenceRejectsOversizeReferenceWithCustomer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 21 digits > (26 - 6)
        QrReference::generate('123456', '123456789012345678901');
    }

    /**
     * A QR reference consists of digits only (Implementation Guidelines 2.3, 4.2.2,
     * element Ref), and the modulo 10 check digit is only defined for digits. A non-digit
     * used to be read as 0 - '12a4' got a check digit, and generateESRReferenceNumber(null,
     * 'ABC') returned "00000000000000000000000ABC0".
     *
     * Swept: every non-digit below, at every position of a valid input, for each of the
     * three inputs. The trailing newline matters - "$" in a regular expression also
     * matches before one.
     */
    public function testNonDigitsAreRejectedAtEveryPosition(): void
    {
        $inputs = [
            'reference number' => [static fn (string $value): string => QrReference::generate(null, $value), '3139471430009017', 'reference number must contain digits only'],
            'customer identification' => [static fn (string $value): string => QrReference::generate($value, '12345'), '12345', 'banking customer identification must contain digits only'],
            'modulo 10 input' => [Checksum::mod10Recursive(...), '3139471430009017', 'modulo 10 check digit is only defined for digits'],
        ];

        foreach ($inputs as $name => [$call, $valid, $message]) {
            foreach (['a', 'Z', ' ', '-', '.', '/', '+', "\n", "\t", 'é', "\u{0663}", "\0"] as $char) {
                // the customer identification has to stay six characters long, or the length
                // check would answer first
                $positions = 'customer identification' === $name ? range(0, 5) : range(0, \strlen($valid));

                foreach ($positions as $i) {
                    $value = 'customer identification' === $name
                        ? substr($valid.'0', 0, $i).$char.substr($valid.'0', $i + 1)
                        : substr($valid, 0, $i).$char.substr($valid, $i);

                    try {
                        $call($value);
                        $this->fail(sprintf('%s %s was accepted', $name, json_encode($value)));
                    } catch (InvalidArgumentException $e) {
                        $this->assertStringContainsString($message, $e->getMessage(), $name.' '.json_encode($value));
                    }
                }
            }
        }
    }

    /**
     * Digits stay accepted, the empty reference number included (it is padded with zeros).
     */
    public function testDigitsAreAccepted(): void
    {
        // an empty customer identification is digits-only too - the length check answers
        try {
            QrReference::generate('', '12345');
            $this->fail('an empty banking customer identification was accepted');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertSame('banking customer identification has wrong size; < 6', $invalidArgumentException->getMessage());
        }

        $this->assertSame('000000000000000000000000000', QrReference::generate(null, ''));
        $this->assertSame(0, Checksum::mod10Recursive(''));

        $reference = QrReference::generate('123456', '0123456789');
        $this->assertSame(27, \strlen($reference));
        $this->assertSame((string) Checksum::mod10Recursive(substr($reference, 0, 26)), $reference[26]);
    }
}
