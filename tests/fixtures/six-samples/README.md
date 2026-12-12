SIX sample payloads
===================

The QR code content of the example bills that SIX publishes in the
*Swiss Implementation Guidelines for the QR-bill*, transcribed by hand from the
data tables:

| Files | Source |
|---|---|
| `ig-2.3-example-1.txt` … `-6.txt` | IG QR-bill **2.3** (document dated 20.11.2023, valid from 21.11.2025), Annex A, Tables 17–22 |
| `ig-2.4-example-1.txt` … `-6.txt` | IG QR-bill **2.4** (valid from 14.11.2026), Annex A, Tables 17–22 |

Source: SIX Interbank Clearing, English PDFs from six-group.com, retrieved
2026-12-12. Transcribed on 2026-12-12 for QB.6.

Transcription rules:

* One file per example, one element per line, in the order of IG 4.2.2.
* The line separator is LF. The IG examples use CR + LF (`¶`) and allow LF alone
  (Annex A, Table 16; 4.1.4).
* No separator after the final element. The final element (AV2 parameters) is empty in
  every example, so each file ends with an LF.
* Missing `¶` marks in the PDF tables (example 1: after "Account", "Amount" and
  "Unstructured message") are layout breaks, not content. The 34 elements are complete.
* Example 2, billing information: the line wrapped in the PDF is joined into one
  element (`//S1/10/1234/11/201021/30/102673386/32/7.7/40/0:30`).

The two versions differ only in the creditor name of examples 5 and 6 ("Max Muster &
Söhne" vs. "… (sample company)") and in the street of example 3 ("P.O. Box" vs.
"P.O. box").

Example 4's Creditor Reference `RF720191230100405JSH0438` has wrong check digits in
both versions: the remainder modulo 97 is 49, not 1, and the payload
`0191230100405JSH0438` gives `RF24…`. It is transcribed as published. The test asserts
that the strict mode rejects it with exactly this one violation, and that the payload
written without checks matches the fixture.

Example 2 carries billing information and an alternative procedure. The library
writes those lines empty (README, scope), so the test compares example 2 only up to
the trailer `EPD`.

The separate SIX download "Samples: payment part QR-bill" was not used for this
step. The IG Annex A tables give the sample payloads as text, so no QR code has to be
decoded.
