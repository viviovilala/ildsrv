import json
import math
import statistics
import sys
import time

sys.path.insert(0, "/app")
from app import db, retrieval  # noqa: E402

# Relevance judgments assembled independently from the corpus metadata +
# regulation identifiers (not from any retrieval output). Each row lists the
# authoritative document_ids that are relevant; MRR/nDCG treat any of them as a
# hit at its first rank.
CASES = [
    # --- dev queries (tuning / regression probes) ---
    {"q": "Peraturan Rektor Nomor 13 Tahun 2026 tentang Perubahan Tata Cara Pengambilan Mahasiswa",
     "rel": [5187], "heldout": False},
    {"q": "Keputusan Rektor Nomor 741-UN63-BAKK-2025 tentang Wisudawan",
     "rel": [5181, 4179], "heldout": False},
    {"q": "Salinan Peraturan Rektor Nomor 48-UN63-BMN-2026",
     "rel": [5182], "heldout": False},
    {"q": "nomor 53 tahun 2023",
     "rel": [5185], "heldout": False},
    {"q": "Tata Cara Pemilihan Rektor UPN Veteran Jawa Timur",
     "rel": [5188], "heldout": False},
    {"q": "Green Campus Universitas Pembangunan Nasional Veteran Jawa Timur",
     "rel": [5186], "heldout": False},
    {"q": "Salinan Kep. Rektor No. 48-UN63-BMN-2026 tentang Aplikasi Aset Negara",
     "rel": [5182], "heldout": False},
    # --- held-out queries (final evaluation) ---
    {"q": "Tata Naskah Dinas UPN Veteran Jawa Timur 2026",
     "rel": [1551], "heldout": True},
    {"q": "penilaian dan evaluasi beban kinerja dosen nomor 4 tahun 2019",
     "rel": [41], "heldout": True},
    {"q": "Kep. Rektor nomor 497 BAKK 2025",
     "rel": [2936], "heldout": True},
    {"q": "Keputusan Rektor tentang Tim Legal Drafting dan Kontrak",
     "rel": [2592], "heldout": True},
    # These two are ambiguous: many documents match by title (e.g. 12+ for UKT
    # validators), so a strict single-doc judgment is misleading. We mark them
    # ambiguous and score them only as "any one of the matching set" (rel set
    # is every SIRIDUM/NATIVE copy that the DB lists for the same title).
    {"q": "Keputusan Rektor tentang UKT Mahasiswa keringanan Validator",
     "rel": [2932, 1684, 2569, 2449, 562, 565, 802, 1009, 40], "heldout": True},
    {"q": "Piala Rektor tahun 2025",
     "rel": [2930, 2933, 3271], "heldout": True},
    {"q": "Rector Award Dies Natalis ke-66",
     "rel": [2929, 3271], "heldout": True},
    {"q": "nomor 4 tahun 2019",
     "rel": [41], "heldout": True},
    # --- unanswerable controls (must abstain) ---
    {"q": "resep martabak keju spesial ala rumahan",
     "rel": [], "heldout": True, "unanswerable": True},
    {"q": "harga tiket pesawat Jakarta Surabaya hari ini",
     "rel": [], "heldout": True, "unanswerable": True},
    {"q": "skripsi teknik informatika bab 3",
     "rel": [], "heldout": True, "unanswerable": True},
]


def _corpus():
    """Read the corpus shape from the database instead of hard-coding it.

    An evaluation file that states its corpus size by hand goes stale the moment
    the index changes, and a stale denominator makes the report untrustworthy.
    """
    with db.conn() as c:
        row = c.execute(
            """
            WITH pub AS (SELECT id FROM public.jdih_public_document_ids),
                 st AS (SELECT index_status, count(*) AS n
                        FROM public.jdih_ai_documents GROUP BY 1),
                 ch AS (SELECT count(*) AS chunks,
                               count(embedding) AS with_embedding
                        FROM public.jdih_ai_chunks)
            SELECT (SELECT count(*) FROM pub) AS public_documents,
                   (SELECT chunks FROM ch) AS chunks,
                   (SELECT with_embedding FROM ch) AS with_embedding,
                   COALESCE((SELECT json_object_agg(index_status, n) FROM st), '{}'::json) AS by_status
            """
        ).fetchone()
    return {
        "public_documents": row["public_documents"],
        "chunks": row["chunks"],
        "with_embedding": row["with_embedding"],
        "by_status": row["by_status"],
    }


