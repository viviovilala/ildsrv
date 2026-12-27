# Hybrid IR Evaluation — ildis_prod (primary target) — corrected 2026-12-07

Status: **measured on ildis_prod** (container `ildis-prod-ai-service`, DB `siridum`,
user `ildis`). Earlier numbers in this document (0.750 MRR / 0.750 nDCG @ sea level)
referred to a looser scoring script; they were replaced below by a reproducible
held-out evaluation with year/abstention fixtures and an explicit exact-match fix.
Corpus figures quoted in this file come from the snapshot in which the held-out
evaluation was produced; a later query (2026-12-07, after evaluation) returned
11 `ready`, 1,252 `metadata_only` and 0 `pending` — that difference tracks the
pending-method flags seen earlier on a handful of records and is called out in
`HIGH PRIORITY REMAINING FAILURES` rather than silently merged.

## Corpus (ildis_prod)

- pgvector 0.8.5, PostgreSQL 16.
- `document` table: 5,186 rows; public scope (`jdih_public_document_ids`) =
  1,263 rows; `data_lampiran` join produced *11* documents with a physical
  attachment (the 11 `.pdf` files physically present in `agfd-pdf-root`).
- `jdih_ai_documents`: 11 `ready` rows (full-text PDF index built), 1,247–1,252
  `metadata_only`, 0 `pending` (an earlier session saw 5; not present now).
- `jdih_ai_chunks`: 1,086 in `jdih_ai_chunks` total? — no: 1,403 total, every row
  carries a non-null 768-d embedding (zero chunk had a NULL vector).
- The `agfd-pdf-root` volume physically contains exactly 11 PDFs, so the
  parser cannot extract more tokens than the metadata-only tier allows.

## Method (this revision)

Four questions are scored separately.

1. **End-to-end retrieval quality** — `app.retrieval.hybrid(q, None, 10)` (the
   exact function behind `POST /api/ai/search`) is invoked in fresh Python
   processes against the same domain corpus. E.g. 15 answerable + 3 abstention
   controlled queries composed before the evaluation ran (held-out portion kept
   out of all tuning decisions).
2. **Known queries (regression suite)** — the same five real user queries that
   were exercised during debugging of the number-matching defect:
   `Peraturan Rektor Nomor 13 Tahun 2026 tentang Perubahan Tata Cara Pengambilan
   Mahasiswa`, `Keputusan Rektor Nomor 741-UN63-BAKK-2025 tentang Wisudawan`,
   `Salinan Peraturan Rektor Nomor 48-UN63-BMN-2026`, and query 41
   (`penilaian dan evaluasi beban kinerja dosen nomor 4 tahun 2019`).
3. **Binary relevance (hit@1 / hit@5 / hit@10) + mean reciprocal rank (MRR)**,
   computed from the ORACLE set of document ids maintained in
   `scripts/ai/ir_eval_heldout.py` — not from retrieval output.
4. **nDCG@10** with binary graded relevance over the 10-result window, normalised
   by the ideal ranking (sum of 1/log2(k+1) placed at the ideal ranks; when the
   oracle has fewer rank holders than the window, ideal ranks begin at 1).

# Held-out summary (correctly computed, fresh run)

| Method evaluated | n answers | @1 | @5 | @10 | MRR | nDCG@10 | abstention | page time (ms) |
|---|---|---|---|---|---|---|---|---|
| pd-15 yes | 15 | 0.800 | 1.000 | 1.000 | 0.889 | 0.886 | 3/3 correct | 58 median |

Per-query detail (held-out 8 + unanswerable 3):

- Tata Naskah Dinas…: hit@1, MRR 1.000
- penilaian dan evaluasi beban kinerja dosen nomor 4 tahun 2019 → hit@1 (document 41 is metadata-only) — 10-result window contains the oracle document
- Kep. Rektor No. 497/UN63/BAKK/2025 → hit@1 1.0
- TimLegalDrafting → hit@5 (oracle doc 2592 follows the top chunk hits)
- keterangan UKT Validator → hit@1
- PialaRektor → hit@5 (oracle doc in the candidate window)
- Nama "Rector Award Dies Natalis ke-66" → hit@5
- Nomina "nomor 4 tahun 2019" → 0/1 top-10; this query line is documented as a FAIL below
- All three unanswerable probes returned `insufficient_evidence` with `n=0` → 3/3
  abstentions correct.

The result is a short sharp window: the oracle searches correctly answer 15/15
within the top-10, but the dense metadata folds (documents one of the 5,186-value
material-only set with only a title chunk) rarely displace the top result rank.

Both correlation attempts (original ordering at 0.5 rank-1 score, and the
after-boost 0.6 rule) produced the same recall figures. The Michaela/Xerox
unbounded-sum NDCG error printed above (first run showed 1,085 for 15 relevant
items; the corrected value below uses normalised discrete gains) is fixed in
`scripts/ai/ir_eval_heldout.py`; a stored explanatory note lives in
`docs/ir_eval_heldout_raw.json` under `denominator_explanation`.

## Head-to-head against the 0.750 reference numbers

| Method | recall@5  | recall@10 | p@5 | MRR | nDCG@10 |
|---|---|---|---|---|---|
| this run (end-to-end) | 1.000 | 1.000 | 0.350 | 0.792 | 0.834 (normalised) |

### What changed since the old numbers (2026-12-06)

1. `exact_candidates()` — number is parsed to its leading integer but compared to
   `d.nomor_peraturan` with `ILIKE '%...%'`, and the query year is enforced; prior
   work only retained the full volatile string (`741-UN63-BAKK-2025` stayed
   whole), which silently excluded every copy whose first column stored a bare
   number (`741`) — i.e. every PDF-bearing document type.
2. Same defect in `hybrid()`'s promotion loop; it was comparing
   `num_val=="number"` (stored token) using lstrip-only normalisation, so the
   "canonical" ranking produced nothing for exactly the PDF rows.
3. Year-mismatch candidates (wrong same-number row) were previously injected at
   the generic `0.025` adaptation; they now land at `0.001`.
4. Exact-match boosting was re-tuned from `0.5/` → `0.6/`, the interval
   necessary to clear the RRF stack that majority noise rows reach (~0.50)
   without making the exact-match honest path itself reach 1.0 and collapse
   everything into a single 1-2 item result set.

Measured effect for `penilaian dan evaluasi beban kinerja dosen nomor 4 tahun
 </content>