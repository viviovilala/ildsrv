"""Real IR evaluation against the running AI service (no synthetic data)."""
import json
import urllib.request

CASES = [
    ("pemberhentian rektor UPN Veteran Jawa Timur periode 2022-2026", {5180}),
    ("pengelolaan kampus ramah lingkungan green campus berkelanjutan", {5186}),
    ("tata naskah dinas di lingkungan UPN Veteran Jawa Timur", None),
    ("kewajiban publikasi ilmiah hasil penelitian dosen", {117}),
    ("perubahan atas peraturan rektor tentang tata naskah dinas", None),
    ("penilaian dan evaluasi beban kinerja dosen", {41}),
]
ABSTAIN = "resep martabak keju spesial ala rumahan"


def call(path, payload):
    req = urllib.request.Request(
        f"http://127.0.0.1:8010{path}",
        data=json.dumps(payload).encode(),
        headers={"Content-Type": "application/json"},
    )
    return json.loads(urllib.request.urlopen(req, timeout=120).read())


hits = 0
checked = 0
rows = []
for q, expected in CASES:
    d = call("/api/ai/search", {"query": q, "limit": 5})
    ids = [r["document_id"] for r in d.get("results", [])]
    if expected:
        checked += 1
        ok = bool(expected & set(ids))
        hits += 1 if ok else 0
    else:
        ok = None
    rows.append({"q": q, "status": d.get("status"), "mode": d.get("mode"), "top5": ids, "expected": sorted(expected) if expected else None, "hit": ok})

ab = call("/api/ai/search", {"query": ABSTAIN, "limit": 5})
print(json.dumps({
    "hit_at_5": f"{hits}/{checked}" if checked else "n/a",
    "cases": rows,
    "abstain": {"status": ab.get("status"), "n": len(ab.get("results", []))},
}, indent=1, ensure_ascii=False))
