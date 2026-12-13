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

use jonasarts\SwissQrBill\Account\Iban;
use jonasarts\SwissQrBill\Exception\InvalidArgumentException;
use jonasarts\SwissQrBill\Internal\Checksum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The account of a QR-bill: CH and LI IBANs only, 21 characters (IG 2.3, 4.2.2, element
 * `IBAN`), ISO 13616 check digits (FR-MDM FR-9a), QR-IBAN by its IID 30000-31999
 * (FR-MDM FR-9b).
 */
final class IbanTest extends TestCase
{
    /** Seed of the pseudo-random sweeps, fixed so a failure can be reproduced. */
    private const int SEED = 20261212;

    /** Number of pseudo-random IBANs in each sweep. */
    private const int SWEEP_SIZE = 1000;

    private const string ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** FR-MDM FR-9 AK1; also the CH example of the SWIFT IBAN registry. */
    private const string AK1_VALID = 'CH93 0076 2011 6238 5295 7';

    /** The QR-IBAN of the IG examples. */
    private const string IG_QR_IBAN = 'CH44 3199 9123 0008 8901 2';

    /** The LI example of the SWIFT IBAN registry - with letters in the account number. */
    private const string LI_IBAN = 'LI21 0881 0000 2324 013A A';

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function validProvider(): iterable
    {
        yield 'FR-MDM AK1' => [self::AK1_VALID, 'CH9300762011623852957', false];
        yield 'IG QR-IBAN' => [self::IG_QR_IBAN, 'CH4431999123000889012', true];
        yield 'IG IBAN' => ['CH5800791123000889012', 'CH5800791123000889012', false];
        yield 'LI with letters' => [self::LI_IBAN, 'LI21088100002324013AA', false];
        yield 'lower case, tabs and newlines' => ["\tch93 0076\n2011 6238 5295 7 \n", 'CH9300762011623852957', false];
    }

    /**
     * FR-MDM FR-9 AK1: `CH93 0076 2011 6238 5295 7` is accepted; the IG example QR-IBAN
     * `CH44 3199 9123 0008 8901 2` is a QR-IBAN. Whitespace is removed and letters are
     * upper-cased.
     */
    #[DataProvider('validProvider')]
    public function testValidIbansAreAccepted(string $input, string $expected, bool $qrIban): void
    {
        $this->assertTrue(Iban::isValid($input));

        $iban = Iban::fromString($input);
        $this->assertSame($expected, $iban->toString());
        $this->assertSame($qrIban, $iban->isQrIban());
        $this->assertSame(implode(' ', str_split($expected, 4)), $iban->format());
    }

    /**
     * The print form is grouped in fours from the left (IG 2.3, 3.5.4).
     */
    public function testFormatGroupsInFours(): void
    {
        $this->assertSame('CH44 3199 9123 0008 8901 2', Iban::fromString('CH4431999123000889012')->format());
        $this->assertSame('LI21 0881 0000 2324 013A A', Iban::fromString('li21088100002324013aa')->format());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'FR-MDM AK1: last digit wrong' => ['CH93 0076 2011 6238 5295 8', 'IBAN check digits are wrong'];
        yield 'empty' => ['', 'IBAN must be 21 characters long'];
        yield 'whitespace only' => [" \t\n", 'IBAN must be 21 characters long'];
        yield 'DE IBAN (22 characters)' => ['DE89 3704 0044 0532 0130 00', 'IBAN must be 21 characters long'];
        yield 'DE, 21 characters' => ['DE9300762011623852957', 'IBAN must have the country code CH or LI'];
        yield '20 characters' => ['CH930076201162385295', 'IBAN must be 21 characters long'];
        yield '22 characters' => ['CH93007620116238529571', 'IBAN must be 21 characters long'];
        yield 'letter in the check digits' => ['CH9A00762011623852957', 'IBAN must have two check digits, a five-digit institution identification and 12 characters A-Z or 0-9'];
        yield 'letter in the IID' => ['CH930076A011623852957', 'IBAN must have two check digits, a five-digit institution identification and 12 characters A-Z or 0-9'];
        yield 'hyphen' => ['CH93-0076201162385295', 'IBAN must have two check digits, a five-digit institution identification and 12 characters A-Z or 0-9'];
        yield 'umlaut' => ['CH9300762011623852Ä7', 'IBAN must have two check digits, a five-digit institution identification and 12 characters A-Z or 0-9'];
    }

