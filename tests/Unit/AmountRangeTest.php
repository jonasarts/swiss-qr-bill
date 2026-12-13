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
use jonasarts\SwissQrBill\Mode;
use jonasarts\SwissQrBill\Party\AddressType;
use jonasarts\SwissQrBill\Party\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * The amount range of the QR-bill (Implementation Guidelines 2.3, 4.2.2, element Amt).
 *
 * Moved from tcpdf2-bundle 8.5.1: the amount tests of EsrEntryPointsTest for the two
 * entry points this library has (the bundle's other entry points draw, and stay there),
 * and the amount tests of DtoTest, whose EsrPayment DTO delegates to the same check.
 */
final class AmountRangeTest extends TestCase
{
    /**
     * An amount the QR-bill cannot carry is rejected by every entry point that takes one:
     * the QR-bill allows 0.01 to 999 999 999.99 or no amount (Implementation Guidelines
     * 2.3, 4.2.2, element Amt). A negative amount used to be encoded as "-1.00" while the
     * payment part showed an empty amount field; a too large one was encoded and printed
     * as it was.
     *
     * @param list<int> $amounts
     */
    #[DataProvider('rejectedAmountProvider')]
    public function testEveryEntryPointRejectsAnAmountOutsideTheRange(array $amounts, string $message): void
    {
        foreach ($this->amountEntryPoints() as $name => $call) {
            foreach ($amounts as $amount) {
                try {
                    $call($amount);
                    $this->fail(sprintf('%s accepted the amount %d', $name, $amount));
                } catch (InvalidArgumentException $e) {
                    $this->assertSame(sprintf($message, $amount), $e->getMessage(), $name);
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: list<int>, 1: string}>
     */
    public static function rejectedAmountProvider(): iterable
    {
        yield 'negative' => [[-1, -199700, \PHP_INT_MIN], 'The QR-bill amount must not be negative, got %d centimes.'];
        yield 'above 999 999 999.99' => [[99_999_999_999 + 1, 100_000_000_000_00, \PHP_INT_MAX], 'The QR-bill amount must not exceed 999999999.99, got %d centimes.'];
    }

    /**
     * Zero keeps its meaning of "no amount" (an open bill); one centime and the maximum
     * are accepted by every entry point.
     */
    public function testEveryEntryPointAcceptsTheRange(): void
    {
        $entryPoints = $this->amountEntryPoints();
        $amounts = [null, 0, 1, 99_999_999_999];
        $accepted = 0;

        foreach ($entryPoints as $name => $call) {
            foreach ($amounts as $amount) {
                try {
                    $call($amount);
                } catch (Throwable $e) {
                    $this->fail(sprintf('%s rejected the amount %s: %s', $name, var_export($amount, true), $e->getMessage()));
                }

                ++$accepted;
            }
        }

        $this->assertSame(\count($entryPoints) * \count($amounts), $accepted);
    }

    /**
     * What each entry point encodes at the edges of the range: no amount and zero (an open
     * bill in the lenient entry points) leave the element empty, one centime and the
     * maximum are written as francs and centimes (Implementation Guidelines 2.3, 4.2.2,
     * element Amt: 0.01 to 999 999 999.99, or no amount at all - never "0.00").
     */
    public function testEveryEntryPointEncodesTheEdgesOfTheRange(): void
    {
        $expected = ['null' => [null, ''], 'zero' => [0, ''], 'one centime' => [1, '0.01'], 'maximum' => [99_999_999_999, '999999999.99']];
        $checked = 0;

        foreach ($this->amountEntryPoints() as $name => $call) {
            foreach ($expected as $label => [$amount, $line]) {
                $result = $call($amount);
                $payload = $result instanceof QrBill ? $result->qrPayload() : $result;
                $this->assertIsString($payload);

                $this->assertSame($line, explode("\n", $payload)[18], sprintf('%s, %s', $name, $label));
                ++$checked;
            }
        }

        $this->assertSame(\count($this->amountEntryPoints()) * \count($expected), $checked);
    }

    /**
     * The maximum is encoded and printed exactly: both forms are computed in whole
     * centimes, never through a float.
     */
    public function testTheMaximumAmountIsEncodedAndPrintedExactly(): void
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $bill = QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', 99_999_999_999, '210000000003139471430009017', '');

        // printed with the thousands separator, encoded without (see QrBillTest)
        $this->assertSame('999 999 999.99', $bill->amountPrinted);
        $this->assertSame('999999999.99', explode("\n", $bill->qrPayload())[18]);
    }

    /**
     * Every amount is encoded as francs, a full stop and two digits of centimes
     * (Implementation Guidelines 2.3, 4.2.2, Amt), and the encoded amount is the printed
     * one without its thousands separators (3.5.3) - swept over every amount up to 100.00,
     * every power-of-ten boundary and a seeded sample of the whole range.
     */
    public function testEveryAmountIsEncodedAsThePrintedAmount(): void
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');
        $randomizer = new Randomizer(new Mt19937(20261213));

        $amounts = range(1, 10_000);
        for ($power = 10; $power <= Payload::MAX_AMOUNT; $power *= 10) {
            $amounts[] = $power - 1;
            $amounts[] = $power;
            $amounts[] = $power + 1;
        }
        for ($i = 0; $i < 10_000; ++$i) {
            $amounts[] = $randomizer->getInt(1, Payload::MAX_AMOUNT);
        }

        foreach ($amounts as $amount) {
            // oracle: insert the decimal point into the digits, no arithmetic
            $digits = str_pad((string) $amount, 3, '0', \STR_PAD_LEFT);
            $expected = substr($digits, 0, -2).'.'.substr($digits, -2);

            $bill = QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', $amount, null, null, Mode::STRICT);

            $this->assertSame($expected, explode("\n", $bill->qrPayload())[18], (string) $amount);
            $this->assertSame($expected, str_replace(' ', '', $bill->amountPrinted), (string) $amount);
        }
    }

    /**
     * From DtoTest: the amount check reports with the same message wherever it runs.
     */
    public function testEsrPaymentRejectsNegativeAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The QR-bill amount must not be negative, got -1 centimes.');

        Payload::assertAmount(-1);
    }

    /**
     * From DtoTest: an amount above 999 999 999.99 is rejected.
     */
    public function testEsrPaymentRejectsAmountAboveTheMaximum(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The QR-bill amount must not exceed 999999999.99, got 100000000000 centimes.');

        Payload::assertAmount(99_999_999_999 + 1);
    }

    /**
     * @return array<string, callable(?int): mixed>
     */
    private function amountEntryPoints(): array
    {
        $party = new Party(name: 'Robert Schneider AG', street: 'Rue du Lac', buildingNumber: '1268', postalCode: '2501', city: 'Biel', countryCode: 'CH');

        return [
            'Payload::build()' => static fn (?int $amount): string => Payload::build(AddressType::STRUCTURED, 'CH4431999123000889012', $party, $party, $amount, '210000000003139471430009017', ''),
            'QrBill::create()' => static fn (?int $amount): QrBill => QrBill::create(AddressType::STRUCTURED, $party, $party, 'CH4431999123000889012', 'CH5800791123000889012', $amount, '210000000003139471430009017', ''),
        ];
    }
}
