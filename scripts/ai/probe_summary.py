"""Diagnose large-document summary failure without swallowing the error."""
import traceback

from app import ollama_client, rag
from app.config import settings

print("model", settings.ollama_model, "timeout", settings.chat_timeout)
try:
    chunks = rag._doc_chunks(5185)
    print("chunks", len(chunks), "chars", sum(len(c["raw_text"]) for c in chunks))
    src = rag._sources(chunks[:5])
    block = rag._evidence_block(src)
    print("batch block chars", len(block))
    r = ollama_client.chat(rag.SYSTEM, "Ringkas bagian dokumen ini secara faktual, sertakan rujukan [S#].\n\n" + block, num_predict=384)
    msg = (r.get("message") or {}).get("content", "")
    print("single batch ok, chars", len(msg))
except Exception:
    traceback.print_exc()