    /**
     * FR-MDM FR-9 AK1: `CH93 0076 2011 6238 5295 8` is rejected; so are other countries,
     * other lengths and letters where the structure requires digits.
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidIbansAreRejected(string $input, string $message): void
    {
        $this->assertFalse(Iban::isValid($input));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Iban::fromString($input);
    }

    /**
     * The QR-IID range is 30000-31999 (FR-MDM FR-9b), swept over every IID from 00000 to
     * 99999 with correct check digits, for CH and LI: exactly 29999 < IID < 32000 is a
     * QR-IBAN, and every one of them is a valid IBAN.
     */
    public function testQrIidRangeIsThirtyThousandToThirtyOneThousandNineHundredNinetyNine(): void
    {
        foreach (['CH', 'LI'] as $country) {
            $qrIbans = 0;

            for ($iid = 0; $iid <= 99999; ++$iid) {
                $iban = Iban::fromString($this->withCheckDigits($country, sprintf('%05d', $iid).'000889012ABC'));

                if ($iban->isQrIban()) {
                    $this->assertTrue($iid >= 30000 && $iid <= 31999, $iban->toString());
                    ++$qrIbans;
                }
            }

            $this->assertSame(2000, $qrIbans, $country);
        }

        // the boundaries of the step's criteria, spelled out
        $this->assertFalse(Iban::fromString($this->withCheckDigits('CH', '29999000889012000'))->isQrIban());
        $this->assertTrue(Iban::fromString($this->withCheckDigits('CH', '30000000889012000'))->isQrIban());
        $this->assertTrue(Iban::fromString($this->withCheckDigits('CH', '31999000889012000'))->isQrIban());
        $this->assertFalse(Iban::fromString($this->withCheckDigits('CH', '32000000889012000'))->isQrIban());
        // FR-MDM FR-9 AK2: IID 12345 is not a QR-IBAN
        $this->assertFalse(Iban::fromString($this->withCheckDigits('CH', '12345000889012000'))->isQrIban());
    }

    /**
     * Only the country codes CH and LI are permitted (IG 2.3, 4.2.2, element IBAN). Swept
     * over all 676 pairs of letters, each with correct check digits for that country.
     */
    public function testOnlyChAndLiAreAccepted(): void
    {
        $accepted = [];

        foreach (range('A', 'Z') as $first) {
            foreach (range('A', 'Z') as $second) {
                $iban = $this->withCheckDigits($first.$second, '00762011623852957');
                $this->assertSame(1, Checksum::mod97(substr($iban, 4).substr($iban, 0, 4)), $iban);

                if (Iban::isValid($iban)) {
                    $accepted[] = $first.$second;
                }
            }
        }

        $this->assertSame(['CH', 'LI'], $accepted);
    }

    /**
     * The length is fixed at 21 (IG 2.3, 4.2.2, element IBAN). Swept over every length from
     * 9 to 40, each value with check digits that are correct for it.
     */
    public function testLengthIsTwentyOne(): void
    {
        for ($length = 9; $length <= 40; ++$length) {
            $iban = $this->withCheckDigits('CH', substr('00762'.str_repeat('0118', 9), 0, $length - 4));
            $this->assertSame($length, \strlen($iban));

            $this->assertSame(21 === $length, Iban::isValid($iban), $iban);
        }
    }

    /**
     * The check digits and the IID are digits, the account number letters or digits
     * (ISO 13616, CH/LI 2!n5!n12!c). Swept over every letter at every position of a valid
     * IBAN, with correct check digits wherever the letter is not one of them: a letter is
     * accepted exactly in positions 10 to 21.
     */
    public function testLettersAreOnlyAcceptedInTheAccountNumber(): void
    {
        $bban = '00762011623852957';

        foreach (range('A', 'Z') as $letter) {
            // positions 3 and 4: the check digits themselves
            $this->assertFalse(Iban::isValid('CH'.$letter.'3'.$bban));
            $this->assertFalse(Iban::isValid('CH9'.$letter.$bban));

            // positions 5 to 21: the BBAN
            for ($i = 0; $i < \strlen($bban); ++$i) {
                $iban = $this->withCheckDigits('CH', substr_replace($bban, $letter, $i, 1));

                $this->assertSame($i >= 5, Iban::isValid($iban), $iban);
            }
        }
    }

    /**
     * Anything but letters and digits is rejected at every position - every byte 0-255 and
     * some multi-byte characters. Whitespace is removed, which leaves 20 characters; a lower
     * case letter is the upper case one, so those two are left out.
     */
    public function testOnlyLettersAndDigitsAreAccepted(): void
    {
        $chars = array_map(chr(...), range(0, 255));
        $chars[] = 'é';
        $chars[] = 'Ä';
        $chars[] = "\u{0663}";
        $chars[] = "\u{FF21}";

        $valid = 'CH9300762011623852957';
        $rejected = 0;

        foreach ($chars as $char) {
            if (1 === preg_match('/^[0-9A-Za-z]$/D', $char)) {
                continue;
            }

            for ($i = 0; $i < \strlen($valid); ++$i) {
                $this->assertFalse(Iban::isValid(substr_replace($valid, $char, $i, 1)), json_encode($char).' at '.$i);
                ++$rejected;
            }
        }

        // (256 - 62 + 4) characters, 21 positions
        $this->assertSame(198 * 21, $rejected);
    }

