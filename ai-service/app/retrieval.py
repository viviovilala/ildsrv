"""Hybrid legal retrieval: exact metadata + lexical FTS + pgvector semantic, fused with RRF."""
import re

from . import db, ollama_client, textutil
from .config import settings

STOP = set("apa apakah yang dan di ke dari dalam untuk dengan pada oleh ini itu tentang bagaimana jelaskan ringkas rangkuman sebutkan peraturan dokumen hukum".split())
_NUMBER = re.compile(r"\b(?:nomor|no\.?)\s*([0-9]+[A-Za-z0-9./-]*)", re.IGNORECASE)

_DOC_FIELDS = """
    d.id AS document_id, d.judul AS title, d.nomor_peraturan AS number,
    d.tahun_terbit AS year, d.status AS legal_status, dt.name AS type_name,
    d.siridum_id,
    -- has_file must mirror what the site can actually serve. An annex whose
    -- akses_lampiran/pembatasan_lampiran is not public is withheld by
    -- /dokumen/download, so a document carrying only restricted annexes must
    -- not advertise a file. Without the access predicate this flag was true
    -- for documents whose download returns 404.
    (EXISTS (SELECT 1 FROM public.data_lampiran dl
             WHERE dl.id_dokumen = d.id
               AND COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') IN ('public', 'terbuka')
               AND COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') IN ('public', 'terbuka'))
     OR EXISTS (SELECT 1 FROM public.jdih_siridum_state s2
                WHERE s2.document_id = d.id AND s2.pdf_sha256 IS NOT NULL)) AS has_file
"""


def _norm_title(title) -> str:
    import re as _re
    t = (title or "").lower()
    t = _re.sub(r"[^a-z0-9]+", " ", t)
    return _re.sub(r"\s+", " ", t).strip()


def clean_query(q: str) -> str:
    return textutil.normalize(q or "")[: settings.max_query_len].strip()


def _tokens(q: str) -> list[str]:
    return [t for t in re.findall(r"[^\W_]+", q.lower()) if len(t) >= 2 and t not in STOP]


def _filter_sql(filters: dict | None, params: list) -> str:
    sql = ""
    f = filters or {}
    if f.get("document_id"):
        sql += " AND d.id = %s"
        params.append(int(f["document_id"]))
    if f.get("year"):
        sql += " AND d.tahun_terbit = %s"
        params.append(str(int(f["year"])))
    if f.get("type_id"):
        sql += " AND d.dokumen_type_id = %s"
        params.append(int(f["type_id"]))
    if f.get("status"):
        sql += " AND d.status = %s"
        params.append(str(f["status"]))
    return sql


def exact_candidates(q: str, filters: dict | None, k: int = 15):
    params: list = []
    f = filters or {}
    # Boost documents whose regulation number matches the parsed query number
    # (e.g. "nomor 53 tahun 2023", "nomor 741"), or whose id is named directly.
    # Full-query ILIKE is kept as a weaker fallback for title-only matches.
    num = _NUMBER.search(q)
    # Keep only the leading integer of the parsed number so "741-UN63-BAKK-2025"
    # or "48-UN63-BMN-2026" match `d.nomor_peraturan` values like "741" or
    # "48/UN63/BMN/2026". Stripping only leading/trailing separators left the
    # interior hyphenated segments in place and made exact-boost misses.
    num_val = None
    if num:
        _lead = re.match(r"\s*(\d+)", num.group(1))
        num_val = _lead.group(1).lstrip("0") or "0" if _lead else None
    # Year disambiguates when two records share the same number (e.g. query
    # "nomor 4 tahun 2019" must not match an unrelated record numbered "4"/2024).
    _year = re.search(r"\btahun\s+(\d{4})\b", q, re.IGNORECASE)
    year_val = _year.group(1) if _year else None
    clauses, params = [], []
    if f.get("document_id"):
        clauses.append("d.id = %s")
        params.append(int(f["document_id"]))
    else:
        if num_val:
            clauses.append("d.nomor_peraturan ILIKE %s")
            params.append(f"%{num_val}%")
        clauses.append("d.nomor_peraturan ILIKE %s")
        params.append(f"%{q}%")
        clauses.append("d.judul ILIKE %s")
        params.append(f"%{q}%")
    where = "(" + " OR ".join(clauses) + ")"
    sql = f"""
        SELECT {_DOC_FIELDS}
        FROM public.jdih_public_document_ids p
        JOIN public.document d ON d.id = p.id
        LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
        WHERE {where} {_filter_sql({k: v for k, v in f.items() if k != 'document_id'}, params)}
        ORDER BY (d.nomor_peraturan ILIKE %s) DESC, d.id DESC
        LIMIT %s
    """
    params.extend([f"%{num_val or q}%", k])
    with db.conn() as c:
        rows = c.execute(sql, params).fetchall()
    if num_val and year_val:
        # Stable re-order: number+year match first, preserving the SQL order within.
        _num_lead = re.match(r"\s*(\d+)", num_val)
        _lead_val = _num_lead.group(1).lstrip("0") if _num_lead else None
        rows.sort(key=lambda r: _leading_num(r) == _lead_val and str(r.get("year")) == year_val, reverse=True)
    return rows


