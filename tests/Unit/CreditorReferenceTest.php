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
use jonasarts\SwissQrBill\Internal\Checksum;
use jonasarts\SwissQrBill\Reference\CreditorReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The Creditor Reference (SCOR) per ISO 11649: generation, validation and print form
 * (IG 2.3, 4.2.2, element `Ref`; 2.12.2; FR-INV BR-15).
 */
final class CreditorReferenceTest extends TestCase
{
    /** Seed of the pseudo-random sweeps, fixed so a failure can be reproduced. */
    private const int SEED = 20261212;

    /** Number of pseudo-random references in each sweep. */
    private const int SWEEP_SIZE = 1000;

    private const string ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function specExampleProvider(): iterable
    {
        yield 'FR-INV BR-15' => ['12026000042', 'RF3712026000042'];
        yield 'ISO 11649 example' => ['539007547034', 'RF18539007547034'];
        yield 'lower case is upper-cased' => ['abc123', 'RF47ABC123'];
    }

    #[DataProvider('specExampleProvider')]
    public function testSpecExamplesAreGenerated(string $payload, string $expected): void
    {
        $this->assertSame($expected, CreditorReference::generate($payload));
        $this->assertTrue(CreditorReference::isValid($expected));
    }

    /**
     * The payload has 1 to 21 characters (ISO 11649; IG 2.3, 4.2.2, element Ref: up to 25
     * characters in all). Swept over every length from 0 to 25.
     */
    public function testPayloadLengthIsOneToTwentyOne(): void
    {
        for ($length = 0; $length <= 25; ++$length) {
            $payload = substr(str_repeat('1A', 13), 0, $length);

            try {
                $reference = CreditorReference::generate($payload);
                $this->assertTrue($length >= 1 && $length <= 21, sprintf('payload of %d characters was accepted', $length));
                $this->assertSame($length + 4, \strlen($reference));
                $this->assertTrue(CreditorReference::isValid($reference));
            } catch (InvalidArgumentException $e) {
                $this->assertFalse($length >= 1 && $length <= 21, sprintf('payload of %d characters was rejected', $length));
                $this->assertSame('Creditor Reference payload must be 1 to 21 characters A-Z or 0-9', $e->getMessage());
            }
        }
    }

    /**
     * Only A-Z and 0-9 (lower case upper-cased) are allowed in the payload (ISO 11649).
     * Swept over all 256 bytes and some multi-byte characters at every position of a valid
     * payload; the trailing newline matters - "$" also matches before one.
     */
    public function testOnlyAlphanumericCharactersAreAccepted(): void
    {
        $chars = array_map(chr(...), range(0, 255));
        $chars[] = 'é';
        $chars[] = 'ß';
        $chars[] = "\u{0663}";
        $chars[] = "\u{FF21}";

        $valid = '12026000042';
        $rejected = 0;

        foreach ($chars as $char) {
            $allowed = 1 === preg_match('/^[0-9A-Za-z]$/D', $char);

            for ($i = 0; $i <= \strlen($valid); ++$i) {
                $value = substr($valid, 0, $i).$char.substr($valid, $i);

                try {
                    $reference = CreditorReference::generate($value);
                    $this->assertTrue($allowed, sprintf('%s was accepted', json_encode($value)));
                    $this->assertSame(strtoupper($value), substr($reference, 4));
                    $this->assertTrue(CreditorReference::isValid($reference));
                } catch (InvalidArgumentException $e) {
                    $this->assertFalse($allowed, sprintf('%s was rejected', json_encode($value)));
                    $this->assertSame('Creditor Reference payload must be 1 to 21 characters A-Z or 0-9', $e->getMessage());
                    ++$rejected;
                }
            }
        }

        // (256 - 62 + 4) characters, 12 positions
        $this->assertSame(198 * 12, $rejected);
    }

    /**
     * For a payload, exactly one of the 100 pairs of check digits is valid: 98 - n for n in
     * 0..96 yields 02 to 98 (ISO 7064 MOD 97-10), so RF00, RF01 and RF99 never are - even
     * where they leave the remainder 1 as aliases of 97, 98 and 02. Swept over 1 000
     * pseudo-random payloads.
     */
    public function testExactlyOnePairOfCheckDigitsIsValid(): void
    {
        $aliases = 0;

        foreach ($this->randomReferences() as [$payload, $reference]) {
            $valid = [];

            for ($checkDigits = 0; $checkDigits <= 99; ++$checkDigits) {
                $candidate = sprintf('RF%02d%s', $checkDigits, $payload);

                if (CreditorReference::isValid($candidate)) {
                    $valid[] = $candidate;
                }

                if (\in_array($checkDigits, [0, 1, 99], true) && 1 === Checksum::mod97($payload.substr($candidate, 0, 4))) {
                    ++$aliases;
                }
            }

            $this->assertSame([$reference], $valid, $payload);
        }

        // the alias guard has to be exercised, or it proves nothing
        $this->assertGreaterThan(0, $aliases);
    }

