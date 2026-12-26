"""JDIH UPNVJT legal AI service: real hybrid IR (FTS + pgvector + RRF) + Ollama RAG."""
import hmac
import os
import threading
import time
import uuid
from contextlib import asynccontextmanager
from typing import Any

from fastapi import FastAPI, Header, HTTPException, Query
from pydantic import BaseModel, Field

from . import db, ingest, ollama_client, rag, retrieval
from .config import settings

_index_lock = threading.Lock()
_index_state: dict[str, Any] = {"running": False, "last": None, "last_error": None}


def _safe_models() -> list[str]:
    try:
        return ollama_client.available_models()
    except Exception:  # noqa: BLE001
        return []


def _run_index(force: bool = False):
    if not _index_lock.acquire(blocking=False):
        return
    _index_state.update(running=True, last_error=None)
    try:
        # Wait for AI tables (created by Yii migration) before indexing.
        for attempt in range(60):
            try:
                ingest.index_status()
                break
            except Exception:  # noqa: BLE001
                time.sleep(3)
        else:
            raise RuntimeError("ai_tables_not_ready")
        _index_state["last"] = ingest.index_all(force=force)
    except Exception as exc:  # noqa: BLE001
        _index_state["last_error"] = type(exc).__name__
    finally:
        _index_state["running"] = False
        _index_lock.release()


@asynccontextmanager
async def lifespan(app: FastAPI):
    if settings.index_on_start:
        threading.Thread(target=_run_index, daemon=True).start()
    yield


_docs_enabled = os.getenv("JDIH_AI_DOCS", "").strip().lower() in ("1", "true", "yes")
app = FastAPI(
    title="JDIH UPNVJT Legal AI",
    version="1.0.0",
    lifespan=lifespan,
    docs_url="/docs" if _docs_enabled else None,
    redoc_url="/redoc" if _docs_enabled else None,
    openapi_url="/openapi.json" if _docs_enabled else None,
)


class Filters(BaseModel):
    document_id: int | None = None
    year: int | None = None
    type_id: int | None = None
    status: str | None = Field(default=None, max_length=60)


class SearchRequest(BaseModel):
    query: str = Field(default="", max_length=500)
    limit: int = Field(default=10, ge=1, le=30)
    document_id: int | None = None
    filters: Filters | None = None


class ChatRequest(BaseModel):
    query: str = Field(max_length=500)
    document_id: int | None = None
    filters: Filters | None = None
    history: list[dict] | None = Field(default=None, max_length=8)


class SummaryRequest(BaseModel):
    document_id: int = Field(gt=0)


class OcrRequest(BaseModel):
    document_id: int = Field(gt=0)


def _filters(req) -> dict:
    f = {}
    if getattr(req, "document_id", None):
        f["document_id"] = req.document_id
    if getattr(req, "filters", None):
        f.update({k: v for k, v in req.filters.model_dump().items() if v})
    return f


@app.get("/health")
def health():
    return {"status": "ok", "service": "jdih-legal-ai", "models": _safe_models(),
            "llm": settings.ollama_model, "embed": settings.embed_model, "dim": settings.embed_dim}


@app.get("/ready")
def ready():
    out = {"db": False, "vector": False, "index": {}, "ollama": False}
    try:
        with db.conn() as c:
            c.execute("SELECT 1")
            out["db"] = True
            ext = c.execute("SELECT 1 FROM pg_extension WHERE extname='vector'").fetchone()
            out["vector"] = bool(ext)
        out["index"] = ingest.index_status()
    except Exception:  # noqa: BLE001
        pass
    out["ollama"] = bool(_safe_models())
    out["ready"] = out["db"] and out["vector"]
    return out


@app.post("/api/ai/search")
def search(req: SearchRequest):
    try:
        return retrieval.hybrid(req.query, _filters(req), req.limit)
    except Exception as exc:  # noqa: BLE001
        raise HTTPException(503, f"search_unavailable:{type(exc).__name__}")


@app.post("/api/ai/chat")
def chat(req: ChatRequest):
    try:
        return rag.chat(req.query, req.document_id, _filters(req), req.history)
    except Exception as exc:  # noqa: BLE001
        raise HTTPException(503, f"chat_unavailable:{type(exc).__name__}")


@app.post("/api/ai/summary")
def summary(req: SummaryRequest):
    try:
        out = rag.summary(req.document_id)
        if out.get("status") == "not_found":
            raise HTTPException(404, "document_not_accessible")
        return out
    except HTTPException:
        raise
    except Exception as exc:  # noqa: BLE001
        raise HTTPException(503, f"summary_unavailable:{type(exc).__name__}")


@app.get("/api/ai/recommendation")
def recommendation(document_id: int = Query(..., gt=0), limit: int = Query(5, ge=1, le=10)):
    return rag.recommendation(document_id, limit)


@app.post("/api/ai/ocr")
def ocr(req: OcrRequest, x_admin_token: str | None = Header(default=None)):
    _require_admin(x_admin_token)
    if not db.is_public(req.document_id):
        raise HTTPException(404, "document_not_accessible")
    doc = db.public_document(req.document_id)
    if not doc:
        raise HTTPException(404, "document_not_accessible")
    threading.Thread(target=ingest.index_document, args=(doc,), kwargs={"force": True}, daemon=True).start()
    return {"job_id": uuid.uuid4().hex, "status": "queued", "document_id": req.document_id}


@app.post("/api/ai/index/rebuild")
def rebuild(force: bool = True, x_admin_token: str | None = Header(default=None)):
    _require_admin(x_admin_token)
    threading.Thread(target=_run_index, kwargs={"force": force}, daemon=True).start()
    return {"status": "started", "force": force}


@app.get("/api/ai/index/status")
def index_status():
    return {"state": _index_state, "index": ingest.index_status()}


def _require_admin(token: str | None):
    # Fail closed with constant-time comparison: when no admin token is configured
    # (default is empty), every request must be rejected.
    if not settings.admin_token or not token or not hmac.compare_digest(token, settings.admin_token):
        raise HTTPException(403, "forbidden")