def _leading_num(row) -> str:
    m = re.match(r"\s*(\d+)", str(row.get("number") or ""))
    return m.group(1).lstrip("0") if m else ""


def lexical(q: str, filters: dict | None, k: int):
    params: list = [q, q]
    sql = f"""
        SELECT c.chunk_id, c.document_id, c.page_start, c.page_end, c.heading, c.pasal,
               c.raw_text, c.is_metadata_only,
               ts_rank_cd(c.tsvector, plainto_tsquery('simple', %s)) AS score,
               {_DOC_FIELDS}
        FROM public.jdih_ai_chunks c
        JOIN public.jdih_public_document_ids p ON p.id = c.document_id
        JOIN public.document d ON d.id = c.document_id
        LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
        WHERE c.tsvector @@ plainto_tsquery('simple', %s)
        {_filter_sql(filters, params)}
        ORDER BY score DESC, c.chunk_id
        LIMIT %s
    """
    params.append(k)
    try:
        with db.conn() as c:
            return c.execute(sql, params).fetchall()
    except Exception:
        toks = _tokens(q)
        if not toks:
            return []
        like = " AND ".join(["c.normalized_text ILIKE %s"] * len(toks))
        p2: list = [f"%{t}%" for t in toks]
        sql2 = f"""
            SELECT c.chunk_id, c.document_id, c.page_start, c.page_end, c.heading, c.pasal,
                   c.raw_text, c.is_metadata_only, 0.01 AS score, {_DOC_FIELDS}
            FROM public.jdih_ai_chunks c
            JOIN public.jdih_public_document_ids p ON p.id = c.document_id
            JOIN public.document d ON d.id = c.document_id
            LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
            WHERE {like} {_filter_sql(filters, p2)}
            LIMIT %s
        """
        p2.append(k)
        with db.conn() as c:
            return c.execute(sql2, p2).fetchall()


def semantic(qvec: list[float], filters: dict | None, k: int):
    params: list = [db.vector_literal(qvec), settings.embed_model]
    sql = f"""
        SELECT c.chunk_id, c.document_id, c.page_start, c.page_end, c.heading, c.pasal,
               c.raw_text, c.is_metadata_only,
               1 - (c.embedding <=> %s::vector) AS score, {_DOC_FIELDS}
        FROM public.jdih_ai_chunks c
        JOIN public.jdih_public_document_ids p ON p.id = c.document_id
        JOIN public.document d ON d.id = c.document_id
        LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
        WHERE c.embedding IS NOT NULL AND c.embed_model = %s
        {_filter_sql(filters, params)}
        ORDER BY c.embedding <=> %s::vector
        LIMIT %s
    """
    params.append(db.vector_literal(qvec))
    params.append(k)
    with db.conn() as c:
        return c.execute(sql, params).fetchall()


