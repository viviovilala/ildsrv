<?php
namespace console\migrations;
use yii\db\Migration;
class m261202_160000_live_siridum_bridge extends Migration
{
    public function safeUp()
    {
        // PostgreSQL PDO requires one SQL statement per prepared command.
        $this->execute(<<<'SQL'
ALTER TABLE public.document ADD COLUMN IF NOT EXISTS siridum_id bigint;
SQL
        );
        $this->execute(<<<'SQL'
CREATE UNIQUE INDEX IF NOT EXISTS ux_document_siridum_id ON public.document(siridum_id);
SQL
        );
        $this->execute(<<<'SQL'
CREATE TABLE public.jdih_siridum_type (
 source_type_id bigint PRIMARY KEY,
 document_type_id bigint NOT NULL REFERENCES public.document_type(id)
);
SQL
        );
        $this->execute(<<<'SQL'
CREATE TABLE public.jdih_siridum_state (
 document_id bigint PRIMARY KEY REFERENCES public.document(id) ON DELETE CASCADE,
 revision text NOT NULL,
 pdf_sha256 text,
 active boolean NOT NULL DEFAULT false,
 last_seen_at timestamptz NOT NULL DEFAULT now(),
 indexed_text text,
 index_status text NOT NULL DEFAULT 'metadata_only'
);
SQL
        );
        $this->execute(<<<'SQL'
CREATE TABLE public.jdih_siridum_sync (
 id integer PRIMARY KEY CHECK (id=1), last_success_at timestamptz
);
SQL
        );
        $this->execute(<<<'SQL'
INSERT INTO public.jdih_siridum_sync(id) VALUES(1);
SQL
        );
        $this->execute(<<<'SQL'
-- Old one-off imported source documents cannot bypass the new approval workflow.
UPDATE public.document SET is_publish=0 WHERE siridum_id IS NOT NULL;
SQL
        );
        $this->execute(<<<'SQL'
-- Stable IDs, and the source owns the mapped metadata. Local catalog enrichment remains editable.
CREATE FUNCTION public.jdih_guard_source_document() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF current_setting('jdih.sync_worker',true)='on' THEN
   IF TG_OP='DELETE' THEN RETURN OLD; ELSE RETURN NEW; END IF;
 END IF;
 IF TG_OP='DELETE' THEN
   IF OLD.siridum_id IS NOT NULL THEN RAISE EXCEPTION 'Withdraw source document in SIRIDUM; local delete prohibited'; END IF;
   RETURN OLD;
 END IF;
 IF TG_OP='INSERT' THEN
   IF NEW.siridum_id IS NOT NULL THEN RAISE EXCEPTION 'Only sync worker can link SIRIDUM'; END IF;
   RETURN NEW;
 END IF;
 IF OLD.siridum_id IS DISTINCT FROM NEW.siridum_id THEN RAISE EXCEPTION 'Source identity is immutable'; END IF;
 IF OLD.siridum_id IS NOT NULL THEN
   IF ROW(OLD.judul,OLD.nomor_peraturan,OLD.tahun_terbit,OLD.tanggal_penetapan,OLD.tanggal_pengundangan,OLD.tempat_terbit,OLD.dokumen_type_id,OLD.tipe_dokumen,OLD.jenis_peraturan,OLD.bentuk_peraturan,OLD.singkatan_jenis,OLD.status)
      IS DISTINCT FROM ROW(NEW.judul,NEW.nomor_peraturan,NEW.tahun_terbit,NEW.tanggal_penetapan,NEW.tanggal_pengundangan,NEW.tempat_terbit,NEW.dokumen_type_id,NEW.tipe_dokumen,NEW.jenis_peraturan,NEW.bentuk_peraturan,NEW.singkatan_jenis,NEW.status) THEN
      RAISE EXCEPTION 'Edit source metadata in SIRIDUM, not JDIH';
   END IF;
   IF NEW.is_publish=1 AND OLD.is_publish IS DISTINCT FROM NEW.is_publish AND NOT EXISTS (
     SELECT 1 FROM public.jdih_siridum_state s CROSS JOIN public.jdih_siridum_sync h
     WHERE s.document_id=NEW.id AND s.active AND h.id=1 AND h.last_success_at > now()-interval '15 minutes') THEN
      RAISE EXCEPTION 'SIRIDUM approval missing or sync stale';
   END IF;
 END IF;
 RETURN NEW;
END $$;
SQL
        );
        $this->execute(<<<'SQL'
CREATE TRIGGER jdih_guard_source_document BEFORE INSERT OR UPDATE OR DELETE ON public.document
FOR EACH ROW EXECUTE FUNCTION public.jdih_guard_source_document();
SQL
        );
        $this->execute(<<<'SQL'
-- Use this common predicate for public catalog, AI, feed and file access.
CREATE VIEW public.jdih_public_document_ids AS
 SELECT d.id FROM public.document d
 WHERE d.is_publish=1 AND (d.siridum_id IS NULL OR EXISTS (
 SELECT 1 FROM public.jdih_siridum_state s CROSS JOIN public.jdih_siridum_sync h
 WHERE s.document_id=d.id AND s.active AND h.id=1 AND h.last_success_at > now()-interval '15 minutes'));
SQL
        );
    }
    public function safeDown() { echo "Manual rollback required; preserve source identities and review database backup.\n"; return false; }
}
