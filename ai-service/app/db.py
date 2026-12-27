"""PostgreSQL access (target JDIH `siridum`). Only published scope is ever exposed."""
from contextlib import contextmanager

import psycopg
from psycopg.rows import dict_row
from psycopg_pool import ConnectionPool

from .config import settings

_pool: ConnectionPool | None = None


def pool() -> ConnectionPool:
    global _pool
    if _pool is None:
        conninfo = (
            f"host={settings.db_host} port={settings.db_port} dbname={settings.db_name} "
            f"user={settings.db_user} password={settings.db_password} connect_timeout=8"
        )
        _pool = ConnectionPool(conninfo, min_size=1, max_size=6, open=True, kwargs={"row_factory": dict_row})
    return _pool


@contextmanager
def conn():
    with pool().connection() as c:
        yield c


def vector_literal(vec: list[float]) -> str:
    return "[" + ",".join(f"{x:.7f}" for x in vec) + "]"


def public_document(doc_id: int):
    with conn() as c:
        return c.execute(
            """
            SELECT d.id, d.judul, d.nomor_peraturan, d.tahun_terbit, d.jenis_peraturan,
                   d.bentuk_peraturan, d.status, d.abstrak, d.tanggal_penetapan,
                   d.tanggal_pengundangan, d.tempat_terbit, d.siridum_id,
                   dt.name AS type_name,
                   s.pdf_sha256, s.index_status, s.indexed_text,
                   (SELECT dl.dokumen_lampiran FROM public.data_lampiran dl
                     WHERE dl.id_dokumen = d.id
                       AND COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') IN ('public', 'terbuka')
                       AND COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') IN ('public', 'terbuka')
                     ORDER BY dl.id LIMIT 1) AS lampiran_file
            FROM public.jdih_public_document_ids p
            JOIN public.document d ON d.id = p.id
            LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
            LEFT JOIN public.jdih_siridum_state s ON s.document_id = d.id
            WHERE d.id = %s
              -- Restricted annexes (personal data) are never summarised or cited.
              AND NOT EXISTS (
                  SELECT 1 FROM public.data_lampiran dl
                  WHERE dl.id_dokumen = d.id
                    AND (COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') NOT IN ('public', 'terbuka')
                         OR COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') NOT IN ('public', 'terbuka'))
              )
            """,
            (doc_id,),
        ).fetchone()


def public_documents():
    with conn() as c:
        return c.execute(
            """
            SELECT d.id, d.judul, d.nomor_peraturan, d.tahun_terbit, d.jenis_peraturan,
                   d.bentuk_peraturan, d.status, d.abstrak, d.tanggal_penetapan,
                   d.tanggal_pengundangan, d.tempat_terbit, d.siridum_id,
                   dt.name AS type_name,
                   s.pdf_sha256, s.index_status, s.indexed_text,
                   (SELECT dl.dokumen_lampiran FROM public.data_lampiran dl
                     WHERE dl.id_dokumen = d.id
                       AND COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') IN ('public', 'terbuka')
                       AND COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') IN ('public', 'terbuka')
                     ORDER BY dl.id LIMIT 1) AS lampiran_file
            FROM public.jdih_public_document_ids p
            JOIN public.document d ON d.id = p.id
            LEFT JOIN public.document_type dt ON dt.id = d.dokumen_type_id
            LEFT JOIN public.jdih_siridum_state s ON s.document_id = d.id
            -- Never ingest documents whose annex is restricted (personal data).
            WHERE NOT EXISTS (
                SELECT 1 FROM public.data_lampiran dl
                WHERE dl.id_dokumen = d.id
                  AND (COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') NOT IN ('public', 'terbuka')
                       OR COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') NOT IN ('public', 'terbuka'))
            )
            ORDER BY d.id
            """
        ).fetchall()


def is_public(doc_id: int) -> bool:
    with conn() as c:
        row = c.execute("SELECT 1 AS ok FROM public.jdih_public_document_ids WHERE id=%s", (doc_id,)).fetchone()
        return bool(row)


def has_restricted_annex(doc_id: int) -> bool:
    """True when any annex of the document is restricted (personal data).

    Mirrors the NOT EXISTS filter in public_document(s), but as a positive
    check so ingestion can fail closed on its own.
    """
    with conn() as c:
        row = c.execute(
            """
            SELECT 1 AS restricted FROM public.data_lampiran dl
            WHERE dl.id_dokumen = %s
              AND (COALESCE(NULLIF(dl.akses_lampiran, ''), 'public') NOT IN ('public', 'terbuka')
                   OR COALESCE(NULLIF(dl.pembatasan_lampiran, ''), 'public') NOT IN ('public', 'terbuka'))
            LIMIT 1
            """,
            (doc_id,),
        ).fetchone()
        return bool(row)
