Differences to sprain/swiss-qr-bill
===================================

`tests/Unit/Differential/PayloadDifferentialTest.php` (PHPUnit group `differential`,
part of `composer test`) builds a matrix of bills with this library in strict mode and
with [sprain/swiss-qr-bill](https://github.com/sprain/php-swiss-qr-bill) 5.5
(`require-dev` only, used through its public API; no code taken from it) and compares
the payloads after normalising the line separator only.

Where both libraries build a bill, the payloads are identical but for D1. Every other
difference below is deliberate. Each one names the rule of the SIX *Swiss Implementation
Guidelines QR-bill* (IG 2.3; IG 2.4 where noted) that our behaviour follows. The test
asserts each of these differences, so a new sprain release that changes one of them turns
the test red.

Checked against sprain/swiss-qr-bill v5.5.1 on 2026-12-12.

Summary
-------

| Id | Data | This library (strict) | sprain 5.5 |
|---|---|---|---|
| D1 | every bill | writes the three unused status-A elements after `EPD` as empty lines (34 lines) | omits them (31 lines) |
| D2 | a character outside the character set | rejects, `charset` | strips the character |
| D3 | CR, LF or TAB in a field | rejects, `line_break` | replaces it with a blank |
| D4 | leading, trailing or repeated blanks | keeps them | trims and collapses them |
| D5 | IBAN in lower case | upper-cases and accepts it | rejects |
| D6 | country code or currency in lower case | rejects, `country` / `currency` | upper-cases and accepts |
| D7 | amount 0.00 | rejects, `amount` | writes `0.00` |
| D8 | QR reference with a wrong check digit or of zeros only | rejects, `reference` | accepts |
| D9 | QR reference in EUR | rejects, `reference` | accepts |
| D10 | combined address type K | rejects, `address_type` | not available |
| D11 | message longer than 140 characters | rejects, `too_long` | accepts and encodes it |
| D12 | Creditor Reference in lower case | upper-cases and accepts it | writes it as entered |

Same result in both libraries: the lengths of the address fields, missing required fields, unassigned
country codes, currencies other than CHF and EUR, amounts below zero or above
999 999 999.99, invalid Creditor References, a reference type that does not fit the
account, invalid or non-CH/LI IBANs (all rejected); whitespace in the IBAN and the
reference (removed); an empty debtor (seven empty lines in strict mode). The lenient mode
(deprecated) writes `S` and `CH` for an empty debtor, as `tcpdf2-bundle` 8.5.1 did. The
differential test covers only the strict mode.

Differences
-----------

### D1 Trailing status-A elements after the trailer

Our payload always has 34 lines. The billing information (`StrdBkgInf`) and both
alternative procedures (`AltPmt`) follow the trailer `EPD` as empty lines. sprain ends
the payload with `EPD` when these elements are not used.

IG 2.3 and 2.4, 4.1.4 allow omitting status-A elements: "These are omitted if they are
not used, and no further subsequent [element/line] is used". Every example of IG 2.3 and
2.4, Annex A (Tables 17–22) delivers them as empty lines, though. IG 2.4, 4.2.1 adds
that status-A lines "are not relevant for payment processing" and that bills with errors
in them "may not be rejected". Both forms are valid.
We keep the 34 lines because:

* our payload then matches the IG examples byte for byte
  (`tests/Unit/SixSamplesTest.php`);
* it is the payload of `tcpdf2-bundle` 8.5.1, whose lenient mode must stay bit-identical
  (E-QB4).

The test asserts that every one of our payloads ends with `EPD` and three empty lines,
and removes them before the comparison.

### D2 Characters outside the character set

A character outside IG 2.3, 4.1.1 (for example Cyrillic, an emoji, the en dash `–`, the
typographic apostrophe `’`) makes the strict mode report `charset` with the position of
the character. sprain validates no character set: when it creates the QR code it strips
every unsupported character from the text, so `Ivan Иванов` is encoded as `Ivan `.

Our reason is E-QB4: the strict mode never changes data. A name that loses letters on
its way to the bank is a defect the user must see at data entry (OQ-QB1: FR-CON BR-2a,
FR-MDM FR-9j). `Text::normalize()` does not strip or replace characters either.
Replacing them is the application's decision.

### D3 Line breaks and tabs

CR, LF and TAB in any field are reported as `line_break` (IG 2.3, 4.1.4: CR/LF separate
the elements; 4.1.1: TAB is outside the set). sprain replaces each with a blank and
collapses the blanks. Same reason as D2. The application calls `Text::normalize()` at
data entry, which makes the same replacement visible to the user. Without the checks
(lenient mode, `Payload::build()`) we write each run of control characters as one blank
too, so no value breaks a line of the payload (since 1.0.1).

### D4 Blanks

The strict mode keeps leading, trailing and repeated blanks as given. sprain trims every
value and collapses runs of blanks. The IG does not prohibit blanks inside a value. IG
2.3, 4.1.3 prohibits only blank-filling, which the strict mode reports as `required`
for a mandatory field that holds blanks only. Changing the value is again the
application's step (`Text::normalize()`, E-QB4).

### D5 IBAN in lower case

The strict mode accepts `ch58…`, removes whitespace and encodes the IBAN in upper case.
This is the form in which IG 2.3, 4.2.2, `IBAN` defines it ("Fixed length: 21
alphanumeric characters"). Whitespace removal is the same normalisation sprain applies.
sprain rejects the lower-case IBAN (Symfony's IBAN constraint). The encoded payload is
the same as for the upper-case IBAN, so no invalid value reaches the QR code.

### D6 Country code and currency in lower case

`ch` and `chf` are reported as `country` and `currency`. IG 2.3, 4.2.2, `Ctry` takes
the two-letter code of ISO 3166-1, which is upper case. `Ccy` permits "CHF and EUR".
sprain upper-cases both and accepts them. Strict mode changes no data (E-QB4).
`Party::structured()` upper-cases the country code when the party is built, so only a
party built with the constructor reaches the strict mode in lower case.

### D7 Amount 0.00

The strict mode rejects an amount of 0 (IG 2.3, 4.2.2, `Amt`: "The amount must be
between CHF/EUR 0.01 and 999,999,999.99"). `null` is the open amount. sprain accepts 0
and writes `0.00`.

**Open (PO):** IG 2.4, 4.4 describes the notification "DO NOT USE FOR PAYMENT", which
carries the amount 0.00. The strict mode can therefore not produce such a notification.
Whether the library should support it (for example as an explicit option) is a PO
decision and is not made here. Until then the strict mode follows the range of 4.2.2.

### D8 QR reference check digit and zeros

The strict mode checks the Modulo 10 recursive check digit of a QR reference (IG 2.3,
4.2.2, `Ref`; Annex B) and rejects a reference of zeros only (FR-INV BR-15). sprain
checks only that a QR reference has 27 alphanumeric characters. It accepts
`210000000003139471430009018` (wrong check digit) and 27 zeros.

### D9 QR reference in EUR

The strict mode rejects a QR reference in EUR as `reference`. IG 2.4, "Change control":
"For invoicing in euros (EUR), only the combination IBAN/SCOR reference and
IBAN/unstructured message is possible"; also 2.10, 2.12.1 and 4.2.2 `Ref`. sprain 5.5
follows IG 2.3 here and accepts a QR-IBAN with a QR reference in EUR.

Bills in EUR with a Creditor Reference or without a reference are built identically by
both libraries, with and without debtor and message. The hints of `Validator::notices()`
(`eur_debtor_address`, `eur_message_with_reference`) do not change the payload.

### D10 Combined address type K

The strict mode rejects address type K as `address_type`. IG 2.3, 4.2.2, `AdrTp` allows
only `S` since 21 November 2025 (revision history 2.3; E-QB3). sprain 5 has no combined
address at all, so it cannot build such a bill. Only our deprecated lenient mode still
writes type K, for documents that already exist.

### D11 Message longer than 140 characters

The strict mode reports a message (unstructured message, `Ustrd`) of more than 140
characters as `too_long` (IG 2.3, 4.2.2, `Ustrd`: "Maximum 140 characters permitted"). sprain
declares the same limit on its additional information, but its bill does not validate
that element. A message of 141 characters is therefore encoded unchanged, and the
payload breaks the IG. This looks like a sprain defect. We follow the IG.

### D12 Creditor Reference in lower case

The strict mode accepts `rf18 5390 0754 7034`, removes whitespace and encodes and prints
the Creditor Reference in upper case, `RF18539007547034`. ISO 11649 defines the prefix as
"RF" and compares the letters regardless of case, and `CreditorReference::isValid()`
accepts the reference in either case; like the IBAN (D5), it is brought into the form in
which it is encoded (IG 2.3, 4.2.2, `Ref`). sprain accepts it as well but writes it as
entered. Up to 1.0.1 the strict mode did the same.
