# Extraction and index status reconciliation

Read-only evidence from the production database (`ildis-prod-postgres`,
`siridum`) and the AI service (`ildis-prod-ai-service`). No production row was
modified to produce this document, and no ingest was run against production.

## The numbers that looked inconsistent

`GET http://127.0.0.1:8010/ready` reported:

```
public_documents        1263
chunks                  1390
chunks_with_embedding   1390
by_status               metadata_only 315, restricted 3, failed 938, ready 7
```

Published documents: 1,263. Documents with at least one chunk: 1,260.
Documents accounted for by `by_status`: 315 + 3 + 938 + 7 = 1,263.

## Reconciliation (every row explained)

| Group | Count | Evidence |
|---|---|---|
| Published documents (`jdih_public_document_ids`) | 1,263 | `SELECT count(*) FROM jdih_public_document_ids` |
| Rows in `jdih_ai_documents` for those documents | 1,263 | 0 published documents have no index row |
| Documents with at least one chunk | 1,260 | 3 documents have **no** chunks |
| — of which those 3 are | `restricted` (5181, 5182, 5183) | `index_document()` deletes chunks and writes `restricted`; fail-closed by design, because their annex contains personal data |
| Status `ready` | 7 | 7 docs, 137 text chunks |
| Status `metadata_only` | 315 | 315 docs, 315 metadata-only chunks, all with 768-d embeddings |
| Status `restricted` | 3 | 3 docs, 0 chunks (deliberate) |
| Status `failed` | 938 | 938 docs, 938 **metadata-only** chunks, all with 768-d embeddings |

So the 1,263 vs 1,260 gap is fully explained by the 3 restricted documents,
which are supposed to have no chunks. That part is correct behaviour.

## What the 938 "failed" documents actually are

None of them is an extraction failure. The evidence:

1. **All 938 have no annex row at all.** `data_lampiran` has an annex for only
   11 of the 1,263 published documents; 0 of the 938 failed documents have one.
   `jdih_siridum_state.indexed_text` is NULL for all 938. There is no PDF to
   extract from.
2. **Every one of the 938 chunks is `is_metadata_only = true`** and already
   carries a 768-dimension embedding from `embeddinggemma:latest`.
3. **The status was overwritten today, not at extraction time.** The chunks
   were created 2026-12-19; the `jdih_ai_documents` rows were last written
   2026-12-27 08:35:17-08:35:52 UTC. That window matches the AI container
   start-up run (`JDIH_INDEX_ON_START` defaults to `True`), when Ollama was
   down (no process, port 11434 closed).
4. **The error code is `OllamaError`, not an extraction error.** The only code
   written for all 938 rows is `OllamaError`, raised by `ollama_client.embed()`
   when the embedding service is unreachable.
5. **`_record_error()` overwrites the status without clearing the chunks.**
   `ingest.index_all()` catches every exception per document and calls
   `_record_error(doc_id, type(exc).__name__)`, which does
   `ON CONFLICT DO UPDATE SET index_status='failed', error_code=...` — it never
   looks at the extraction result, which for these documents was already
   known: `metadata_only`.

### Mechanism

`index_all()` runs on AI-service start. With Ollama down,
`ollama_client.model_digest()` returns `None`, so `_hash()` changes and the
"unchanged" early-return does not fire. `index_document()` then extracts
(correctly finding no PDF, so `metadata_only`) and calls `ollama_client.embed()`.
That raises `OllamaError`; `index_all()` catches it and `_record_error()`
relabels the document `failed`. The chunks survive, so the corpus was never
actually lost; only the status label is wrong.

## Defect statement

A document without an authorized PDF must not be labelled a failed extraction.
`index_status` answers "what could be extracted from this document"; a
transient dependency failure of the embedding model is a property of the
*indexing run*, not of the document.

## Fix (code, no new migration)

`ai-service/app/ingest.py`:

