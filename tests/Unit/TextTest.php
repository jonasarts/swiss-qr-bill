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

use jonasarts\SwissQrBill\Validation\Field;
use jonasarts\SwissQrBill\Validation\Text;
use jonasarts\SwissQrBill\Validation\Validator;
use jonasarts\SwissQrBill\Validation\Violation;
use PHPUnit\Framework\TestCase;

/**
 * Text::normalize(), the clean-up an application runs at data entry (OQ-QB1).
 */
final class TextTest extends TestCase
{
    public function testExamples(): void
    {
        $this->assertSame('Rue du Lac 1268', Text::normalize("  Rue du Lac\r\n1268\t "));
        $this->assertSame('a b', Text::normalize("a \t\n b"));
        $this->assertSame('', Text::normalize(" \r\n\t "));
        $this->assertSame('Zürich', Text::normalize('Zürich'));
    }

    /**
     * Only CR, LF, TAB and the blank are touched: a no-break space, other control
     * characters and invalid UTF-8 stay for the strict check to report.
     */
    public function testNothingElseIsChanged(): void
    {
        $this->assertSame("a\u{00A0}\u{00A0}b", Text::normalize("a\u{00A0}\u{00A0}b"));
        $this->assertSame("\x0Ba\x00", Text::normalize("\x0Ba\x00"));
        $this->assertSame("Z\xFCrich", Text::normalize("Z\xFCrich"));
    }

    /**
     * Swept over every string of up to five characters from {a, ä, blank, CR, LF, TAB}:
     * the result has no CR, LF or TAB, no run of blanks and no blank at either end, keeps
     * every other character in order, is stable when normalised again, and never breaks
     * the "line_break" check.
     */
    public function testTheResultIsAlwaysClean(): void
    {
        $alphabet = ['a', 'ä', ' ', "\r", "\n", "\t"];
        $values = [''];
        for ($length = 1; $length <= 5; ++$length) {
            $next = [];
            foreach ($values as $value) {
                if (mb_strlen($value) === $length - 1) {
                    foreach ($alphabet as $character) {
                        $next[] = $value.$character;
                    }
                }
            }

            $values = [...$values, ...$next];
        }

        $this->assertCount(1 + 6 + 36 + 216 + 1296 + 7776, $values);

        foreach ($values as $value) {
            $normalized = Text::normalize($value);
            $label = json_encode($value, \JSON_THROW_ON_ERROR);

            $this->assertDoesNotMatchRegularExpression('/[\r\n\t]|  |^ | $/', $normalized, $label);
            $this->assertSame(preg_replace('/[ \r\n\t]/', '', $value), str_replace(' ', '', $normalized), $label);
            $this->assertSame($normalized, Text::normalize($normalized), $label);

            foreach (Validator::field(Field::MESSAGE, $normalized) as $violation) {
                $this->assertNotSame(Violation::LINE_BREAK, $violation->code, $label);
            }
        }
    }
}
