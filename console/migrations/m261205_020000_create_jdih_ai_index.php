<?php
namespace console\migrations;

use yii\db\Migration;

/**
 * Creates the pgvector-backed legal IR/RAG index tables.
 * One SQL statement per execute() for PostgreSQL PDO compatibility.
 */
class m261205_020000_create_jdih_ai_index extends Migration
{
    public function safeUp()
    {
        $this->execute('CREATE EXTENSION IF NOT EXISTS vector');

        $this->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.jdih_ai_documents (
  document_id bigint PRIMARY KEY REFERENCES public.document(id) ON DELETE CASCADE,
  revision bigint NOT NULL DEFAULT 1,
  file_sha256 text,
  metadata_hash text NOT NULL,
  index_generation integer NOT NULL DEFAULT 1,
  parser_version text NOT NULL DEFAULT 'v1',
  chunker_version text NOT NULL DEFAULT 'v1',
  embed_model text,
  embed_digest text,
  index_status text NOT NULL DEFAULT 'pending',
  error_code text,
  page_count integer,
  char_count integer,
  indexed_at timestamptz,
  updated_at timestamptz NOT NULL DEFAULT now()
)
SQL
        );

        $this->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.jdih_ai_chunks (
  chunk_id bigserial PRIMARY KEY,
  document_id bigint NOT NULL REFERENCES public.document(id) ON DELETE CASCADE,
  generation integer NOT NULL,
  chunk_no integer NOT NULL,
  page_start integer,
  page_end integer,
  heading text,
  pasal text,
  raw_text text NOT NULL,
  normalized_text text NOT NULL,
  is_metadata_only boolean NOT NULL DEFAULT false,
  checksum text NOT NULL,
  tsvector tsvector,
  embedding vector(768),
  embed_model text,
  embed_digest text,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (document_id, generation, chunk_no)
)
SQL
        );

        $this->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.jdih_ai_jobs (
  job_id bigserial PRIMARY KEY,
  document_id bigint,
  revision bigint,
  kind text NOT NULL DEFAULT 'index',
  status text NOT NULL DEFAULT 'pending',
  attempt integer NOT NULL DEFAULT 0,
  next_run timestamptz NOT NULL DEFAULT now(),
  lease_until timestamptz,
  error_code text,
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
)
SQL
        );

        $this->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.jdih_ai_feedback (
  id bigserial PRIMARY KEY,
  request_id text,
  model text,
  retrieval_mode text,
  latency_ms integer,
  returned_ids bigint[],
  relevance_label smallint,
  created_at timestamptz NOT NULL DEFAULT now()
)
SQL
        );

        $this->execute('CREATE INDEX IF NOT EXISTS idx_jdih_ai_chunks_doc ON public.jdih_ai_chunks(document_id)');
        $this->execute('CREATE INDEX IF NOT EXISTS idx_jdih_ai_chunks_fts ON public.jdih_ai_chunks USING gin(tsvector)');
        $this->execute('CREATE INDEX IF NOT EXISTS idx_jdih_ai_chunks_embedding ON public.jdih_ai_chunks USING hnsw (embedding vector_cosine_ops)');
        $this->execute('CREATE INDEX IF NOT EXISTS idx_jdih_ai_jobs_status ON public.jdih_ai_jobs(status, next_run)');
        $this->execute("CREATE INDEX IF NOT EXISTS idx_jdih_ai_docs_status ON public.jdih_ai_documents(index_status)");
    }

    public function safeDown()
    {
        echo "Manual rollback required; preserve AI index and review database backup.\n";
        return false;
    }
}
