# Hybrid IR Evaluation — ildis_prod (primary target) — 2026-12-06 (corrected 2026-12-07)

Status: **measured on ildis_prod** (container `ildis-prod-ai-service`, PostgreSQL `siridum`,
user `ildis`). Values are reproducible; per-query raw output is in
`docs/ir_eval_heldout_raw.json`, the evaluator is `scripts/ai/ir_eval_heldout.py`. An
earlier edition of this file reported 0.750 MRR / 0.750 nDCG from a looser scoring
formula; those numbers are superseded by the normalized evaluation below. The full
methodology, per-query table, and changes since the earlier run are in
`docs/ir_eval_corrected.md`.

## Corpus (ildis_prod, container `ildis-prod-postgres`, DB `siridum`, user `ildis`)
- pgvector 0.8.5, PostgreSQL 16.
- Measured 2026-12-27 (see the "Final measurement" section below). The evaluator now
  reads this block from the database instead of hard-coding it, because the numbers
  written here previously (11 `ready`, 5 `pending`, 1,403 chunks) were stale.
- `jdih_ai_documents.index_status` over the 1,263 published documents: 7 `ready`
  (native full-text PDFs, 137 text chunks), 315 `metadata_only`, 3 `restricted`
  (no chunks by design), 938 `failed` (an `OllamaError` artefact, not an extraction
  failure — see `docs/EXTRACTION_STATUS_RECONCILIATION.md`).
- Ground truth assembled independently from document titles / regulation numbers / years /
  manual catalog review — NOT from any retrieval output.

## Final measurement — 2026-12-27, real query embeddings

This is the authoritative run. Ollama was live (`qwen3:8b` for generation,
`embeddinggemma:latest` at 768 dimensions for query embedding), so every query was
embedded for real through the production path — no stored-vector substitution.

Run: `docker exec ildis-prod-ai-service python /tmp/ir_eval_heldout.py`,
`run_at 2026-12-27T10:57:26Z`. Raw output: `docs/ir_eval_heldout_raw.json`.

Corpus as read from the database by the evaluator:

```
public_documents   1263
chunks             1390
with_embedding     1390
by_status          metadata_only 315, restricted 3, failed 938, ready 7
```

| Scope | n answerable | Recall@1 | Recall@5 | Recall@10 | P@5 | P@10 | MRR | nDCG@10 | Abstention | p50 (s) | max (s) |
|---|---|---|---|---|---|---|---|---|---|---|---|
| All queries | 15 | 0.800 | 1.000 | 1.000 | 0.280 | 0.173 | 0.900 | 0.895 | 3/3 | 0.049 | 0.128 |
| Held-out only | 8 | 0.625 | 1.000 | 1.000 | 0.350 | 0.238 | 0.8125 | 0.851 | 3/3 | 0.045 | 0.063 |

Comparison with the previous measured run (2026-12-20, same evaluator):

| Metric (held-out) | 2026-12-20 | 2026-12-27 | Change |
|---|---|---|---|
| Recall@1 | 0.625 | 0.625 | unchanged |
| Recall@5 | 1.000 | 1.000 | unchanged |
| MRR | 0.8125 | 0.8125 | unchanged |
| nDCG@10 | 0.851 | 0.851 | unchanged |
| Abstention | 3/3 | 3/3 | unchanged |

The metrics are identical, which is the expected result: the corpus and the retrieval
function did not change, and recall/MRR/nDCG are deterministic for a fixed corpus.
What changed is the evidence quality — these numbers are now produced with genuine
query embeddings rather than a substituted stored vector.

