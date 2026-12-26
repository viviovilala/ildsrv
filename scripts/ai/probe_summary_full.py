"""Run the full map-reduce loop with per-batch timing and error capture."""
import time
import traceback

from app import ollama_client, rag

chunks = rag._doc_chunks(5185)
print("chunks", len(chunks))
ok = 0
for i in range(0, len(chunks), 5):
    batch = rag._sources(chunks[i:i + 5])
    block = rag._evidence_block(batch)
    user = "Ringkas bagian dokumen ini secara faktual, sertakan rujukan [S#].\n\n" + block
    t = time.time()
    try:
        r = ollama_client.chat(rag.SYSTEM, user, num_predict=384)
        part = (r.get("message") or {}).get("content", "")
        ok += 1
        print(f"batch {i//5+1}: ok {len(part)} chars in {time.time()-t:.1f}s (block {len(block)})")
    except Exception as exc:
        print(f"batch {i//5+1}: FAIL {type(exc).__name__} after {time.time()-t:.1f}s (block {len(block)})")
        traceback.print_exc()
print("ok batches", ok)
