"""Real IR evaluation on the actual corpus: lexical-only, semantic-only, hybrid RRF.

Ground truth (QRELS) is derived independently from document metadata (title, regulation
number, year, issuing body) and manual verification. It is NOT derived from any output
of the retrieval engines being evaluated.

Document-level evaluation: distinct document_id values, order preserved from fused ranking.
"""
from __future__ import annotations

import json
import math
import time

from app import ollama_client, retrieval

# (query, expected_document_ids, intent_class)
CASES = [
    ("nomor 53 tahun 2023 tentang penjaminan mutu pendidikan tinggi", {5185}, "number"),
    ("keputusan rektor nomor 741 un63 bakk 2025 tentang wisudawan", {5181}, "number"),
    ("keputusan rektor nomor 48 un63 bmn 2026 sistem informasi manajemen aset negara", {5182}, "number"),
    ("penilaian dan evaluasi beban kinerja dosen nomor 4 tahun 2019", {41}, "number"),
    ("kewajiban publikasi ilmiah hasil penelitian dosen nomor 185 tahun 2019", {117}, "number"),
    ("pemberhentian rektor UPN Veteran Jawa Timur periode 2018-2022", {5180}, "title"),
    ("tata cara pemilihan rektor universitas UPN Veteran", {5188}, "title"),
    ("pengelolaan kampus ramah lingkungan green campus berkelanjutan", {5186}, "semantic"),
    ("perubahan aturan tata naskah dinas lingkungan UPN Veteran", {5187}, "semantic"),
    ("halal bi halal 2024 sebelum hari raya idul fitri", {5183}, "semantic"),
    ("perjanjian kerja sama antara RS UNAIR dan UPNVJT", {5184}, "semantic"),
    ("libur nasional dan cuti bersama idul fitri 1445 hijriyah", {5189}, "semantic"),
    ("resep martabak keju spesial ala rumahan", set(), "unanswerable"),
    ("pemilihan ketua rt kelurahan di kota gras", set(), "unanswerable"),
]


def doc_level(rows, limit):
    seen, out = set(), []
    for row in rows:
        did = int(row["document_id"])
        if did in seen:
            continue
        seen.add(did)
        out.append(did)
        if len(out) >= limit:
            break
    return out


def metrics(ranked, expected, k):
    hits = {ranked[i]: i + 1 for i in range(len(ranked[:k])) if ranked[i] in expected}
    n = len(expected)
    return {
        "recall": (len(hits) / n) if n else 0.0,
        "precision": (len(hits) / k) if n else 0.0,
        "mrr": max((1.0 / r for r in hits.values()), default=0.0),
        "ndcg@k": (sum(1.0 / math.log2(r + 1) for r in hits.values())
                   / sum(1.0 / math.log2(i + 1) for i in range(1, min(n, 10) + 1)))
                   if n else 0.0,
        "hit_at": (min(hits.values()) if hits else None),
    }


def run_mode(mode, q, k=40):
    t0 = time.perf_counter()
    if mode == "lexical":
        rows = retrieval.lexical(q, None, k)
    elif mode == "semantic":
        qv = ollama_client.embed_one(q)
        rows = retrieval.semantic(qv, None, k)
    else:
        res = retrieval.hybrid(q, None, 10)
        rows = [{"document_id": r["document_id"]} for r in res["results"]]
    lat = time.perf_counter() - t0
    return doc_level(rows, 10), lat


def main():
    out = {}
    for mode in ("lexical", "semantic", "hybrid"):
        per_query, latencies = [], []
        sums = {"recall@5": 0.0, "recall@10": 0.0, "precision@5": 0.0,
                "precision@10": 0.0, "mrr": 0.0, "ndcg@10": 0.0}
        for q, expected, intent in CASES:
            ranked, lat = run_mode(mode, q)
            latencies.append(lat)
            m5 = metrics(ranked, expected, 5)
            m10 = metrics(ranked, expected, 10)
            per_query.append({
                "query": q, "intent": intent,
                "expected": sorted(expected) or "none",
                "ranked10": ranked,
                "ranked5": ranked[:5],
                "recall_at_5": m5["recall"], "recall_at_10": m10["recall"],
                "precision_at_5": m5["precision"], "precision_at_10": m10["precision"],
                "mrr_at_5": m5["mrr"], "ndcg_at_10": m10["ndcg@k"],
                "hit_at": m5["hit_at"], "latency_s": round(lat, 3),
            })
            sums["recall@5"] += m5["recall"]
            sums["recall@10"] += m10["recall"]
            sums["precision@5"] += m5["precision"]
            sums["precision@10"] += m10["precision"]
            sums["mrr"] += m5["mrr"]
            sums["ndcg@10"] += m10["ndcg@k"]
        n = len([c for c in CASES if c[1]]) or 1
        srt = sorted(latencies)
        out[mode] = {
            "n_queries": len(CASES),
            "n_answerable": n,
            "aggregate": {k: round(v / n, 4) for k, v in sums.items()},
            "latency_p50_s": round(srt[int(0.5 * (len(srt) - 1))], 4),
            "latency_p95_s": round(srt[int(0.95 * (len(srt) - 1))], 4),
            "queries": per_query,
        }
    return out


if __name__ == "__main__":
    result = main()
    with open("/tmp/ir_modes_result.json", "w", encoding="utf-8") as fh:
        json.dump(result, fh, ensure_ascii=False, indent=2)
    print("wrote /tmp/ir_modes_result.json")
