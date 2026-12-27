-- Run after the two temporary source COPY tables are loaded, in the same session.
-- Count discrepancies without printing titles, personal data, or internal file references.
WITH comparison AS (
 SELECT p.id_produk_hukum, d.id AS local_id,
  d.is_publish, s.active,
  d.id IS NOT NULL AND d.judul IS DISTINCT FROM p.judul_produk_hukum AS title_diff,
  d.id IS NOT NULL AND d.nomor_peraturan IS DISTINCT FROM nullif(p.nomor_lengkap_produk_hukum,'') AS number_diff,
  d.id IS NOT NULL AND d.tahun_terbit IS DISTINCT FROM nullif(p.tahun_produk_hukum,'') AS year_diff,
  d.id IS NOT NULL AND d.tanggal_penetapan IS DISTINCT FROM nullif(p.tgl_penetapan_tgl_dibuat,'')::date AS enacted_diff,
  d.id IS NOT NULL AND d.tanggal_pengundangan IS DISTINCT FROM nullif(p.tgl_diundangkan,'')::date AS promulgated_diff,
  d.id IS NOT NULL AND d.tempat_terbit IS DISTINCT FROM nullif(p.kota_ditetapkan_kota_dibuat,'') AS city_diff,
  d.id IS NOT NULL AND d.status IS DISTINCT FROM (CASE lower(p.status) WHEN 'berlaku' THEN 'Berlaku' WHEN 'tidak berlaku' THEN 'Tidak Berlaku' ELSE NULL END) AS status_diff,
  d.id IS NOT NULL AND (m.document_type_id IS NULL OR d.dokumen_type_id IS DISTINCT FROM m.document_type_id) AS type_diff,
  d.id IS NOT NULL AND EXISTS (SELECT 1 FROM public.jdih_public_document_ids v WHERE v.id=d.id) AS actually_public
 FROM source_products p
 LEFT JOIN public.document d ON d.siridum_id=p.id_produk_hukum::bigint
 LEFT JOIN public.jdih_siridum_state s ON s.document_id=d.id
 LEFT JOIN public.jdih_siridum_type m ON m.source_type_id=p.id_jenis_produk_hukum::bigint
)
SELECT count(*) AS expected_source,
 count(local_id) AS linked,
 count(*) FILTER (WHERE local_id IS NULL) AS missing,
 count(*) FILTER (WHERE title_diff OR number_diff OR year_diff OR enacted_diff OR promulgated_diff OR city_diff OR status_diff OR type_diff) AS metadata_different,
 count(*) FILTER (WHERE title_diff) AS title_diff,
 count(*) FILTER (WHERE number_diff) AS number_diff,
 count(*) FILTER (WHERE year_diff) AS year_diff,
 count(*) FILTER (WHERE enacted_diff) AS enacted_diff,
 count(*) FILTER (WHERE promulgated_diff) AS promulgated_diff,
 count(*) FILTER (WHERE city_diff) AS city_diff,
 count(*) FILTER (WHERE status_diff) AS status_diff,
 count(*) FILTER (WHERE type_diff) AS type_diff,
 count(*) FILTER (WHERE local_id IS NOT NULL AND is_publish=0) AS drafts,
 count(*) FILTER (WHERE active IS TRUE) AS approved_state,
 count(*) FILTER (WHERE actually_public) AS actually_public
FROM comparison;
SELECT coalesce(is_valid,'NULL') AS source_valid_flag,count(*) FROM source_products GROUP BY is_valid ORDER BY is_valid;
SELECT count(*) FILTER (WHERE nullif(tahun_produk_hukum,'') IS NULL) AS source_missing_year,
 count(*) FILTER (WHERE nullif(tgl_penetapan_tgl_dibuat,'') IS NULL) AS source_missing_enacted,
 count(*) FILTER (WHERE nullif(tgl_diundangkan,'') IS NULL) AS source_missing_promulgated
FROM source_products;
SELECT count(*) AS linked_outside_snapshot FROM public.document d WHERE d.siridum_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM source_products p WHERE p.id_produk_hukum::bigint=d.siridum_id);
