"""Regression test: extraction status must not be relabelled by an embedding outage.

Runs against the AI service code with a fake database connection, so it needs
no PostgreSQL and touches no production row. It asserts the defect fixed in
ai-service/app/ingest.py: a document whose extraction already resolved to
`metadata_only` (no authorized PDF) must keep that status when only the
embedding model is unavailable; the transient error is recorded separately and
the run still counts as failed.

Usage (inside the AI container, source mounted or copied):
    python testing/acceptance/test_ingest_status.py
"""
import contextlib
import sys
import types

sys.path.insert(0, "/src")

from app import ingest, ollama_client  # noqa: E402


class FakeCursor:
    def __init__(self, log):
        self.log = log

    def execute(self, sql, params=None):
        self.log.append((" ".join(sql.split()), params))

    def fetchone(self):
        return None

    def fetchall(self):
        return []


class FakeConn:
    def __init__(self, log):
        self.log = log

    def execute(self, sql, params=None):
        self.log.append((" ".join(sql.split()), params))
        return FakeCursor(self.log)

    def __enter__(self):
        return self

    def __exit__(self, *exc):
        return False


def check(name, ok, detail=""):
    print(("PASS  " if ok else "FAIL  ") + name + ((" :: " + detail) if detail else ""))
    return ok


def main():
    failures = 0
    log = []

    # --- Case 1: extraction says metadata_only, embedding raises OllamaError.
    original_conn = ingest.db.conn
    original_embed = ollama_client.embed
    original_chunks = ingest._chunks_for
    original_existing = ingest._existing

    try:
        ingest.db.conn = lambda: contextlib.contextmanager(lambda: (yield FakeConn(log)))()

        def fake_chunks(doc):
            return [{"text": "judul", "metadata_only": True}], "metadata_only", "missing_file", 0

        ingest._chunks_for = fake_chunks
        ingest._existing = lambda c, doc_id: None

        def boom(batch, model=None):
            raise ollama_client.OllamaError("ollama_unreachable")

        ollama_client.embed = boom

        doc = {"id": 999001, "judul": "Tanpa PDF", "siridum_id": None, "pdf_sha256": None}
        raised = False
        try:
            ingest.index_document(doc, embed_digest=None, force=True)
        except ollama_client.OllamaError:
            raised = True

        failures += 0 if check("embedding failure still propagates to the run", raised) else 1

        writes = [(sql, params) for sql, params in log if "INSERT INTO public.jdih_ai_documents" in sql]
        failures += 0 if check("one document-status write on embedding failure", len(writes) == 1,
                               f"writes={len(writes)}") else 1
        if writes:
            sql, params = writes[0]
            failures += 0 if check(
                "status recorded is metadata_only, not failed",
                params and params[1] == "metadata_only", f"params={params}") else 1
            failures += 0 if check(
                "no chunk deletion on embedding failure",
                not any("DELETE FROM public.jdih_ai_chunks" in s for s, _ in log)) else 1

        # --- Case 2: restricted is never overwritten by _record_error.
        log.clear()
        ingest._record_error(999002, "OllamaError")
        sql = [s for s, _ in log if "INSERT INTO public.jdih_ai_documents" in s]
        failures += 0 if check(
            "_record_error protects restricted/ready/metadata_only rows",
            bool(sql) and "IN ('restricted', 'ready', 'metadata_only')" in sql[0],
            sql[0] if sql else "no sql") else 1
    finally:
        ingest.db.conn = original_conn
        ollama_client.embed = original_embed
        ingest._chunks_for = original_chunks
        ingest._existing = original_existing

    print(f"\n== summary ==\npass={6 - failures} fail={failures}")
    return 1 if failures else 0


if __name__ == "__main__":
    raise SystemExit(main())
