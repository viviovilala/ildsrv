"""Thin, private Ollama client (embeddings + grounded chat)."""
import json
from typing import Any

import httpx

from .config import settings


class OllamaError(RuntimeError):
    pass


def _client(timeout: int) -> httpx.Client:
    return httpx.Client(base_url=settings.ollama_base_url, timeout=timeout)


def tags() -> dict[str, Any]:
    try:
        with _client(10) as c:
            r = c.get("/api/tags")
            r.raise_for_status()
            return r.json()
    except Exception as exc:  # noqa: BLE001 - surfaced as safe status
        raise OllamaError("ollama_unreachable") from exc


def available_models() -> list[str]:
    try:
        return [m.get("name", "") for m in tags().get("models", [])]
    except OllamaError:
        return []


def embed(texts: list[str], model: str | None = None) -> list[list[float]]:
    model = model or settings.embed_model
    if not texts:
        return []
    payload = {"model": model, "input": texts}
    try:
        with _client(settings.embed_timeout) as c:
            r = c.post("/api/embed", json=payload)
            r.raise_for_status()
            data = r.json()
    except Exception as exc:  # noqa: BLE001
        raise OllamaError("embedding_failed") from exc
    vectors = data.get("embeddings") or []
    if len(vectors) != len(texts):
        raise OllamaError("embedding_count_mismatch")
    for v in vectors:
        if len(v) != settings.embed_dim or not all(isinstance(x, (int, float)) for x in v):
            raise OllamaError("embedding_dimension_mismatch")
    return vectors


def embed_one(text: str) -> list[float]:
    return embed([text])[0]


def chat(system: str, user: str, *, model: str | None = None, temperature: float = 0.1,
         num_predict: int = 1024, num_ctx: int = 8192) -> dict[str, Any]:
    model = model or settings.ollama_model
    payload = {
        "model": model,
        "stream": False,
        "think": False,
        "messages": [
            {"role": "system", "content": system},
            {"role": "user", "content": user},
        ],
        "options": {
            "temperature": temperature,
            "num_ctx": num_ctx,
            "num_predict": num_predict,
            "top_p": 0.9,
        },
    }
    try:
        with _client(settings.chat_timeout) as c:
            r = c.post("/api/chat", json=payload)
            r.raise_for_status()
            return r.json()
    except httpx.TimeoutException as exc:
        raise OllamaError("chat_timeout") from exc
    except Exception as exc:  # noqa: BLE001
        raise OllamaError("chat_failed") from exc


def model_digest(name: str | None = None) -> str | None:
    name = name or settings.embed_model
    try:
        for m in tags().get("models", []):
            if m.get("name") == name:
                return m.get("digest")
    except OllamaError:
        return None
    return None