def _rrf(ranked_lists, weights, k):
    fused: dict[int, float] = {}
    for rows, w in zip(ranked_lists, weights):
        for rank, row in enumerate(rows, start=1):
            cid = row["chunk_id"]
            fused[cid] = fused.get(cid, 0.0) + w / (k + rank)
    return fused


def _fuse(q: str, filters: dict | None):
    cand = settings.candidate_k
    exact = exact_candidates(q, filters)
    lex = lexical(q, filters, cand)
    mode, degraded, sem = "hybrid", False, []
    try:
        sem = semantic(ollama_client.embed_one(q), filters, cand)
    except ollama_client.OllamaError:
        degraded, mode = True, "lexical"

    if settings.hybrid_enabled and sem and lex:
        fused = _rrf([lex, sem], [settings.lexical_weight, settings.semantic_weight], settings.rrf_k)
    elif lex:
        fused = _rrf([lex], [1.0], settings.rrf_k)
        mode = "lexical"
    elif sem:
        fused = _rrf([sem], [1.0], settings.rrf_k)
        mode = "semantic"
    else:
        fused = {}

    exact_rank = {r["document_id"]: i for i, r in enumerate(exact)}
    by_chunk = {r["chunk_id"]: r for r in (lex + sem)}
    scored = []
    for cid, score in fused.items():
        row = by_chunk.get(cid)
        if not row:
            continue
        did = row["document_id"]
        if did in exact_rank:
            score += 1.0 / (1 + exact_rank[did])
        scored.append((score, row))
    scored.sort(key=lambda x: -x[0])
    return scored, exact, mode, degraded, {
        "lexical_n": len(lex), "semantic_n": len(sem), "exact_n": len(exact),
        "max_sem": max((r["score"] for r in sem), default=0.0),
        "max_lex": max((r["score"] for r in lex), default=0.0),
    }


def retrieve_chunks(q: str, filters: dict | None, limit: int):
    """Chunk-level evidence with diversity (max 2 chunks per document)."""
    scored, exact, mode, degraded, meta = _fuse(q, filters)
    out, per_doc = [], {}
    for score, row in scored:
        did = row["document_id"]
        if per_doc.get(did, 0) >= 2:
            continue
        per_doc[did] = per_doc.get(did, 0) + 1
        out.append({**row, "fused_score": score})
        if len(out) >= limit:
            break
    return out, exact, mode, degraded, meta


