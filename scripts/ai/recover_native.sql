-- Recover 11 native ILDIS documents + attachments into target `siridum`.
-- Idempotent: skips if native (siridum_id IS NULL) documents already exist.
-- Source: old live ILDIS dump loaded into native_import staging.
\set ON_ERROR_STOP on
BEGIN;

CREATE SCHEMA IF NOT EXISTS native_import;

-- Only run if no native (non-SIRIDUM) documents exist yet.
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM public.document WHERE siridum_id IS NULL) THEN
    RAISE NOTICE 'Native documents already present; skipping import.';
    RETURN;
  END IF;

  CREATE TABLE native_import.document (LIKE public.document);
  ALTER TABLE native_import.document DROP COLUMN siridum_id;
  CREATE TABLE native_import.data_lampiran (LIKE public.data_lampiran);
  CREATE TABLE native_import.id_map (old_id bigint PRIMARY KEY, new_id bigint UNIQUE);
END $$;

-- Load staged data (COPY blocks appended separately by psql runner).
\i /tmp/native_import_load.sql

-- Assign new IDs sequentially after current max.
INSERT INTO native_import.id_map(old_id, new_id)
SELECT id, (SELECT max(id) FROM public.document) + row_number() OVER (ORDER BY id)
FROM native_import.document;

UPDATE native_import.document d SET id = m.new_id FROM native_import.id_map m WHERE d.id = m.old_id;

-- Map old document_type_id (3..13) to target ids by institutional slug.
UPDATE native_import.document SET dokumen_type_id = CASE dokumen_type_id
  WHEN 3 THEN 152 WHEN 4 THEN 153 WHEN 5 THEN 154 WHEN 6 THEN 155 WHEN 7 THEN 156
  WHEN 8 THEN 157 WHEN 9 THEN 158 WHEN 10 THEN 159 WHEN 11 THEN 160 WHEN 12 THEN 161
  WHEN 13 THEN 162 ELSE dokumen_type_id END;

-- Native documents were genuinely published in the original ILDIS catalogue.
UPDATE native_import.document SET is_publish = 1, siridum_id = NULL;

INSERT INTO public.document SELECT d.*, NULL::bigint FROM native_import.document d;

-- Attachments: remap document id and give fresh PKs.
UPDATE native_import.data_lampiran l SET id_dokumen = m.new_id FROM native_import.id_map m WHERE l.id_dokumen = m.old_id;
UPDATE native_import.data_lampiran l SET id = (SELECT max(id) FROM public.data_lampiran) + (SELECT count(*) FROM native_import.data_lampiran x WHERE x.id <= l.id);
INSERT INTO public.data_lampiran SELECT * FROM native_import.data_lampiran;

-- Keep sequences consistent.
PERFORM setval(pg_get_serial_sequence('public.document','id'), (SELECT max(id) FROM public.document));
PERFORM setval(pg_get_serial_sequence('public.data_lampiran','id'), (SELECT max(id) FROM public.data_lampiran));

DROP SCHEMA native_import CASCADE;
COMMIT;
