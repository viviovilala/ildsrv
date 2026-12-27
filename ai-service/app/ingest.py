"""Idempotent ingestion: PDF/OCR extraction -> structure-aware chunks -> real embeddings."""
import hashlib
import json
import os
import subprocess
import tempfile
from pathlib import Path

from . import db, ollama_client, textutil
from .config import settings

BATCH = 16


def _sha(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8", "replace")).hexdigest()


def _resolve_pdf(doc: dict) -> Path | None:
    sir = doc.get("siridum_id")
    sha = doc.get("pdf_sha256")
    if sir and sha and len(sha) == 64:
        p = Path(settings.pdf_root) / f"{int(sir)}-{sha}.pdf"
        if p.is_file() and not p.is_symlink():
            return p
    # Native ILDIS documents keep their original upload filename.
    name = (doc.get("lampiran_file") or "").strip()
    if name and "/" not in name and "\\" not in name and not name.startswith("."):
        p = Path(settings.native_upload_root) / name
        if p.is_file() and not p.is_symlink():
            return p
    return None


def _pdftotext(path: Path) -> str:
    try:
        out = subprocess.run(
            ["pdftotext", "-layout", "-enc", "UTF-8", str(path), "-"],
            capture_output=True, timeout=90, check=True,
        ).stdout
        return out.decode("utf-8", "replace")
    except (OSError, subprocess.SubprocessError):
        return ""


def _ocr_pdf(path: Path) -> str:
    """Page-level OCR fallback for scanned PDFs (ind+eng)."""
    try:
        with tempfile.TemporaryDirectory() as tmp:
            subprocess.run(["pdftoppm", "-r", "200", "-png", str(path), f"{tmp}/page"],
                           capture_output=True, timeout=180, check=True)
            texts = []
            for img in sorted(Path(tmp).glob("page*.png")):
                r = subprocess.run(["tesseract", str(img), "stdout", "-l", "ind+eng"],
                                   capture_output=True, timeout=120)
                texts.append(r.stdout.decode("utf-8", "replace"))
            return "\f".join(texts)
    except (OSError, subprocess.SubprocessError):
        return ""


def _extract(doc: dict) -> tuple[str, str, str | None]:
    """Return (text, status, error_code)."""
    indexed = (doc.get("indexed_text") or "").strip()
    if indexed:
        return indexed, "ready", None
    pdf = _resolve_pdf(doc)
    if pdf is None:
        return "", "metadata_only", "missing_file"
    text = _pdftotext(pdf).strip()
    if textutil.estimate_tokens(text) >= 40:
        return text, "ready", None
    ocr = _ocr_pdf(pdf).strip()
    if textutil.estimate_tokens(ocr) >= 40:
        return ocr, "ready", "ocr"
    return "", "ocr_required", "ocr_required"


def _chunks_for(doc: dict) -> tuple[list[dict], str, str | None, int]:
    text, status, err = _extract(doc)
    if status == "ready" and text:
        chunks = textutil.structure_chunks(
            text,
            target=settings.chunk_target_tokens,
            overlap=settings.chunk_overlap_tokens,
            min_tokens=settings.chunk_min_tokens,
            max_tokens=settings.chunk_max_tokens,
        )
        if chunks:
            return chunks, "ready", err, len(textutil.pages(text))
    meta = textutil.metadata_text(doc)
    return (
        [{"text": meta, "page_start": None, "page_end": None,
          "heading": None, "pasal": None, "metadata_only": True}],
        "metadata_only",
        "missing_file" if err in (None, "missing_file") else err,
        0,
    )


def _hash(doc: dict, embed_digest: str | None) -> str:
    payload = {
        "id": doc["id"], "judul": doc.get("judul"), "nomor": doc.get("nomor_peraturan"),
        "tahun": doc.get("tahun_terbit"), "type": doc.get("type_name"),
        "status": doc.get("status"), "abstrak": doc.get("abstrak"),
        "pdf": doc.get("pdf_sha256"), "indexed_len": len(doc.get("indexed_text") or ""),
        "parser": settings.parser_version, "chunker": settings.chunker_version,
        "embed": settings.embed_model, "digest": embed_digest,
    }
    if doc.get("lampiran_file"):
        payload["lampiran"] = doc["lampiran_file"]
    return _sha(json.dumps(payload, sort_keys=True, default=str))


def _existing(c, doc_id: int):
    return c.execute(
        "SELECT metadata_hash, index_generation, index_status FROM public.jdih_ai_documents WHERE document_id=%s",
        (doc_id,),
    ).fetchone()


def index_document(doc: dict, embed_digest: str | None = None, force: bool = False) -> str:
    # Fail closed: a restricted annex (personal data) must never be indexed,
    # whatever caller reaches this function (rebuild task, single-document job).
    if db.has_restricted_annex(int(doc["id"])):
        with db.conn() as c:
            c.execute("DELETE FROM public.jdih_ai_chunks WHERE document_id=%s", (doc["id"],))
            c.execute(
                """
                INSERT INTO public.jdih_ai_documents(document_id, metadata_hash, index_status, error_code, updated_at)
                VALUES (%s,'','restricted','restricted',now())
                ON CONFLICT (document_id) DO UPDATE SET index_status='restricted',
                  error_code='restricted', updated_at=now()
                """,
                (doc["id"],),
            )
        return "restricted"
    h = _hash(doc, embed_digest)
    with db.conn() as c:
        ex = _existing(c, doc["id"])
        if ex and not force and ex["metadata_hash"] == h and ex["index_status"] in ("ready", "metadata_only"):
            return ex["index_status"]
        gen = (ex["index_generation"] + 1) if ex else 1
        chunks, status, err, page_count = _chunks_for(doc)

    vectors: list[list[float]] = []
    try:
        for i in range(0, len(chunks), BATCH):
            batch = [textutil.search_text(ch["text"]) or ch["text"] for ch in chunks[i:i + BATCH]]
            vectors.extend(ollama_client.embed(batch))
    except Exception:
        # Extraction already succeeded; only the embedding model is
        # unavailable. That is a property of this indexing run, not of the
        # document: a document with no extractable PDF is `metadata_only`
        # whether or not Ollama happens to be up. Record the extraction
        # outcome and let the caller count the run as failed, so the document
        # is not relabelled `failed` and its existing chunks are kept.
        _record_extraction_outcome(doc["id"], status, err, len(chunks))
        raise

    with db.conn() as c:
        c.execute("DELETE FROM public.jdih_ai_chunks WHERE document_id=%s", (doc["id"],))
        for no, (ch, vec) in enumerate(zip(chunks, vectors), start=1):
            normalized = textutil.search_text(ch["text"])
            c.execute(
                """
                INSERT INTO public.jdih_ai_chunks
                  (document_id, generation, chunk_no, page_start, page_end, heading, pasal,
                   raw_text, normalized_text, is_metadata_only, checksum, tsvector,
                   embedding, embed_model, embed_digest)
                VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,to_tsvector('simple',%s),
                        %s::vector,%s,%s)
                """,
                (doc["id"], gen, no, ch.get("page_start"), ch.get("page_end"),
                 ch.get("heading"), ch.get("pasal"), ch["text"], normalized,
                 bool(ch.get("metadata_only")), _sha(ch["text"]), normalized,
                 db.vector_literal(vec), settings.embed_model, embed_digest),
            )
        c.execute(
            """
            INSERT INTO public.jdih_ai_documents
              (document_id, revision, file_sha256, metadata_hash, index_generation,
               parser_version, chunker_version, embed_model, embed_digest, index_status,
               error_code, page_count, char_count, indexed_at, updated_at)
            VALUES (%s,1,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,now(),now())
            ON CONFLICT (document_id) DO UPDATE SET
              file_sha256=excluded.file_sha256, metadata_hash=excluded.metadata_hash,
              index_generation=excluded.index_generation, parser_version=excluded.parser_version,
              chunker_version=excluded.chunker_version, embed_model=excluded.embed_model,
              embed_digest=excluded.embed_digest, index_status=excluded.index_status,
              error_code=excluded.error_code, page_count=excluded.page_count,
              char_count=excluded.char_count, indexed_at=now(), updated_at=now()
            """,
            (doc["id"], doc.get("pdf_sha256"), h, gen, settings.parser_version,
             settings.chunker_version, settings.embed_model, embed_digest, status, err,
             page_count, sum(len(ch["text"]) for ch in chunks)),
        )
    return status


def index_all(force: bool = False) -> dict:
    digest = ollama_client.model_digest(settings.embed_model)
    docs = db.public_documents()
    stats = {"total": len(docs), "indexed": 0, "skipped": 0, "failed": 0, "statuses": {}}
    for doc in docs:
        try:
            before = _status_of(doc["id"])
            status = index_document(doc, embed_digest=digest, force=force)
            stats["statuses"][status] = stats["statuses"].get(status, 0) + 1
            if before == status and not force:
                stats["skipped"] += 1
            else:
                stats["indexed"] += 1
        except Exception as exc:  # noqa: BLE001 - record safe code only
            stats["failed"] += 1
            _record_error(doc["id"], type(exc).__name__)
    return stats


def _status_of(doc_id: int) -> str | None:
    with db.conn() as c:
        row = c.execute("SELECT index_status FROM public.jdih_ai_documents WHERE document_id=%s", (doc_id,)).fetchone()
        return row["index_status"] if row else None


def _record_extraction_outcome(doc_id: int, status: str, err: str | None, chunk_count: int):
    """Persist the extraction result when only the embedding step failed.

    `status` is what extraction determined (`metadata_only` or `ready`). The
    existing chunks are deliberately left in place: they are valid, already
    embedded metadata/text, and deleting them would lose index coverage for a
    transient dependency failure.

    `index_status` stays an extraction fact. The transient embedding error is
    kept in `error_code` so the run's failure is still visible, and because
    `embed_digest` was NULL at hash time the next run with the model available
    will not skip this document.
    """
    if status not in ("metadata_only", "ready"):
        return
    try:
        with db.conn() as c:
            c.execute(
                """
                INSERT INTO public.jdih_ai_documents
                  (document_id, metadata_hash, index_status, error_code, char_count, updated_at)
                VALUES (%s,'',%s,%s,%s,now())
                ON CONFLICT (document_id) DO UPDATE SET
                  index_status = CASE
                    WHEN public.jdih_ai_documents.index_status = 'restricted' THEN 'restricted'
                    ELSE excluded.index_status
                  END,
                  error_code = excluded.error_code,
                  updated_at = now()
                """,
                (doc_id, status, err, chunk_count),
            )
    except Exception:  # noqa: BLE001
        pass


def _record_error(doc_id: int, code: str):
    try:
        with db.conn() as c:
            c.execute(
                """
                INSERT INTO public.jdih_ai_documents(document_id, metadata_hash, index_status, error_code, updated_at)
                VALUES (%s,'', 'failed', %s, now())
                ON CONFLICT (document_id) DO UPDATE SET
                  index_status = CASE
                    WHEN public.jdih_ai_documents.index_status IN ('restricted', 'ready', 'metadata_only')
                    THEN public.jdih_ai_documents.index_status
                    ELSE 'failed'
                  END,
                  error_code=%s,
                  updated_at=now()
                """,
                (doc_id, code, code),
            )
    except Exception:  # noqa: BLE001
        pass


def index_status() -> dict:
    with db.conn() as c:
        rows = c.execute(
            "SELECT index_status, count(*) AS n FROM public.jdih_ai_documents GROUP BY index_status"
        ).fetchall()
        chunks = c.execute("SELECT count(*) AS n FROM public.jdih_ai_chunks").fetchone()["n"]
        with_vec = c.execute("SELECT count(*) AS n FROM public.jdih_ai_chunks WHERE embedding IS NOT NULL").fetchone()["n"]
        public_n = c.execute("SELECT count(*) AS n FROM public.jdih_public_document_ids").fetchone()["n"]
    return {
        "public_documents": public_n,
        "chunks": chunks,
        "chunks_with_embedding": with_vec,
        "by_status": {r["index_status"]: r["n"] for r in rows},
    }
