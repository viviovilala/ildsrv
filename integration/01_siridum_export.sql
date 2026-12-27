\set ON_ERROR_STOP on
-- Run as SIRIDUM database owner, NOT in JDIH. No existing application table is changed.
BEGIN;
CREATE SCHEMA IF NOT EXISTS jdih_export;
REVOKE ALL ON SCHEMA jdih_export FROM PUBLIC;
CREATE TABLE IF NOT EXISTS jdih_export.approval (
 source_id bigint PRIMARY KEY,
 reviewed_revision text NOT NULL CHECK (reviewed_revision ~ '^[a-f0-9]{32}$'),
 pdf_sha256 text CHECK (pdf_sha256 ~ '^[a-f0-9]{64}$'),
 approved_by text NOT NULL,
 approved_at timestamptz NOT NULL DEFAULT now()
);
REVOKE ALL ON jdih_export.approval FROM PUBLIC;
-- Deliberately omit personal, financial, login, FDW, private attachment and workflow fields.
CREATE OR REPLACE VIEW jdih_export.review_candidates AS
SELECT x.*, md5(row_to_json(x)::text) AS revision
FROM (SELECT p.id_produk_hukum::bigint AS source_id,
 p.id_jenis_produk_hukum::bigint AS source_type_id,
 t.nama_jenis_produk_hukum::text AS type_name,
 t.singkatan_jenis_produk_hukum::text AS type_short,
 p.judul_produk_hukum::text AS title,
 p.nomor_lengkap_produk_hukum::text AS number,
 p.tahun_produk_hukum::text AS year,
 p.tgl_penetapan_tgl_dibuat AS enacted_on,
 p.tgl_diundangkan AS promulgated_on,
 p.kota_ditetapkan_kota_dibuat::text AS city,
 p.status::text AS legal_status,
 p.berkas::text AS internal_file_reference,
 p.time_update AS source_updated_at
 FROM public.t_produk_hukum_lembaga p
 JOIN public.t_jenis_produk_hukum t USING (id_jenis_produk_hukum)
 WHERE p.is_valid=1 AND nullif(btrim(p.judul_produk_hukum),'') IS NOT NULL) x;
REVOKE ALL ON jdih_export.review_candidates FROM PUBLIC;
CREATE OR REPLACE VIEW jdih_export.approved_documents WITH (security_barrier=true) AS
SELECT c.source_id,c.source_type_id,c.type_name,c.type_short,c.title,c.number,c.year,
 c.enacted_on,c.promulgated_on,c.city,c.legal_status,c.revision,a.pdf_sha256
FROM jdih_export.review_candidates c JOIN jdih_export.approval a
 ON a.source_id=c.source_id AND a.reviewed_revision=c.revision;
REVOKE ALL ON jdih_export.approved_documents FROM PUBLIC;
-- Create LOGIN/password separately, with \password (no password in this file).
DO $$ BEGIN
 IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='jdih_reader') THEN
  CREATE ROLE jdih_reader LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
 END IF;
END $$;
GRANT USAGE ON SCHEMA jdih_export TO jdih_reader;
GRANT SELECT ON jdih_export.approved_documents TO jdih_reader;
ALTER ROLE jdih_reader SET default_transaction_read_only=on;
COMMIT;
-- Audit existing PUBLIC grants, role memberships and pg_hba.conf before allowing remote access.