    /**
     * For an account number, exactly one of the 100 pairs of check digits is valid: 98 - n
     * for n in 0..96 yields 02 to 98 (ISO 13616; ISO 7064 MOD 97-10), so 00, 01 and 99
     * never are - even where they leave the remainder 1 as aliases of 97, 98 and 02. Swept
     * over 1 000 pseudo-random IBANs.
     */
    public function testExactlyOnePairOfCheckDigitsIsValid(): void
    {
        $aliases = 0;

        foreach ($this->randomIbans() as $iban) {
            $valid = [];

            for ($checkDigits = 0; $checkDigits <= 99; ++$checkDigits) {
                $candidate = substr_replace($iban, sprintf('%02d', $checkDigits), 2, 2);

                if (Iban::isValid($candidate)) {
                    $valid[] = $candidate;
                }

                if (\in_array($checkDigits, [0, 1, 99], true) && 1 === Checksum::mod97(substr($candidate, 4).substr($candidate, 0, 4))) {
                    ++$aliases;
                }
            }

            $this->assertSame([$iban], $valid);
        }

        // the alias guard has to be exercised, or it proves nothing
        $this->assertGreaterThan(0, $aliases);
    }

    /**
     * Single-character substitution sweep: for 1 000 pseudo-random IBANs and the examples,
     * every other character A-Z or 0-9 at every position is rejected - with one exception
     * ISO 13616 itself cannot detect. A letter counts as two digits (A = 10 ... Z = 35),
     * so a digit replaced by a letter, or a letter by a digit, lengthens or shortens the
     * number checked, and about one in 97 of those still leaves the remainder 1. The
     * account number (positions 10 to 21) is the only part where that substitution yields
     * a well-formed IBAN; such substitutions are asserted to be exactly the undetected ones.
     */
    public function testEverySingleCharacterSubstitutionIsDetected(): void
    {
        $ibans = $this->randomIbans();
        $ibans[] = 'CH9300762011623852957';
        $ibans[] = 'CH4431999123000889012';
        $ibans[] = 'LI21088100002324013AA';

        $checked = 0;
        $undetectable = 0;

        foreach ($ibans as $iban) {
            for ($position = 0; $position < 21; ++$position) {
                foreach (str_split(self::ALPHABET) as $char) {
                    if ($char === $iban[$position]) {
                        continue;
                    }

                    $altered = substr_replace($iban, $char, $position, 1);
                    ++$checked;

                    if (!Iban::isValid($altered)) {
                        continue;
                    }

                    // the only undetectable substitution: digit for letter or letter for digit
                    // in the account number
                    $this->assertGreaterThanOrEqual(9, $position, sprintf('%s (from %s) was accepted', $altered, $iban));
                    $this->assertNotSame(ctype_digit($char), ctype_digit($iban[$position]), sprintf('%s (from %s) was accepted', $altered, $iban));
                    ++$undetectable;
                }
            }
        }

        $this->assertSame(\count($ibans) * 21 * 35, $checked);
        // the exception has to occur in the sweep, or the assertion on it proves nothing -
        // and it stays the rare exception
        $this->assertGreaterThan(0, $undetectable);
        $this->assertLessThan($checked / 50, $undetectable);
        // one such case, spelled out: FR-MDM AK1 with "2" at position 14 replaced by "T" (29)
        $this->assertTrue(Iban::isValid('CH93007620116T3852957'));
    }

    /**
     * The library's own IBAN check agrees with the examples' check digits: computed with
     * {@see withCheckDigits()}, each example comes out unchanged - so the sweeps above build
     * their IBANs the way the standard does.
     */
    public function testCheckDigitHelperReproducesTheExamples(): void
    {
        $this->assertSame('CH9300762011623852957', $this->withCheckDigits('CH', '00762011623852957'));
        $this->assertSame('CH4431999123000889012', $this->withCheckDigits('CH', '31999123000889012'));
        $this->assertSame('LI21088100002324013AA', $this->withCheckDigits('LI', '088100002324013AA'));
    }

    /**
     * The IBAN of a country and BBAN with its check digits: 98 minus the remainder modulo 97
     * of BBAN, country code and "00" (ISO 13616; ISO 7064 MOD 97-10).
     */
    private function withCheckDigits(string $country, string $bban): string
    {
        return sprintf('%s%02d%s', $country, 98 - Checksum::mod97($bban.$country.'00'), $bban);
    }

    /**
     * 1 000 pseudo-random CH and LI IBANs, the same in every run: a five-digit IID and an
     * account number of digits with, in every other IBAN, letters mixed in.
     *
     * @return list<string>
     */
    private function randomIbans(): array
    {
        $random = new Randomizer(new Mt19937(self::SEED));
        $ibans = [];

        for ($n = 0; $n < self::SWEEP_SIZE; ++$n) {
            $bban = sprintf('%05d', $random->getInt(0, 99999));

            for ($i = 0; $i < 12; ++$i) {
                $bban .= self::ALPHABET[$random->getInt(0, 0 === $n % 2 ? 9 : 35)];
            }

            $ibans[] = $this->withCheckDigits(0 === $n % 3 ? 'LI' : 'CH', $bban);
        }

        return $ibans;
    }
}
