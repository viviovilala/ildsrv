-- Merge staged native ILDIS documents into target `siridum`.
-- Preconditions: schema native_import with tables document, data_lampiran (loaded).
\set ON_ERROR_STOP on

CREATE TABLE IF NOT EXISTS native_import.id_map (old_id bigint PRIMARY KEY, new_id bigint UNIQUE);

BEGIN;

-- Guard: do nothing if native documents already exist.
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM public.document WHERE siridum_id IS NULL) THEN
    RAISE EXCEPTION 'native documents already present - aborting to avoid duplicates';
  END IF;
END $$;

INSERT INTO native_import.id_map(old_id, new_id)
SELECT id, (SELECT max(id) FROM public.document) + row_number() OVER (ORDER BY id)
FROM native_import.document;

UPDATE native_import.document d SET id = m.new_id FROM native_import.id_map m WHERE d.id = m.old_id;

UPDATE native_import.document SET dokumen_type_id = CASE dokumen_type_id
  WHEN 3 THEN 152 WHEN 4 THEN 153 WHEN 5 THEN 154 WHEN 6 THEN 155 WHEN 7 THEN 156
  WHEN 8 THEN 157 WHEN 9 THEN 158 WHEN 10 THEN 159 WHEN 11 THEN 160 WHEN 12 THEN 161
  WHEN 13 THEN 162 ELSE dokumen_type_id END;

UPDATE native_import.document SET is_publish = 1;

INSERT INTO public.document SELECT d.*, NULL::bigint FROM native_import.document d;

UPDATE native_import.data_lampiran l SET id_dokumen = m.new_id FROM native_import.id_map m WHERE l.id_dokumen = m.old_id;
UPDATE native_import.data_lampiran l SET id = (SELECT coalesce(max(id),0) FROM public.data_lampiran) + (SELECT count(*) FROM native_import.data_lampiran x WHERE x.id <= l.id);
INSERT INTO public.data_lampiran SELECT * FROM native_import.data_lampiran;

SELECT setval(pg_get_serial_sequence('public.document','id'), (SELECT max(id) FROM public.document));
SELECT setval(pg_get_serial_sequence('public.data_lampiran','id'), (SELECT max(id) FROM public.data_lampiran));

COMMIT;
