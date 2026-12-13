<?php

declare(strict_types=1);

namespace jonasarts\SwissQrBill\Tests\Unit;

use jonasarts\SwissQrBill\AddressType;
use jonasarts\SwissQrBill\Party;
use jonasarts\SwissQrBill\Payload;
use jonasarts\SwissQrBill\QrBill;
use PHPUnit\Framework\TestCase;

/**
 * No value can break a line of the payload, in any mode.
 *
 * The payload is a fixed sequence of lines separated by CR+LF or LF, and each element's
 * position carries its meaning (Implementation Guidelines 2.3, 4.1.4; 4.2.2); control
 * characters are outside the permitted character set (4.1.1). A line break in a value
 * used to shift every following element: a creditor name could move the amount encoded
 * in the QR code away from the printed one, a debtor name could replace the reference.
 *
 * The strict mode rejects such a value. The lenient mode and Payload::build(), which check
 * nothing else, write each run of control characters - C0, DEL, C1 and the Unicode line
 * and paragraph separators - as one blank, so the payload keeps its 34 lines.
 */
final class PayloadLineBreakTest extends TestCase
{
    private const QR_IBAN = 'CH4431999123000889012';

    private const IBAN = 'CH5800791123000889012';

    private const QRR = '210000000003139471430009017';

    /**
     * Every control character, in every value the payload carries, through both lenient
     * entry points: the payload keeps its 34 lines, no line carries a control character,
     * and the amount, the reference type and the reference stay at their positions.
     */
    public function testNoControlCharacterBreaksALineInTheLenientPayload(): void
    {
        $checked = 0;

        foreach ($this->controlCharacters() as $character) {
            foreach ($this->payloads($character) as $where => $payload) {
                $lines = explode("\n", $payload);
                $context = sprintf('U+%04X in %s', mb_ord($character, 'UTF-8'), $where);

                $this->assertCount(Payload::LINE_COUNT, $lines, $context);
                $this->assertSame([], preg_grep('/[\x00-\x1F\x7F\x{80}-\x{9F}\x{2028}\x{2029}]/u', $lines), $context);
                $this->assertSame(['1500.00', 'CHF'], \array_slice($lines, 18, 2), $context);
                $this->assertSame('EPD', $lines[30], $context);
                ++$checked;
            }
        }

        $this->assertSame(\count($this->controlCharacters()) * 38, $checked);
    }

    /**
     * Each run of control characters becomes one blank; the rest of the value is kept.
     */
    public function testARunOfControlCharactersIsWrittenAsOneBlank(): void
    {
        $creditor = Party::structured("Muster\r\nAG", "Rue\u{2028}du\tLac", '1268', '2501', 'Biel');
        $lines = explode("\n", Payload::build(AddressType::STRUCTURED, self::IBAN, $creditor, $creditor, 150000, null, "Order\x00 15"));

        $this->assertSame(['Muster AG', 'Rue du Lac'], \array_slice($lines, 5, 2));
        $this->assertSame('Order  15', $lines[29]);
    }

    /**
     * The payloads to check: the control character in each value, through Payload::build()
     * and through QrBill::create() in the lenient mode, for both address types.
     *
     * @return iterable<string, string>
     */
    private function payloads(string $c): iterable
    {
        $values = ['name' => 'Robert Schneider AG', 'addressLine1' => 'Rue du Lac 1268', 'addressLine2' => '2501 Biel', 'street' => 'Rue du Lac', 'buildingNumber' => '1268', 'postalCode' => '2501', 'city' => 'Biel', 'countryCode' => 'CH'];
        $party = static fn (string $field): Party => new Party(...[...$values, $field => 'x'.$c.'y']);
        $plain = new Party(...$values);

        foreach (['name', 'street', 'buildingNumber', 'postalCode', 'city', 'countryCode', 'addressLine1', 'addressLine2'] as $field) {
            $type = str_starts_with($field, 'addressLine') ? AddressType::COMBINED : AddressType::STRUCTURED;
            foreach (['creditor' => [$party($field), $plain], 'debtor' => [$plain, $party($field)]] as $role => [$creditor, $debtor]) {
                yield "build, {$role}.{$field}" => @Payload::build($type, self::QR_IBAN, $creditor, $debtor, 150000, self::QRR, 'Order');
                yield "create, {$role}.{$field}" => @QrBill::create($type, $creditor, $debtor, self::QR_IBAN, self::IBAN, 150000, self::QRR, 'Order')->qrPayload();
            }
        }

        yield 'build, message' => Payload::build(AddressType::STRUCTURED, self::QR_IBAN, $plain, $plain, 150000, self::QRR, 'Or'.$c.'der');
        yield 'create, message' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, self::QR_IBAN, self::IBAN, 150000, self::QRR, 'Or'.$c.'der')->qrPayload();
        yield 'build, account' => Payload::build(AddressType::STRUCTURED, 'CH44'.$c.'31999123000889012', $plain, $plain, 150000, self::QRR, 'Order');
        yield 'create, account' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, 'CH44'.$c.'31999123000889012', self::IBAN, 150000, self::QRR, 'Order')->qrPayload();
        yield 'build, reference' => Payload::build(AddressType::STRUCTURED, self::QR_IBAN, $plain, $plain, 150000, '2100000000'.$c.'03139471430009017', 'Order');
        yield 'create, reference' => @QrBill::create(AddressType::STRUCTURED, $plain, $plain, self::QR_IBAN, self::IBAN, 150000, '2100000000'.$c.'03139471430009017', 'Order')->qrPayload();
    }

    /**
     * C0, DEL, C1 and the Unicode line and paragraph separators.
     *
     * @return list<string>
     */
    private function controlCharacters(): array
    {
        return array_map(
            static fn (int $code): string => mb_chr($code, 'UTF-8'),
            [...range(0x00, 0x1F), 0x7F, ...range(0x80, 0x9F), 0x2028, 0x2029],
        );
    }
}
