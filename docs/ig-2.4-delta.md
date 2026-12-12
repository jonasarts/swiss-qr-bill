IG QR-bill 2.4 against 2.3
==========================

The library cites the SIX *Swiss Implementation Guidelines for the QR-bill* **2.3**
(version of 20.11.2023, valid from 21 November 2025). Version **2.4** (24.02.2026) is
valid from 14 November 2026; 2.3 stays valid until November 2027. This page lists every
change of 2.4 against 2.3 and whether it applies to the bills this library builds, in CHF
and EUR (prerequisite QB, QB.5 §4.6).

Sources: the English PDFs `ig-qr-bill-v2.3-en.pdf` and `ig-qr-bill-v2.4-en.pdf` from
six-group.com (*Download Centre*, QR-bill), compared through the 2.4 revision history
and a word-by-word comparison of chapter 4 ("Swiss QR Code database"). Checked on
2026-12-12.

**Result: no change of 2.4 requires a change to this library for CHF bills.** For EUR
bills, which the library accepts too, 2.4 adds one rule, implemented: "For invoicing in
euros (EUR), only the combination IBAN/SCOR reference and IBAN/unstructured message is
possible." (2.4, "Change control", p. 4) - the strict mode rejects a QR reference in EUR
(row 2). This rule holds beyond November 2027, when EUR moves to SEPA Credit Transfer.

| # | Change in 2.4 (chapter) | Applies to bills of this package | Action |
|---|---|---|---|
| 1 | Impact of the discontinuation of euroSIC; QR-bills in EUR are processed as SEPA Credit Transfers by November 2027 at the latest; note on SEPA CT and the elements it does not transmit - the ultimate debtor's address and the unstructured message next to a structured reference are not forwarded for EUR (General notes, 1.1, 4.2.2, 4.3.3, 5.1.3) | EUR only - a note, not a prohibition: the address and the message "will not be forwarded" / their transfer "is not guaranteed" | both are still accepted and encoded for EUR - rejecting data that may still be forwarded would be stricter than the IG; `Validator::notices()` returns a hint (`eur_debtor_address`, `eur_message_with_reference`) for the UI |
| 2 | QR-IBAN and QR reference exclusively for CHF; the Creditor Reference for CHF and EUR (2.8, 2.10, 2.12, 4.2.2 `Ref`, 4.3.2) | yes, for EUR | implemented: the strict mode reports a QR reference in EUR as `reference` (`Validator`); CHF unchanged |
| 3 | `PstCd` and `TwnNm` of the creditor marked "D*": "Due to the obligation to provide a structured address, the element must always be supplied." (4.2.2; also 5.2) | yes | none - already required since 2.3, 4.3.1 ("'Postal code', 'Town' and 'Country' must be filled in"); strict mode reports `required` |
| 4 | Status "A" (additional) redefined: lines are omitted if unused, are not relevant for payment processing, and "QR-bills with errors in lines with status A may not be rejected"; status "B" removed (4.2.1, Table 7) | no - the library never fills billing information (`StrdBkgInf`) or alternative procedures (`AltPmt`) | none |
| 5 | Romansh as an additional correspondence language, incl. the "DO NOT USE FOR PAYMENT" text "BETG DUVRAR PER IL PAJAMENT" (3.2, 4.4, Annex C) | no - labels and texts are rendered by the consumer | none |
| 6 | Clarification of the versioning of the guidelines (1.3) | no | none - the `Version` element stays "0200" (4.2.2) |
| 7 | Various clarifications and textual corrections without substantive change (3.1, 3.5.4, 3.5.5, 3.6.2, 4.1.4, 4.2.2, 5.1.2) - e.g. "(carriage return)"/"(line feed)" spelt out in 4.1.4, the debtor group named "Payable by (name/address)" | no | none |
| 8 | "Field" replaced by "line" throughout, without substantive change (4, 5, annexes) | no | none |
| 9 | Responsibility for the syntax definition of "Billing information" taken over by SIX (Annex D) | no | none |
| 10 | Adjustment of "Legal and protection of the QR-bill", addition to the list of documents (General notes) | no | none |

Editorial details found in the comparison, all without technical effect:

- **Character set (4.1.1) unchanged.** 2.4 lists the same ranges as 2.3: Basic Latin
  U+0020-U+007E, Latin-1 Supplement U+00A0-U+00FF, Latin Extended-A U+0100-U+017F,
  Ș ș Ț ț U+0218-U+021B and € U+20AC. 2.3 printed the glyph "Ț" for U+021B
  ("LATIN SMALL LETTER T WITH COMMA BELOW"); 2.4 corrects the glyph to "ț". The code
  points are identical, so `Charset` is unaffected.
- **Field lengths, amount range and currency values (4.2.2) unchanged**: name and street
  70, building number 16, postal code 16, town 35, message 140; amount 0.01 to
  999 999 999.99; CHF and EUR.
- 2.4's note under the `Version` element reads "only the version designation '200'"
  where 2.3 read "'0200'"; the field definition itself still says fixed value "0200"
  for version 2.0. Read as a typo; the library keeps "0200".