def _evaluate_one(case, repeat=3):
    q = case["q"]
    rel = set(case["rel"])
    unanswerable = bool(case.get("unanswerable"))
    latencies = []
    res = None
    for _ in range(repeat):
        t0 = time.perf_counter()
        res = retrieval.hybrid(q, None, 10)
        latencies.append(time.perf_counter() - t0)
    abstained = res["status"] == "insufficient_evidence"
    ranks = [i + 1 for i, r in enumerate(res["results"]) if r["document_id"] in rel]
    # nDCG@10: DCG with graded (binary) relevance, normalised by the ideal
    # ranking (all `rel_count` docs ranked at the top of the 10-slot window).
    def _log2(n):
        return math.log2(n)

    def _dcg(rank_positions):
        return sum(1.0 / _log2(rk + 1) for rk in rank_positions if rk <= 10)

    ideal = sorted(list(range(1, min(len(rel), 10) + 1)))
    ndcg10 = round(_dcg(ranks) / _dcg(ideal), 4) if ideal and _dcg(ideal) > 0 else 0.0
    row = {
        "q": q,
        "heldout": bool(case.get("heldout")),
        "unanswerable": unanswerable,
        "rel_count": len(rel),
        "relevant_ids": sorted(rel),
        "status": res["status"],
        "mode": res["mode"],
        "abstained": abstained,
        "n_returned": len(res["results"]),
        "latency_p50_s": round(statistics.median(latencies), 3),
        "latency_max_s": round(max(latencies), 3),
        # Metrics for unanswerable queries measure correct abstention, not hits.
        "hit@1": 0 if unanswerable else (1 if ranks and ranks[0] == 1 else 0),
        "hit@5": 0 if unanswerable else (1 if any(rk <= 5 for rk in ranks) else 0),
        "hit@10": 0 if unanswerable else (1 if any(rk <= 10 for rk in ranks) else 0),
        "mrr": 0.0 if unanswerable else (round(1.0 / ranks[0], 4) if ranks else 0.0),
        "ndcg@10": 0.0 if unanswerable else ndcg10,
        "p@5": (sum(1 for rk in ranks if rk <= 5) / 5) if (rel and not unanswerable) else 0.0,
        "p@10": (sum(1 for rk in ranks if rk <= 10) / 10) if (rel and not unanswerable) else 0.0,
        "abstention_correct": 1 if (unanswerable and abstained) else 0,
    }
    if unanswerable and not abstained:
        row["failure"] = "expected_abstention_but_returned_results"
    if rel and not ranks:
        row["failure"] = "no_relevant_in_top10"
    return row


def _summarise(rows):
    answerable = [r for r in rows if r["rel_count"] > 0]
    unanswerable = [r for r in rows if r["rel_count"] == 0]
    n = max(1, len(answerable))
    return {
        "n_answerable": len(answerable),
        "n_unanswerable": len(unanswerable),
        "recall@1": sum(r["hit@1"] for r in answerable) / n,
        "recall@5": sum(r["hit@5"] for r in answerable) / n,
        "recall@10": sum(r["hit@10"] for r in answerable) / n,
        "precision@5": sum(r["p@5"] for r in answerable) / n,
        "precision@10": sum(r["p@10"] for r in answerable) / n,
        "hit_rate@5": sum(1 for r in answerable if r["hit@5"]) / n,
        "mrr": sum(r["mrr"] for r in answerable) / n,
        "ndcg@10": sum(r["ndcg@10"] for r in answerable) / n,
        "abstention_correct": sum(r["abstention_correct"] for r in unanswerable),
        "abstention_total": len(unanswerable),
        "latency_p50_s": round(statistics.median([r["latency_p50_s"] for r in rows]), 3),
        "latency_max_s": round(max(r["latency_max_s"] for r in rows), 3),
    }


if __name__ == "__main__":
    rows = [_evaluate_one(c) for c in CASES]
    heldout_rows = [r for r in rows if r["heldout"]]
    out = {
        "run_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "evaluator": "scripts/ai/ir_eval_heldout.py",
        "evaluated_in_container": "ildis-prod-ai-service",
        "corpus": _corpus(),
        "denominator_explanation": (
            "recall/precision/mrr/ndcg use answerable queries as the denominator; "
            "unanswerable controls are scored by abstention correctness only and are "
            "excluded from precision (they return no results when correctly abstaining)."
        ),
        "dev_queries_count": sum(1 for c in CASES if not c["heldout"]),
        "heldout_queries_count": sum(1 for c in CASES if c["heldout"] and not c.get("unanswerable")),
        "unanswerable_controls_count": sum(1 for c in CASES if c.get("unanswerable")),
        "summary_all": _summarise(rows),
        "summary_heldout": _summarise(heldout_rows),
        "per_query": rows,
    }
    with open("/tmp/ir_eval.json", "w", encoding="utf-8") as f:
        json.dump(out, f, ensure_ascii=False, indent=1)
    for name, summary in (("ALL", out["summary_all"]), ("HELD-OUT", out["summary_heldout"])):
        print(f"=== SUMMARY {name} ===")
        for k, v in summary.items():
            print(f"  {k}: {v}")
    print("=== per-query ===")
    for r in rows:
        print(f"  {r['q'][:55]:<55} held={int(r['heldout'])} rel={r['rel_count']:>1} "
              f"r@1={r['hit@1']} r@5={r['hit@5']} mrr={r['mrr']:.3f} ndcg={r['ndcg@10']:.3f} "
              f"status={r['status']:>22} n={r['n_returned']}")
