ALTER TABLE public.jdih_siridum_sync ADD COLUMN IF NOT EXISTS source_mode text NOT NULL DEFAULT 'live';
ALTER TABLE public.jdih_siridum_sync ADD COLUMN IF NOT EXISTS stale_after_seconds integer NOT NULL DEFAULT 900;
UPDATE public.jdih_siridum_sync
   SET source_mode='snapshot',
       stale_after_seconds=GREATEST(stale_after_seconds,31536000),
       last_success_at=COALESCE(last_success_at,now())
 WHERE id=1;
CREATE OR REPLACE FUNCTION public.jdih_guard_source_document() RETURNS trigger LANGUAGE plpgsql AS $$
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
     WHERE s.document_id=NEW.id AND s.active AND h.id=1
       AND h.last_success_at > now()-make_interval(secs=>h.stale_after_seconds)) THEN
      RAISE EXCEPTION 'SIRIDUM approval missing or sync stale';
   END IF;
 END IF;
 RETURN NEW;
END $$;
DROP VIEW IF EXISTS public.jdih_public_document_ids;
CREATE VIEW public.jdih_public_document_ids AS
 SELECT d.id FROM public.document d
 WHERE d.is_publish=1 AND (d.siridum_id IS NULL OR EXISTS (
 SELECT 1 FROM public.jdih_siridum_state s CROSS JOIN public.jdih_siridum_sync h
 WHERE s.document_id=d.id AND s.active AND h.id=1
   AND h.last_success_at > now()-make_interval(secs=>h.stale_after_seconds)));
