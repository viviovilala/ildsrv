"""Text normalization and structure-aware chunking that preserves legal structure."""
import re
import unicodedata

_WS = re.compile(r"[ \t\u00a0]+")
_PASAL = re.compile(r"\bPasal\s+([0-9]+[A-Za-z]?)\b", re.IGNORECASE)
_BAB = re.compile(r"^\s*(BAB\s+[IVXLCDM]+.*)$", re.IGNORECASE)


def normalize(text: str) -> str:
    text = unicodedata.normalize("NFKC", text or "")
    text = text.replace("\x00", " ")
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    text = _WS.sub(" ", text)
    return "\n".join(line.strip() for line in text.split("\n"))


def search_text(text: str) -> str:
    """Lowercased, punctuation-light text used for FTS + checksum."""
    t = normalize(text).lower()
    t = re.sub(r"[^\w\s./-]", " ", t)
    return _WS.sub(" ", t).strip()


def estimate_tokens(text: str) -> int:
    # Conservative multilingual estimate; validated against chunk lint.
    return max(1, len(text) // 4)


def _paragraphs(page_text: str):
    blocks = re.split(r"\n\s*\n", page_text)
    out = []
    for b in blocks:
        b = b.strip()
        if not b:
            continue
        # Split very long blocks on sentence boundaries but never inside "Pasal N".
        if estimate_tokens(b) > 700:
            parts = re.split(r"(?<=[.;:])\s+(?=(?:Pasal|Ayat|\([0-9]+\)|[A-Z]))", b)
            out.extend(p.strip() for p in parts if p.strip())
        else:
            out.append(b)
    return out


def pages(text: str) -> list[str]:
    return normalize(text).split("\f")


def structure_chunks(text: str, target: int = 450, overlap: int = 80,
                     min_tokens: int = 200, max_tokens: int = 650):
    """Yield dicts: {text, page_start, page_end, heading, pasal}."""
    page_list = pages(text)
    segments = []  # (page_no, text)
    for pno, raw in enumerate(page_list, start=1):
        for para in _paragraphs(raw):
            segments.append((pno, para))

    chunks = []
    buf, buf_pages, buf_tokens = [], [], 0
    for pno, para in segments:
        ptok = estimate_tokens(para)
        if buf and buf_tokens + ptok > max_tokens:
            chunks.append(_finalize(buf, buf_pages))
            # overlap: keep tail segments up to overlap tokens
            tail, ttot = [], 0
            for seg, sp in reversed(list(zip(buf, buf_pages))):
                if ttot + estimate_tokens(seg) > overlap:
                    break
                tail.insert(0, seg)
                ttot += estimate_tokens(seg)
            buf = list(tail)
            buf_pages = [buf_pages[0]] * len(tail) if tail else []
            buf_tokens = ttot
        buf.append(para)
        buf_pages.append(pno)
        buf_tokens += ptok
        if buf_tokens >= target:
            chunks.append(_finalize(buf, buf_pages))
            tail, ttot = [], 0
            for seg, sp in reversed(list(zip(buf, buf_pages))):
                if ttot + estimate_tokens(seg) > overlap:
                    break
                tail.insert(0, seg)
                ttot += estimate_tokens(seg)
            buf = list(tail)
            buf_pages = [buf_pages[0]] * len(tail) if tail else []
            buf_tokens = ttot
    if buf and estimate_tokens(" ".join(buf)) >= 1:
        chunks.append(_finalize(buf, buf_pages))

    # Merge tiny trailing chunks into previous to avoid orphan fragments.
    merged = []
    for ch in chunks:
        if merged and estimate_tokens(ch["text"]) < min_tokens and estimate_tokens(merged[-1]["text"]) + estimate_tokens(ch["text"]) <= max_tokens:
            prev = merged[-1]
            prev["text"] = prev["text"] + "\n\n" + ch["text"]
            prev["page_end"] = ch["page_end"]
        else:
            merged.append(ch)
    return merged


def _finalize(buf, buf_pages):
    text = "\n\n".join(buf).strip()
    pasal_m = _PASAL.search(text)
    bab_m = _BAB.search(text)
    heading = (bab_m.group(1).strip() if bab_m else (f"Pasal {pasal_m.group(1)}" if pasal_m else None))
    return {
        "text": text,
        "page_start": min(buf_pages) if buf_pages else None,
        "page_end": max(buf_pages) if buf_pages else None,
        "heading": heading[:200] if heading else None,
        "pasal": pasal_m.group(0) if pasal_m else None,
    }


def metadata_text(doc: dict) -> str:
    """Deterministic searchable representation when no PDF text exists."""
    parts = [
        doc.get("judul") or "",
        f"Nomor: {doc['nomor_peraturan']}" if doc.get("nomor_peraturan") else "",
        f"Tahun: {doc['tahun_terbit']}" if doc.get("tahun_terbit") else "",
        f"Jenis: {doc.get('type_name') or doc.get('jenis_peraturan') or ''}",
        f"Status: {doc['status']}" if doc.get("status") else "",
        f"Instansi: UPN Veteran Jawa Timur",
        f"Tanggal penetapan: {doc['tanggal_penetapan']}" if doc.get("tanggal_penetapan") else "",
        f"Abstrak: {doc['abstrak']}" if doc.get("abstrak") else "",
    ]
    return "\n".join(p for p in parts if p.strip())