    /**
     * Round trip: 1 000 pseudo-random payloads (seeded) - each generated reference is "RF",
     * two check digits and the payload, and valid.
     */
    public function testGeneratedReferencesAreValid(): void
    {
        foreach ($this->randomReferences() as [$payload, $reference]) {
            $this->assertMatchesRegularExpression('/^RF(0[2-9]|[1-8][0-9]|9[0-8])'.$payload.'$/D', $reference);
            $this->assertTrue(CreditorReference::isValid($reference), $reference);
            $this->assertTrue(CreditorReference::isValid(strtolower($reference)), $reference);
            $this->assertTrue(CreditorReference::isValid(CreditorReference::format($reference)), $reference);
        }
    }

    /**
     * Single-error sweep: for each of 1 000 generated references, every transposition of two
     * adjacent, different characters is detected (ISO 7064 MOD 97-10) - with one exception
     * the standard itself cannot detect. A letter counts as two digits (A = 10 ... Z = 35),
     * so "B1" and "1B" both read "111", "M2" and "2M" "222", "X3" and "3X" "333": the number
     * checked is the same. Those transpositions are asserted to be exactly the undetected
     * ones.
     */
    public function testEveryAdjacentTranspositionIsDetected(): void
    {
        $checked = 0;
        $undetectable = 0;

        foreach ($this->randomReferences() as [, $reference]) {
            for ($position = 0; $position < \strlen($reference) - 1; ++$position) {
                $pair = substr($reference, $position, 2);

                if ($pair[0] === $pair[1]) {
                    continue;
                }

                $altered = substr_replace($reference, strrev($pair), $position, 2);
                ++$checked;

                // ISO 11649 letters: the same digit string either way round
                if ($position >= 4 && \in_array($pair, ['B1', '1B', 'M2', '2M', 'X3', '3X'], true)) {
                    $this->assertTrue(CreditorReference::isValid($altered), sprintf('%s (from %s)', $altered, $reference));
                    ++$undetectable;

                    continue;
                }

                $this->assertFalse(CreditorReference::isValid($altered), sprintf('%s (from %s) was accepted', $altered, $reference));
            }
        }

        $this->assertGreaterThan(10 * self::SWEEP_SIZE, $checked);
        // the exception has to occur in the sweep, or the assertion on it proves nothing
        $this->assertGreaterThan(0, $undetectable);
    }

    /**
     * Whitespace and case are ignored by isValid(); normalize() removes the one and
     * upper-cases the other, format() groups the result in fours from the left
     * (IG 2.3, 3.5.4).
     */
    public function testNormalizeAndFormat(): void
    {
        $this->assertSame('RF3712026000042', CreditorReference::normalize(" rf37 1202\t6000 042\n"));
        $this->assertTrue(CreditorReference::isValid(" rf37 1202\t6000 042\n"));
        $this->assertSame('RF37 1202 6000 042', CreditorReference::format('RF3712026000042'));
        $this->assertSame('RF18 5390 0754 7034', CreditorReference::format('rf18 539007547034'));
        $this->assertSame('', CreditorReference::format(''));
    }

    /**
     * The shortest (5) and longest (25) references are valid; 26 characters are not, even
     * with check digits that leave the remainder 1 (ISO 11649).
     */
    public function testTotalLengthIsFiveToTwentyFive(): void
    {
        $this->assertTrue(CreditorReference::isValid(CreditorReference::generate('1')));
        $this->assertSame(5, \strlen(CreditorReference::generate('1')));
        $this->assertSame(25, \strlen(CreditorReference::generate(str_repeat('9', 21))));

        $payload = str_repeat('9', 22);
        $tooLong = sprintf('RF%02d%s', 98 - Checksum::mod97($payload.'RF00'), $payload);
        $this->assertSame(1, Checksum::mod97($payload.substr($tooLong, 0, 4)));
        $this->assertFalse(CreditorReference::isValid($tooLong));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'RF only' => ['RF'];
        yield 'no payload' => ['RF37'];
        yield 'RF00 with wrong check digits' => ['RF0012026000042'];
        yield 'wrong check digits' => ['RF3812026000042'];
        yield 'one payload digit changed' => ['RF3712026000043'];
        yield 'hyphen' => ['RF3712026-00042'];
        yield 'other prefix' => ['RX3712026000042'];
        yield 'letter as check digit' => ['RF3A12026000042'];
        yield 'QR reference' => ['210000000003139471430009017'];
        yield 'trailing newline' => ["RF3712026000042\n1"];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidReferencesAreRejected(string $reference): void
    {
        $this->assertFalse(CreditorReference::isValid($reference));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPayloadProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'hyphen' => ['12026-000042'];
        yield '22 characters' => [str_repeat('A', 22)];
        yield 'blank' => ['12026 000042'];
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayloadsAreRejected(string $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Creditor Reference payload must be 1 to 21 characters A-Z or 0-9');

        CreditorReference::generate($payload);
    }

    /**
     * 1 000 pseudo-random payloads of 1-21 characters A-Z and 0-9, the same in every run,
     * with their references.
     *
     * @return list<array{string, string}>
     */
    private function randomReferences(): array
    {
        $random = new Randomizer(new Mt19937(self::SEED));
        $references = [];

        for ($n = 0; $n < self::SWEEP_SIZE; ++$n) {
            $payload = '';
            $length = $random->getInt(1, 21);

            for ($i = 0; $i < $length; ++$i) {
                $payload .= self::ALPHABET[$random->getInt(0, 35)];
            }

            $references[] = [$payload, CreditorReference::generate($payload)];
        }

        return $references;
    }
}