def hybrid(q: str, filters: dict | None = None, limit: int = 10) -> dict:
    q = clean_query(q)
    if not q:
        return {"status": "insufficient_evidence", "results": [], "retrieval": {}, "mode": "hybrid", "query": q}
    chunks, exact, mode, degraded, meta = retrieve_chunks(q, filters, settings.search_chunks)

    # Consolidate near-identical documents (e.g. SIRIDUM twin vs native ILDIS copy),
    # preferring the representative that carries a downloadable PDF.
    num = _NUMBER.search(q)
    # Keep only the leading integer of the parsed number (see exact_candidates).
    num_val = None
    if num:
        _lead = re.match(r"\s*(\d+)", num.group(1))
        num_val = _lead.group(1).lstrip("0") or "0" if _lead else None
    _y = re.search(r"\btahun\s+(\d{4})\b", q, re.IGNORECASE)
    year_val = _y.group(1) if _y else None

    def _num_match(row) -> bool:
        # Compare only the leading integer on both sides. The query number may
        # be a full identifier ("741-UN63-BAKK-2025") while `d.nomor_peraturan`
        # stores the bare number ("741") or a slashed variant, so a full-string
        # comparison silently misses every PDF-bearing native copy.
        if not num_val:
            return False
        lead = re.match(r"\s*(\d+)", num_val)
        if not lead:
            return False
        m = re.match(r"\s*(\d+)", str(row.get("number") or ""))
        if not (m and m.group(1).lstrip("0") == lead.group(1).lstrip("0")):
            return False
        if year_val:
            return str(row.get("year")) == year_val
        return True

    def _exact_year_mismatch(row) -> bool:
        """True when the query states a year that the row's `year` contradicts."""
        return bool(year_val) and str(row.get("year")) != year_val

    groups: dict[str, dict] = {}
    for row in chunks:
        key = _norm_title(row.get("title")) or f"id:{row['document_id']}"
        score = float(row.get("fused_score", 0))
        g = groups.get(key)
        if g is None:
            groups[key] = {"row": row, "score": score, "file": row if row.get("has_file") else None}
        else:
            # A document whose regulation number strictly matches the query is the
            # canonical representative of a duplicate-title group.
            if score > g["score"]:
                if not _num_match(g["row"]):
                    g["score"], g["row"] = score, row
            elif _num_match(row) and not _num_match(g["row"]):
                g["row"] = row
            if row.get("has_file"):
                g["file"] = row
    for r in exact:
        key = _norm_title(r.get("title")) or f"id:{r['document_id']}"
        g = groups.get(key)
        # The exact_candidates() list is ordered by "number matches query" first,
        # so use its rank as the injection strength: a true number match outranks
        # weak chunk-level RRF hits (~0.016-0.033) and surfaces even a chunkless doc.
        # A candidate whose year disagrees with the stated query year is actively
        # penalised (near-zero boost) so it cannot outrank genuine weak matches.
        exact_rank = exact.index(r)
        if _num_match(r):
            # True number match. When the query ALSO states a year, this is a
            # full identifier match and outranks everything else. Without a year
            # (e.g. "Nomor 48-UN63-BMN-2026"), a same-number chunk-carrying
            # document still needs to outrank unrelated chunks that only fused
            # by pure rank (max ~0.5). Use 0.6 for both to dominate that band.
            boost = 0.6 / (1 + exact_rank)
        elif _exact_year_mismatch(r):
            # Same number, wrong year (e.g. query says 2019, row is 2023). Inject
            # at near-zero strength so it cannot outrank genuine weak matches but
            # still appears if nothing better exists in the corpus.
            boost = 0.001
        else:
            boost = 0.025
        if g is None:
            groups[key] = {"row": {**r, "raw_text": "", "fused_score": boost},
                           "score": boost, "file": r if r.get("has_file") else None}
        elif _num_match(r) and not _num_match(g["row"]) and not _exact_year_mismatch(r):
            g["row"] = {**r, "raw_text": g["row"].get("raw_text", "")}
            g["score"] = max(g["score"], boost)
            if r.get("has_file"):
                g["file"] = r

    ranked = sorted(groups.values(), key=lambda g: -g["score"])
    results = []
    for i, g in enumerate(ranked[:limit], start=1):
        row = {**(g["file"] or g["row"]), "fused_score": g["score"]}
        results.append(_result_row(row, i))

    max_sem = float(meta.get("max_sem", 0.0))
    grounded_enough = (
        bool(results)
        and (max_sem >= settings.min_semantic_similarity
             or meta.get("lexical_n", 0) > 0
             or bool(exact))
    )
    status = "ok" if grounded_enough else "insufficient_evidence"
    if not grounded_enough:
        results = []
    if degraded:
        status = "degraded" if results else "degraded"

    return {
        "status": status, "mode": mode, "degraded": degraded, "query": q,
        "results": results,
        "retrieval": {**meta, "fused_docs": len(ranked), "embed_model": settings.embed_model,
                      "llm_model": settings.ollama_model},
    }


def _result_row(row: dict, rank: int) -> dict:
    did = int(row["document_id"])
    excerpt = re.sub(r"\s+", " ", (row.get("raw_text") or "")).strip()[:600]
    return {
        "document_id": did,
        "title": row.get("title"),
        "number": row.get("number"),
        "year": row.get("year"),
        "type": row.get("type_name"),
        "legal_status": row.get("legal_status"),
        "excerpt": excerpt,
        "page_start": row.get("page_start"),
        "page_end": row.get("page_end"),
        "is_metadata_only": bool(row.get("is_metadata_only")),
        "has_file": bool(row.get("has_file")),
        "rank": rank,
        "score": round(float(row.get("fused_score", 0)), 6),
        "url": f"/dokumen/view/{did}",
        "source_id": row.get("siridum_id"),
    }
