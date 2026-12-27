\set ON_ERROR_STOP on
BEGIN;
SET LOCAL search_path = public, pg_catalog;
SET LOCAL lock_timeout = '15s';
SELECT pg_advisory_xact_lock(57281012);
SELECT set_config('jdih.sync_worker','on',true);
LOCK TABLE public.document, public.document_type IN SHARE ROW EXCLUSIVE MODE;
-- Require successful bridge migration; never create an incompatible replacement schema.
DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM public.jdih_siridum_sync WHERE id=1) THEN RAISE EXCEPTION 'Sync marker missing'; END IF; END $$;
CREATE TEMP TABLE source_types (id_jenis_produk_hukum text, nama_jenis_produk_hukum text, singkatan_jenis_produk_hukum text) ON COMMIT DROP;
COPY source_types (id_jenis_produk_hukum, nama_jenis_produk_hukum, singkatan_jenis_produk_hukum) FROM stdin;
@@TYPES@@
\.
CREATE TEMP TABLE source_products (id_produk_hukum text, id_jenis_produk_hukum text, judul_produk_hukum text, nomor_lengkap_produk_hukum text, tahun_produk_hukum text, tgl_penetapan_tgl_dibuat text, tgl_diundangkan text, kota_ditetapkan_kota_dibuat text, status text, source_data text, is_valid text) ON COMMIT DROP;
COPY source_products (id_produk_hukum, id_jenis_produk_hukum, judul_produk_hukum, nomor_lengkap_produk_hukum, tahun_produk_hukum, tgl_penetapan_tgl_dibuat, tgl_diundangkan, kota_ditetapkan_kota_dibuat, status, source_data, is_valid) FROM stdin;
@@PRODUCTS@@
\.

DO $$
BEGIN
  IF (SELECT count(*) FROM source_products) <> 5175 OR
     (SELECT count(DISTINCT id_produk_hukum) FROM source_products) <> 5175 OR
     (SELECT count(*) FROM source_types) <> 18 THEN
     RAISE EXCEPTION 'SIRIDUM source counts do not match the inspected backup';
  END IF;
  IF EXISTS (SELECT 1 FROM source_products p LEFT JOIN source_types t USING (id_jenis_produk_hukum)
             WHERE t.id_jenis_produk_hukum IS NULL) THEN
     RAISE EXCEPTION 'Missing document type mapping';
  END IF;
END $$;
-- Preserve existing matching types. Source IDs remain in the private snapshot.
INSERT INTO public.document_type(second_id,parent_id,name,singkatan,status,integrasi,created_at,updated_at)
SELECT 'siridum:' || t.id_jenis_produk_hukum,1,t.nama_jenis_produk_hukum,
       coalesce(nullif(t.singkatan_jenis_produk_hukum,''),t.nama_jenis_produk_hukum),
       'Aktif',1,now(),now()
FROM source_types t
WHERE NOT EXISTS (
    SELECT 1 FROM public.document_type d
    WHERE d.parent_id=1 AND lower(trim(d.name))=lower(trim(t.nama_jenis_produk_hukum))
);
INSERT INTO public.jdih_siridum_type(source_type_id,document_type_id)
SELECT t.id_jenis_produk_hukum::bigint, dt.id
FROM source_types t
CROSS JOIN LATERAL (
 SELECT id FROM public.document_type
 WHERE parent_id=1 AND (second_id='siridum:'||t.id_jenis_produk_hukum OR lower(trim(name))=lower(trim(t.nama_jenis_produk_hukum)))
 ORDER BY (second_id='siridum:'||t.id_jenis_produk_hukum) DESC,id LIMIT 1
) dt
ON CONFLICT(source_type_id) DO NOTHING;
-- All imported products are unpublished. Do not put the abstract text into the PDF filename field.
-- Do not generate fake attachment URLs, publication dates or missing years.
INSERT INTO public.document
(siridum_id,tipe_dokumen,judul,nomor_peraturan,tahun_terbit,tanggal_penetapan,tanggal_pengundangan,
 tempat_terbit,jenis_peraturan,bentuk_peraturan,singkatan_jenis,dokumen_type_id,status,is_publish,
 slug,created_at,updated_at,hit_see,hit_download)
SELECT p.id_produk_hukum::bigint,1,p.judul_produk_hukum,nullif(p.nomor_lengkap_produk_hukum,''),
       nullif(p.tahun_produk_hukum,''),nullif(p.tgl_penetapan_tgl_dibuat,'')::date,
       nullif(p.tgl_diundangkan,'')::date,nullif(p.kota_ditetapkan_kota_dibuat,''),
       dt.name,dt.name,dt.singkatan,dt.id,
       CASE lower(p.status) WHEN 'berlaku' THEN 'Berlaku' WHEN 'tidak berlaku' THEN 'Tidak Berlaku' ELSE NULL END,
       0,'siridum-'||p.id_produk_hukum,now(),now(),0,0
FROM source_products p JOIN source_types t USING(id_jenis_produk_hukum)
JOIN public.jdih_siridum_type m ON m.source_type_id=p.id_jenis_produk_hukum::bigint
JOIN public.document_type dt ON dt.id=m.document_type_id
ON CONFLICT(siridum_id) DO NOTHING;
DO $$
BEGIN
  IF (SELECT count(*) FROM public.document d JOIN source_products p ON d.siridum_id=p.id_produk_hukum::bigint) <> 5175 THEN
    RAISE EXCEPTION 'Incomplete source projection; transaction rolled back';
  END IF;
END $$;
SELECT count(*) AS snapshot_ids_present FROM public.document d JOIN source_products p ON d.siridum_id=p.id_produk_hukum::bigint;
-- Existing records are NOT overwritten; differences can be legitimate live updates.
SELECT count(*) AS existing_or_mapped_title_differences FROM public.document d JOIN source_products p ON d.siridum_id=p.id_produk_hukum::bigint WHERE d.judul IS DISTINCT FROM p.judul_produk_hukum;
SELECT count(*) AS source_linked_documents FROM public.document WHERE siridum_id IS NOT NULL;
SELECT is_publish,count(*) FROM public.document WHERE siridum_id IS NOT NULL GROUP BY is_publish;
COMMIT;
