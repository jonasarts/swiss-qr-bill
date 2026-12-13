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

use jonasarts\SwissQrBill\Internal\Iso3166;
use jonasarts\SwissQrBill\Validation\Field;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\TestCase;

/**
 * Validator::field(), what an application calls at data entry (OQ-QB1: FR-CON BR-2a,
 * FR-MDM FR-9j), against the Implementation Guidelines 2.3, 4.1 and 4.2.2.
 */
final class FieldValidationTest extends TestCase
{
    /**
     * IG 2.3, 4.2.2: the maximum lengths, written out from the table.
     */
    private const array LIMITS = [
        'name' => 70,
        'street' => 70,
        'building_number' => 16,
        'postal_code' => 16,
        'city' => 35,
        'message' => 140,
    ];

    /**
     * Swept over every length from 0 to limit + 2, per field and for one-, two- and
     * three-byte characters: the limit passes, limit + 1 fails with "too_long". Characters
     * are counted, not bytes - "ä" and "€" are one each.
     */
    public function testTheLengthLimitIsCountedInCharacters(): void
    {
        foreach (Field::cases() as $field) {
            $limit = self::LIMITS[$field->value] ?? null;
            $this->assertSame($limit, $field->maxLength(), $field->value);
            if (null === $limit) {
                continue;
            }

            foreach (['a', 'ä', '€', 'Ș'] as $character) {
                for ($length = 1; $length <= $limit + 2; ++$length) {
                    $violations = Validator::field($field, str_repeat($character, $length));
                    $label = sprintf('%s, %d × %s', $field->value, $length, $character);

                    if ($length <= $limit) {
                        $this->assertSame([], $violations, $label);
                    } else {
                        $this->assertCount(1, $violations, $label);
                        $this->assertSame(Violation::TOO_LONG, $violations[0]->code, $label);
                        $this->assertSame($field->value, $violations[0]->field, $label);
                        $this->assertSame($limit + 1, $violations[0]->position, $label);
                    }
                }
            }
        }
    }

    /**
     * Swept over every C0 and C1 control character and DEL, at every position of a short
     * value: CR, LF and TAB are "line_break", every other control "charset" - each with
     * the position of the first one.
     */
    public function testControlCharactersAreReportedWithTheirPosition(): void
    {
        foreach ([...range(0x00, 0x1F), ...range(0x7F, 0x9F)] as $codePoint) {
            $control = mb_chr($codePoint, 'UTF-8');
            $expected = in_array($codePoint, [0x09, 0x0A, 0x0D], true) ? Violation::LINE_BREAK : Violation::CHARSET;

            foreach ([Field::NAME, Field::STREET, Field::BUILDING_NUMBER, Field::POSTAL_CODE, Field::CITY, Field::MESSAGE] as $field) {
                for ($position = 1; $position <= 4; ++$position) {
                    $value = mb_substr('Bern', 0, $position - 1).$control.mb_substr('Bern', $position - 1);
                    $violations = Validator::field($field, $value);
                    $label = sprintf('U+%04X at %d in %s', $codePoint, $position, $field->value);

                    $this->assertCount(1, $violations, $label);
                    $this->assertSame($expected, $violations[0]->code, $label);
                    $this->assertSame($position, $violations[0]->position, $label);
                }
            }
        }
    }

    /**
     * A Cyrillic name (QB.5 §6): "charset" at the first offending character, counted in
     * characters, with the number of such characters in the detail.
     */
    public function testACyrillicNameIsOutsideTheCharacterSet(): void
    {
        $violations = Validator::field(Field::NAME, 'Müller Иван');

        $this->assertCount(1, $violations);
        $this->assertSame(Violation::CHARSET, $violations[0]->code);
        $this->assertSame(8, $violations[0]->position);
        $this->assertStringContainsString('U+0418', $violations[0]->detail);
        $this->assertStringContainsString('4 such characters', $violations[0]->detail);
    }

    /**
     * The checks run to the end: one value can break line, character set and length at
     * once, and reports each, in that order.
     */
    public function testOneValueReportsEveryBreach(): void
    {
        $violations = Validator::field(Field::CITY, "Bern\nИ".str_repeat('x', 40));

        $this->assertSame(
            [[Violation::LINE_BREAK, 5], [Violation::CHARSET, 6], [Violation::TOO_LONG, 36]],
            array_map(static fn (Violation $violation): array => [$violation->code, $violation->position], $violations),
        );
    }

    /**
     * Name, postal code, town and country are required (IG 2.3, 4.2.2; 4.3.1); a value of
     * blanks only counts as empty, as blank-filling is not permitted (4.1.3). Street,
     * building number (FR-MDM D17) and message may stay empty.
     */
    public function testRequiredFieldsMustBeFilled(): void
    {
        $required = [Field::NAME, Field::POSTAL_CODE, Field::CITY, Field::COUNTRY];

        foreach (Field::cases() as $field) {
            $this->assertSame(in_array($field, $required, true), $field->isRequired(), $field->value);

            foreach (['', ' ', '   '] as $value) {
                $violations = Validator::field($field, $value);
                $label = sprintf('%s "%s"', $field->value, $value);

                if (!$field->isRequired()) {
                    $this->assertSame([], $violations, $label);
                    continue;
                }

                $this->assertCount(1, $violations, $label);
                $this->assertSame(Violation::REQUIRED, $violations[0]->code, $label);
                $this->assertNull($violations[0]->position, $label);
            }
        }
    }

    /**
     * Swept over every pair of ASCII letters in both cases: a country passes exactly if it
     * is an assigned ISO 3166-1 alpha-2 code as encoded, upper case (IG 2.3, 4.2.2,
     * `Ctry`) - "XX" (QB.5 §6), user-assigned and reserved codes fail.
     */
    public function testTheCountryMustBeAnAssignedCode(): void
    {
        $passed = [];
        foreach (range('A', 'Z') as $first) {
            foreach (range('A', 'Z') as $second) {
                foreach ([$first.$second, strtolower($first.$second)] as $code) {
                    $violations = Validator::field(Field::COUNTRY, $code);
                    if ([] === $violations) {
                        $passed[] = $code;
                    } else {
                        $this->assertSame(Violation::COUNTRY, $violations[0]->code, $code);
                    }
                }
            }
        }

        $this->assertSame(Iso3166::all(), $passed);
        $this->assertCount(249, $passed);

        foreach (['CH', 'LI', 'DE', 'FR', 'IT', 'AT'] as $code) {
            $this->assertContains($code, $passed);
        }

        foreach (['XX', 'XK', 'EU', 'UK', 'ZZ', 'AC', 'CHE', 'C', ' CH', 'CH ', "C\nH", 'ÇH'] as $code) {
            $this->assertSame(Violation::COUNTRY, Validator::field(Field::COUNTRY, $code)[0]->code, $code);
        }
    }
}
