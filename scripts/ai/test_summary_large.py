import json
import time
import urllib.request

t = time.time()
req = urllib.request.Request(
    "http://127.0.0.1:8010/api/ai/summary",
    data=json.dumps({"document_id": 5185}).encode(),
    headers={"Content-Type": "application/json"},
)
d = json.loads(urllib.request.urlopen(req, timeout=260).read())
print("elapsed", round(time.time() - t, 1))
print("status", d.get("status"), "coverage", d.get("coverage"), "grounded", d.get("grounded"))
print((d.get("summary") or "")[:600])