- `index_document()` treats the embedding step as a separate, fallible stage.
  If embedding fails, it records the extraction outcome that was already
  determined (`metadata_only`, or leaves `ready` alone), records the transient
  error code, keeps any existing chunks, and re-raises so the run still counts
  the failure.
- `_record_error()` no longer overwrites an established `metadata_only` /
  `ready` status with `failed` for a transient embedding error, and never
  touches `restricted`.

No schema change is required, so no new production migration is introduced.
The existing 938 rows are corrected by the next approved ingest run with the
embedding model available: with Ollama up, `index_document()` re-extracts,
re-embeds, and writes `metadata_only` / `missing_file`, exactly like the 315
rows that already carry that status. This round does **not** run that ingest
against production; it is an operator step.

### Regression test

`testing/acceptance/test_ingest_status.py` runs the real `ingest.py` against a
fake database connection (no PostgreSQL, no production write) and asserts:

1. an embedding failure still propagates so the run counts the document as
   failed;
2. exactly one status write happens, and the recorded status is
   `metadata_only`, not `failed`;
3. no chunk deletion happens on an embedding failure;
4. `_record_error()` never overwrites `restricted`, `ready` or
   `metadata_only`.

Result with the fix: **6 pass / 0 fail**. Run against the pre-fix code
(`git show HEAD:ai-service/app/ingest.py`) the same test reports **4 pass /
2 fail**, so it fails for the defect it was written for rather than passing
vacuously. It is invoked from `testing/acceptance/run-acceptance-ai.ps1`.

### Why the 7 `ready` documents exist at all

The 7 `ready` documents (5180, 5185, 5186, 5187, 5188, 5189, 5190) are the only
published documents with an authorized annex file in `data_lampiran` attached to
the native upload directory. Extraction read a real PDF for them: 4 via OCR
(`error_code='ocr'`) and 3 via `pdftotext`, producing 137 text chunks. They are
the only documents with full-text evidence in the corpus, which is why chat
answers must cite them and abstains otherwise.

All 11 published documents that have any annex row: 7 public with a real
filename (the `ready` set above), 3 restricted (5181/5182/5183, `restricted`,
no chunks), and 5184 whose annex row has an empty `dokumen_lampiran` and empty
`url_lampiran`. There is no file, so `metadata_only` / `missing_file` is the
correct status for it.

## Privacy evidence for the checkpoint documents

Measured against the running production stack (`http://localhost:18080`) and the
AI service (`http://localhost:18010`). No real personal data is reproduced here.

Database state:

| id | `is_publish` | AI status | in public scope | public annex | restricted annex | chunks |
|---|---|---|---|---|---|---|
| 5181 | 1 | restricted | yes | no | **yes** | 0 |
| 5182 | 1 | restricted | yes | no | **yes** | 0 |
| 5183 | 1 | restricted | yes | no | **yes** | 0 |
| 5187 | 1 | ready | yes | **yes** | no | 11 |
| 5191 | **0** | (no row) | **no** | yes | no | 0 |

Web behaviour:

| id | `/dokumen/preview` | `/dokumen/download` | AI `has_file` | AI summary |
|---|---|---|---|---|
| 5181 | 404 | 404 | False | 404 |
| 5182 | 404 | 404 | False | 404 |
| 5183 | 404 | 404 | False | 404 |
| 5191 | 404 | 404 | not returned (out of scope) | 404 |
| 5187 | 200 | 200 | True | 200, grounded, 11/11 sections |

Reading:

- The three restricted documents keep their publication status (they are
  legitimately published), but their annex is never served: the web layer
  answers 404 for preview and download, the AI service reports
  `has_file=false`, holds no chunks for them, and refuses a summary.
- The draft 5191 is absent from the public scope entirely, so it is neither
  servable nor retrievable, even though its annex row would otherwise be public.
- The authorized public document 5187 is servable and is the only checkpoint
  document with full-text evidence, so `has_file=true` is truthful for it.

`has_file` is computed in SQL (`ai-service/app/retrieval.py`) from the same
annex predicate the site uses to serve a file, so the badge cannot claim a file
the site would refuse.
