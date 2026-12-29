# receipt-ocr-benchmark

A fixed set of real receipts with checked values, to compare OCR engines,
their language settings, and the code that pulls the amount, date and shop
out of the OCR text (`guess_total()`, `guess_date()`, `guess_store()` and
`candidates()` in avpvh-bookkeeping's `includes/class-ocr.php`).

## The set

`images/`: 14 receipt photos (Pixel phone, 3000 × 4000, EXIF removed) from
one expense claim, Luxembourg, August 2026: Aldi, Lidl, Delhaize, Proxy and
a bakery. Mostly French, some German, a few Dutch words in the VAT table.

`truth.json`: per receipt the date, shop and amount paid, as checked by hand
by the member who claimed them. Shop names are as typed (a few typos);
amount and date are what was paid.

The receipts show the last four digits of a payment card that no longer
works, terminal and transaction numbers, and the shops' VAT numbers. Nothing
else personal: no IBAN, no customer name. Keep it that way when adding
receipts: no bank-app screenshots, no names of customers.

## Runs

`runs/<date>/<engine>/<id>.txt`: the raw OCR text of each receipt, one
folder per engine and setting. Kept, so a new version of the extraction can
be scored without running OCR again.

`runs/2026-11-27-production/fields.json`: what production stored when the
claim was made (Google Document AI, extraction of that time). A baseline.

`runs/<date>/scores.md`: the scores of that run.

| Run | Engines |
|---|---|
| 2026-11-27-production | Google Document AI (stored fields only) |
| 2026-12-29 | `google`: Google Document AI, processor in avpvh-bookkeeping's `AVBK_OCR`. `tesseract-<lang>`: ghcr.io/grmt/tesseract-ocr (Tesseract 5.5.5, `tessdata_best` at ed5410b) with `?lang=nld`, `fra`, `deu`, `fra+deu` and `fra+deu+ltz`, on Hetzner (4 cores): 4–6 s per receipt, at most 213 MB of memory (`fra+deu+ltz`) |

## Scoring

```sh
git -C ../avpvh/avpvh-bookkeeping show main:includes/class-ocr.php > /tmp/class-ocr.php
php bin/score.php /tmp/class-ocr.php "main" runs/2026-12-29/google runs/2026-12-29/tesseract-nld
```

Per engine:
- **Amount**: `guess_total()` is the amount paid.
- **Amount listed**: the amount paid is among `candidates()`, the amounts
  the member can pick from.
- **Date**: `guess_date()` is the date of the receipt.
- **Shop**: `guess_store()` matches the checked shop name. Matching ignores
  case, accents and punctuation, and allows one name to hold the other or a
  70% likeness.
- **No text**: the engine returned nothing.

## Adding an engine

Run every image in `images/` through it, save the text as
`runs/<date>/<engine>/<id>.txt`, score it next to the earlier runs, and add
it to the table above. Use the photos as they are (no resizing or cropping)
so engines see the same input.