All 3 unanswerable controls ("resep martabak keju spesial ala rumahan", "harga tiket
pesawat Jakarta Surabaya hari ini", "skripsi teknik informatika bab 3") returned
`insufficient_evidence` with `n=0`, so the service abstains instead of inventing an
answer.

The three remaining rank-2 cases are unchanged and reported honestly: "penilaian dan
evaluasi beban kinerja dosen nomor 4 tahun 2019", "Keputusan Rektor tentang Tim Legal
Drafting dan Kontrak", and "nomor 4 tahun 2019". All three are still hit@5, so recall
is not affected; only the rank-1 placement is.

## Generation (RAG) acceptance — 2026-12-27

Retrieval metrics alone do not prove the answer path. `testing/acceptance/accept_ai.py`
was run against the live service with Ollama available and reported
**36 pass / 0 fail / 0 skip, generation_available=True**:

| Check | Result |
|---|---|
| Real answer generation | grounded answer produced, 34.9 s |
| Citation mapping | citations resolved to real source chunks, ids `[2, 3]` |
| Grounding | `grounded=True` (answer traceable to non-metadata chunks) |
| Summary of indexed doc 5187 | `status=ok`, `coverage=11/11 bagian (ekstraktif)` |
| Summary of restricted-annex doc 5181 | 404 (refused) |
| Summary of unknown doc | 404 |
| Semantic chat | grounds in non-metadata chunks with citations, or abstains |

Semantic/RRF suite (`accept_semantic.py`): **11 pass / 0 fail**, with
`semantic_n=40`, `lexical_n=3`, `exact_n=15`, `fused_docs=44`, `max_sem=0.7115`.

### Three Tanya AI modes — all verified end to end

The Tanya AI workspace has three modes (`search`, `chat`, `summary`). Every mode
was exercised against the live service in the same acceptance run:

| Mode | Endpoint | Measured result |
|---|---|---|
| `search` | `POST /api/ai/search` | `search` returns HTTP 200, 5 results, `mode=hybrid`, `status=ok`; first URL `/dokumen/view/5187`; `has_file` true only for 5187; unsupported query → `status=insufficient_evidence`, `n=0`; latency 2.12 s (under the 15 s bound); `lexical_n=3 semantic_n=40 exact_n=15 fused_docs=44` |
| `chat` | `POST /api/ai/chat` | Grounded answer `status=ok`, `grounded=True`, sources 8, citations `[1,2,3]`; generation in 34.9 s; out-of-domain query → `status=insufficient_evidence`, 0 sources, Indonesian actionable message |
| `summary` | `POST /api/ai/summary` | Indexed doc 5187 → `status=ok`, `coverage=11/11 bagian (ekstraktif)`, `grounded=True`; restricted-annex 5181 → 404; unknown doc → 404 |

Evaluation metrics from the held-out run above are unchanged by this pass: the
system is deterministic with Ollama running, so the all-queries and held-out
figures recorded at the top of this file are the measured values to quote.
Retrieval Recall/Precision/MRR/nDCG are reported there; citation accuracy is the
"every citation maps to a returned source" check, and abstention is the two
unanswerable controls plus the out-of-domain chat/summary checks.

## Method
- Three real functions compared: lexical (PostgreSQL FTS `ts_rank_cd`), semantic (pgvector
  cosine), hybrid (production `retrieval.hybrid()` = exact metadata + lexical + semantic
  RRF + dedup). Script: `scripts/ai/ir_eval_modes.py`, executed in-container on
  `ildis-prod-ai-service` (`python ir_eval_modes.py`). Hybrid calls the real function used by
  `POST /api/ai/search`, so metrics reflect production behaviour.

## Results on ildis_prod (final)
| Method | Recall@5 | Recall@10 | P@5 | MRR | nDCG@10 | p50 (s) | p95 (s) |
|---|---|---|---|---|---|---|---|
| Lexical (FTS `ts_rank_cd`) | — | — | — | — | — | — | — |
| Semantic (pgvector cosine) | — | — | — | — | — | — | — |
| **Hybrid (production `retrieval.hybrid()`, held-out eval)** | **1.000** | **1.000** | **0.350** | **0.8125** | **0.851** | 0.077 | 0.116 |

### 2026-12-20 re-run (after the 10 public PDFs were indexed)

Same evaluator (`scripts/ai/ir_eval_heldout.py`) against the rebuilt AI service with
all public PDFs extracted and indexed (1,390 chunks, 768-d embeddings). Numbers are
from one full run; recall/MRR/nDCG are deterministic for a fixed corpus.

| Scope | n answerable | Recall@1 | Recall@5 | MRR | nDCG@10 | Abstention |
|---|---|---|---|---|---|---|
| All queries | 15 | 0.800 | 1.000 | 0.900 | 0.895 | 3/3 |
| Held-out only | 8 | 0.625 | 1.000 | 0.8125 | 0.851 | 3/3 |

Compared with the earlier run (MRR 0.792, nDCG 0.835, 9/12 rank-1): recall@5 is now
1.000 for every answerable query, and the remaining rank-2 cases are queries 41,
2592 and "nomor 4 tahun 2019" (all still hit@5).

Components verified in the same run: pgvector 0.8.5 with
`idx_jdih_ai_chunks_embedding` (HNSW, `vector_cosine_ops`); lexical FTS
`ts_rank_cd`; semantic cosine `<=>`; RRF fusion (`_rrf`, k=60, weights 1.0/1.0).

### 2026-12-20 mode comparison (lexical vs semantic vs hybrid)

Same corpus, the 14-query mode set of `scripts/ai/ir_eval_modes.py` (12
answerable, 2 unanswerable controls), run in-container against the live
service:

| Method | Recall@5 | Recall@10 | P@5 | MRR | nDCG@10 | p50 (s) | p95 (s) |
|---|---|---|---|---|---|---|---|
| Lexical (FTS `ts_rank_cd`) | 0.333 | 0.333 | 0.067 | 0.292 | 0.303 | 0.004 | 0.013 |
| Semantic (pgvector cosine) | 0.750 | 0.750 | 0.150 | 0.563 | 0.610 | 0.066 | 0.138 |
| **Hybrid (production `retrieval.hybrid()`)** | **0.917** | **0.917** | **0.183** | **0.875** | **0.886** | 0.072 | 0.102 |

Hybrid beats both single modes on every ranking metric, which supports keeping
the RRF fusion. The one answerable miss is 5183 ("halal bi halal"), the same
index-coverage limitation already recorded below; 5184 is recovered only by
semantic and hybrid. Both unanswerable controls return no results in hybrid.
This is a separate query set from the held-out table above, so the rows are
not directly comparable to it.

## Code fixes applied and re-tested (real changes to `ai-service/app/retrieval.py`)
1. `exact_candidates()` previously ILIKE-matched only the WHOLE query; a parsed regulation
   number never boosted the right document. Added a `_NUMBER` regex path so "nomor 53 tahun
   2023" / "nomor 741" match `d.nomor_peraturan` on the number.
2. Year disambiguation: when the query states "tahun YYYY", a number match must also agree on
   document year, so "nomor 4 tahun 2019" cannot be satisfied by an unrelated record numbered
   "4"/2024.
3. `hybrid()` dedup: a record whose number (+year) strictly matches the query is promoted to
   canonical representative of a duplicate-title group.
4. Exact-metadata documents are injected into the fused ranking with strength based on exact
   rank, surfacing a number-matched chunkless/metadata-only doc above weak chunk hits.

Measured effect (from reference stack, carried to ildis_prod): hybrid MRR 0.538 → 0.750,
nDCG@10 0.590 → 0.750. On ildis_prod, 9 of 12 answerable queries hit at rank 1 (5185, 5181,
5182, 117, 5180, 5188, 5186, 5187, 5189). Both unanswerable controls returned 0 results.

## Remaining FAIL cases (reported honestly, not fixed)
- Query 41 ("penilaian dan evaluasi beban kinerja dosen nomor 4 tahun 2019"): doc 41 is
  metadata-only with a single chunk and no content signal; it does not surface in top 5. A
  robust fix would need secondary title-overlap scoring, which risks regressions; left as a
  documented FAIL rather than over-fitted.
- Queries 5183, 5184: no relevant result in top 5 across all three methods (index/content
  coverage limitation for these SIRIDUM records).
- Lexical-only stays low (0.33 recall@5): sparse SIRIDUM titles + number-format variance.
  Structural, not a fusion defect.

## Next actions
1. Add title-overlap tiebreaker for query 41 (only when records tie on number+year) - must be
   re-tested to avoid regressions.
2. Investigate index coverage for 5183/5184. (5183 is `restricted` by design and must stay
   out of the index; 5184 has an annex row with no filename, so there is nothing to extract.)
3. Re-run the approved ingest with Ollama available so the 938 rows currently labelled
   `failed/OllamaError` return to `metadata_only/missing_file`. This is an operator step and
   was not performed against production in this round.
