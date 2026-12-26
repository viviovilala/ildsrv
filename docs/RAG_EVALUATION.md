# RAG Evaluation — ildis_prod (2026-12-06, re-verified 2026-12-20)

Runtime: local Ollama via `ildis-prod-ai-service` (`127.0.0.1:18010`). Models: `qwen3:8b`
(instruct), `embeddinggemma:latest` (768-d embeddings). No external LLM used.

## 2026-12-20 re-verification (after PDF indexing)

The AI service now sees the real PDF directory (`./frontend/web/uploads/dokumen`),
so the 10 public PDFs were extracted (pdftotext or Indonesian OCR) and indexed:
1,390 chunks, all embedded. The 3 restricted annexes stay excluded.
| Check | Result | Status |
|---|---|---|
| Ollama reachable from the AI container | models `qwen3:8b`, `embeddinggemma:latest` | PASS |
| Embedding dimension | 768, L2 norm 1.0 | PASS |
| Grounded chat (doc 5180) | status `ok`, grounded, 2 sources, 2 citations | PASS |
| Abstention (out-of-domain) | `insufficient_evidence`, 0 sources | PASS |
| Summary (doc 5185, full text) | `ok`, coverage 45/45, grounded, 1,652 chars | PASS |
| Summary (doc 117, metadata only) | `metadata_only`, coverage 1/1 | PASS |
| Recommendation (doc 5180) | `ok`, 5 results | PASS |
| Restricted annexes (5181-5183) | no search hits; chat refuses; summary empty | PASS |
| Web UI search (/tanya-ai) | ranked results, doc 1551 first for the tata-naskah query | PASS |
| Web UI summary (/tanya-ai?mode=summary&id=5185) | coverage 45/45 shown in the page | PASS |

`qwen3:8b` generation and `embeddinggemma` embeddings were exercised through these
calls; no model was restarted or pulled.

## Method
- Probed the production `app.rag` functions directly in-container (`python rag_probe.py`):
  `rag.chat(query, document_id, filters)` and `rag.summary(document_id)`.
- Groundedness judged by presence of `[S#]` citation markers bound to retrieved sources;
  abstention judged by the declared status on an unanswerable (nonsense) query.

## Results

### 1. Chat — grounded answer
| Field | Value |
|---|---|
| status | `ok` |
| degraded | `false` |
| answer length | 642 chars |
| `[S#]` citations present | yes |
| retrieved sources | 8 |
| snippet | "Tata naskah dinas di UPN Veteran Jawa Timur adalah aturan yang mengatur..." |

### 2. Abstention — unanswerable control
Query: "resep martabak keju spesial ala rumahan" (out-of-domain).
| Field | Value |
|---|---|
| status | `insufficient_evidence` |
| declines to fabricate | yes |
| message | "Bukti yang relevan tidak ditemukan dalam korpus publik. Silakan perjelas nomor, jenis, tahun, atau kata kunci peraturan." |

### 3. Summary — grounded
Doc 5181 (Keputusan Rektor No. 741-UN63-BAKK-2025, a document that HAS a PDF).
| Field | Value |
|---|---|
| status | `ok` |
| summary length | 1923 chars |
| grounded | yes |
| snippet | "**Ringkasan Eksekutif** Keputusan Rektor No. 741-UN63-BAKK-2025 tentang Wisudawan..." |

## Conclusion
- Retrieval-augmented answers are grounded in retrieved passages and carry verifiable `[S#]`
  citations.
- The system abstains correctly on out-of-domain queries instead of hallucinating.
- Summaries are produced and grounded for documents with retrievable content.

## Limitations
- Only documents with indexed full-text yield deep RAG answers; the 1,253 `metadata_only`
  records answer from metadata only. As of 2026-12-20 all 10 public PDFs are indexed
  (`ready`), so only records without a PDF remain metadata-only. See IR_EVALUATION.md for the
  remaining rank-1 misses (queries 41, 2592, "nomor 4 tahun 2019": all hit@5, rank 2).
- These are qualitative/functional checks (groundedness, abstention, citations) on a small set
  of prompts, not a large scored faithfulness benchmark.
