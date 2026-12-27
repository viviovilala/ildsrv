#!/usr/bin/env python3
"""Measure semantic retrieval and RRF fusion inside the AI container.

    docker cp testing/acceptance/accept_semantic.py <ai-container>:/tmp/
    docker exec <ai-container> python /tmp/accept_semantic.py

Ollama is not needed: every chunk already has a persisted 768-dim embedding,
so a stored chunk vector can stand in for the query vector. That exercises the
real `retrieval.semantic()` SQL, the `retrieval._rrf()` fusion maths and the
`jdih_public_document_ids` scope predicate, which is what the report needs.

This script never writes to the database.
"""
import sys

sys.path.insert(0, "/app")

from app import db, retrieval  # noqa: E402
from app.config import settings  # noqa: E402

_pass = 0
_fail = 0


def check(name, ok, detail=""):
    global _pass, _fail
    if ok:
        _pass += 1
    else:
        _fail += 1
    print(f"{'PASS' if ok else 'FAIL'}  {name}" + (f" :: {detail}" if detail else ""))


def _parse_vector(value):
    """pgvector hands back a '[0.1,0.2,...]' string; convert to floats."""
    if isinstance(value, str):
        return [float(x) for x in value.strip("[]").split(",") if x.strip()]
    return [float(x) for x in value]


def main() -> int:
    print("== semantic retrieval and RRF fusion ==")
    print(f"   embed_model={settings.embed_model} dim={settings.embed_dim}"
          f" rrf_k={settings.rrf_k} lex_w={settings.lexical_weight} sem_w={settings.semantic_weight}")

    with db.conn() as c:
        row = c.execute(
            "SELECT chunk_id, embedding FROM public.jdih_ai_chunks "
            "WHERE embedding IS NOT NULL AND embed_model=%s "
            "ORDER BY chunk_id LIMIT 1",
            (settings.embed_model,),
        ).fetchone()
    check("a stored query vector is available", row is not None and row["embedding"] is not None)
    if not row:
        return 1

    qvec = _parse_vector(row["embedding"])
    qchunk = int(row["chunk_id"])

    # --- semantic() against the real corpus --------------------------------
    sem = retrieval.semantic(qvec, None, 10)
    check("semantic retrieval returns candidates", len(sem) > 0, f"n={len(sem)}")
    if sem:
        check("semantic scores are in [0,1]",
              all(-0.01 <= float(r["score"]) <= 1.01 for r in sem),
              f"top={float(sem[0]['score']):.4f} min={float(sem[-1]['score']):.4f}")
        check("semantic results are ordered by similarity",
              all(float(sem[i]["score"]) >= float(sem[i + 1]["score"]) for i in range(len(sem) - 1)),
              f"top={float(sem[0]['score']):.4f}")
        # The identity vector must retrieve its own chunk first.
        check("querying with a chunk vector returns that chunk first",
              int(sem[0]["chunk_id"]) == qchunk,
              f"expected={qchunk} got={sem[0]['chunk_id']}")
        # Scope: every id must be inside the public view.
        ids = [int(r["document_id"]) for r in sem]
        with db.conn() as c:
            pub = {int(r["id"]) for r in c.execute(
                "SELECT id FROM public.jdih_public_document_ids WHERE id = ANY(%s)", (ids,)
            ).fetchall()}
        check("semantic retrieval stays inside the public scope",
              set(ids) == pub, f"returned={len(set(ids))} public={len(pub)}")

    # --- RRF fusion maths ---------------------------------------------------
    lex = retrieval.lexical("peraturan rektor", None, 10)
    check("lexical retrieval returns candidates", len(lex) > 0, f"n={len(lex)}")
    if sem and lex:
        fused = retrieval._rrf([lex, sem], [settings.lexical_weight, settings.semantic_weight],
                               settings.rrf_k)
        check("RRF fuses both lists", len(fused) > 0, f"fused_chunks={len(fused)}")
        # A chunk present in both lists must outrank one present in only one.
        both = set(int(r["chunk_id"]) for r in lex) & set(int(r["chunk_id"]) for r in sem)
        only = (set(int(r["chunk_id"]) for r in lex) | set(int(r["chunk_id"]) for r in sem)) - both
        if both and only:
            best_both = max(fused[c] for c in both)
            best_only = max(fused[c] for c in only)
            check("a chunk in both lists outranks one in a single list",
                  best_both > best_only,
                  f"both={best_both:.5f} only={best_only:.5f}")
        check("RRF scores are positive and bounded",
              all(0 < v <= (settings.lexical_weight + settings.semantic_weight) / (settings.rrf_k + 1)
                  for v in fused.values()),
              f"max={max(fused.values()):.5f}")

    # --- hybrid() degradation flag -----------------------------------------
    res = retrieval.hybrid("peraturan rektor tentang kampus ramah lingkungan", None, 5)
    check("hybrid() reports its mode", res.get("mode") in ("hybrid", "lexical", "semantic"),
          f"mode={res.get('mode')} degraded={res.get('degraded')}")
    check("hybrid() flags degradation when embeddings are unavailable",
          bool(res.get("degraded")) or res.get("mode") == "hybrid",
          f"degraded={res.get('degraded')}")

    print(f"\n== summary ==\npass={_pass} fail={_fail}")
    return 0 if _fail == 0 else 1


if __name__ == "__main__":
    sys.exit(main())
