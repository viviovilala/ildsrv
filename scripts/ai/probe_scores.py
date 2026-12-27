"""Inspect lexical/semantic score distributions for calibration."""
import json

from app import ollama_client, retrieval


def show(q):
    print("=" * 70)
    print("Q:", q)
    vec = ollama_client.embed_one(q)
    sem = retrieval.semantic(vec, None, 10)
    print("semantic top:")
    for r in sem[:8]:
        print(f"  {r['document_id']:>5}  {r['score']:.4f}  {(r.get('title') or '')[:60]}")
    lex = retrieval.lexical(q, None, 10)
    print("lexical top:")
    for r in lex[:8]:
        print(f"  {r['document_id']:>5}  {r['score']:.4f}  {(r.get('title') or '')[:60]}")
    ex = retrieval.exact_candidates(q, None)
    print("exact:", [(r["document_id"], (r.get("title") or "")[:40]) for r in ex[:5]])


for q in [
    "pemberhentian rektor UPN Veteran Jawa Timur periode 2022-2026",
    "resep martabak keju spesial ala rumahan",
    "pengelolaan kampus ramah lingkungan green campus berkelanjutan",
]:
    show(q)
