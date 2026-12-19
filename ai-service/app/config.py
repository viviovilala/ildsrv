"""Central configuration read from the container environment."""
import os


def _int(name: str, default: int) -> int:
    try:
        return int(os.getenv(name, str(default)))
    except ValueError:
        return default


def _bool(name: str, default: bool = False) -> bool:
    return os.getenv(name, "1" if default else "0").strip().lower() in ("1", "true", "yes", "on")


class Settings:
    # Database (target JDIH, never the SIRIDUM operational DB)
    db_host = os.getenv("DB_HOST", "postgres")
    db_port = _int("DB_DATABASE_PORT", 5432)
    db_name = os.getenv("DB_DATABASE", "siridum")
    db_user = os.getenv("DB_USER", "ildis")
    db_password = os.getenv("DB_PASSWORD", "")

    # Ollama (private host only)
    ollama_base_url = os.getenv("OLLAMA_BASE_URL", "http://host.docker.internal:11434").rstrip("/")
    ollama_model = os.getenv("OLLAMA_MODEL", "qwen3:8b")
    embed_model = os.getenv("OLLAMA_EMBED_MODEL", "embeddinggemma:latest")
    embed_dim = _int("OLLAMA_EMBED_DIM", 768)
    chat_timeout = _int("OLLAMA_CHAT_TIMEOUT", 300)
    embed_timeout = _int("OLLAMA_EMBED_TIMEOUT", 120)

    rag_enabled = _bool("JDIH_RAG_ENABLED", True)
    hybrid_enabled = _bool("JDIH_HYBRID_SEARCH_ENABLED", True)
    index_on_start = _bool("JDIH_INDEX_ON_START", True)
    admin_token = os.getenv("JDIH_AI_ADMIN_TOKEN", "")

    # Chunking (structure aware)
    chunk_target_tokens = _int("JDIH_CHUNK_TARGET", 450)
    chunk_overlap_tokens = _int("JDIH_CHUNK_OVERLAP", 80)
    chunk_min_tokens = _int("JDIH_CHUNK_MIN", 200)
    chunk_max_tokens = _int("JDIH_CHUNK_MAX", 650)

    # Retrieval
    candidate_k = _int("JDIH_CANDIDATE_K", 40)
    final_chunks = _int("JDIH_FINAL_CHUNKS", 8)
    search_chunks = _int("JDIH_SEARCH_CHUNKS", 40)
    rrf_k = _int("JDIH_RRF_K", 60)
    lexical_weight = float(os.getenv("JDIH_LEXICAL_WEIGHT", "1.0"))
    semantic_weight = float(os.getenv("JDIH_SEMANTIC_WEIGHT", "1.0"))
    # Relevance gate calibrated on labelled eval queries (see tests/eval).
    min_fused_score = float(os.getenv("JDIH_MIN_FUSED_SCORE", "0.012"))
    # Nonsense queries score ~0.26 cosine; real legal queries score >0.6.
    min_semantic_similarity = float(os.getenv("JDIH_MIN_SEMANTIC_SIM", "0.45"))
    max_query_len = _int("JDIH_MAX_QUERY_LEN", 500)

    parser_version = "pdftext-v1"
    chunker_version = "struct-v1"
    pdf_root = os.getenv("JDIH_PDF_ROOT", "/var/lib/jdih-siridum")
    native_upload_root = os.getenv("JDIH_NATIVE_UPLOAD_ROOT", "/var/www/frontend/web/uploads/dokumen")


settings = Settings()
