# Import formats
All layouts below are **synthetic**, modelled on publicly described statement shapes; none is copied from a real institution's export and none is verified against a real bank or Safaricom file (open question in design-review). Samples: `resources/samples/` (downloadable from the Import page). A pilot must replace or add profiles using real, consented samples.

| Key | Layout | Columns | Notes |
|---|---|---|---|
| `mpesa_csv` | M-Pesa style statement CSV | Receipt No., Completion Time (`Y-m-d H:i:s`), Details, Transaction Status, Paid In, Withdrawn, Balance | Preamble lines allowed (header located in first 20 rows); non-"Completed" rows skipped |
| `bank_debit_credit_csv` | Generic bank CSV | Date (`d/m/Y`), Narrative, Reference, Debit, Credit, Balance | Debit = out, credit = in |
| `bank_signed_xlsx` | Generic bank, signed amount, CSV or `.xlsx` | Posting Date, Description, Ref, Amount, Currency, Balance | Negative = out; Excel serial dates and numeric cells handled |

Engine: delimiter autodetect (`, ; tab`), UTF-8 BOM, Windows-1252 fallback, amounts `1,234.50`, `(200.00)`, `-5`, `100.00-`, `KES 12.30` (European `1.234,50` unsupported). Unknown layouts: map columns in the preview step (date, description, amount mode: signed / debit-credit / paid-in-withdrawn, date formats) and optionally save as a profile.
Duplicate prevention: SHA-256 of file per business (same bytes refused) and per-row fingerprint (account, date, amount, text, reference, occurrence ordinal) so overlapping statements add only new rows; skipped rows are listed. Rows in closed periods are refused with a reason.
**PDF statements: not supported** (rejected with a clear message). Outstanding: needs a text-extractable real sample and a parser such as smalot/pdfparser; scanned PDFs would need OCR.
Deviation from design: duplicates are skipped-and-listed, not "kept and flagged".
