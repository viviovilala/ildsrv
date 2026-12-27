"""End-to-end AI behaviour checks against the running service."""
import json
import urllib.request


def call(path, payload=None, timeout=300):
    data = json.dumps(payload).encode() if payload is not None else None
    req = urllib.request.Request(f"http://127.0.0.1:8010{path}", data=data,
                                 headers={"Content-Type": "application/json"})
    return json.loads(urllib.request.urlopen(req, timeout=timeout).read())


out = {}
c = call("/api/ai/chat", {"query": "resep martabak keju spesial ala rumahan"})
out["chat_abstain"] = {"status": c.get("status"), "grounded": c.get("grounded"), "n_sources": len(c.get("sources", []))}

c = call("/api/ai/chat", {"query": "Apa isi keputusan tentang pemberhentian Rektor UPN Veteran Jawa Timur?", "document_id": 5180})
out["chat_native"] = {"status": c.get("status"), "grounded": c.get("grounded"),
                      "n_sources": len(c.get("sources", [])), "answer_head": (c.get("answer") or "")[:160]}

s = call("/api/ai/summary", {"document_id": 117})
out["summary_metadata"] = {"status": s.get("status"), "coverage": s.get("coverage"),
                           "head": (s.get("summary") or "")[:120]}

s = call("/api/ai/summary", {"document_id": 5185})
out["summary_large"] = {"status": s.get("status"), "coverage": s.get("coverage"),
                        "grounded": s.get("grounded"), "head": (s.get("summary") or "")[:160]}

r = call("/api/ai/recommendation?document_id=5180&limit=5")
out["recommendation"] = {"status": r.get("status"), "n": len(r.get("results", [])),
                         "first": (r.get("results") or [{}])[0].get("document_id")}

print(json.dumps(out, indent=1, ensure_ascii=False))
