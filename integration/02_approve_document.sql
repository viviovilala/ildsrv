\set ON_ERROR_STOP on
-- Usage: psql ... -v source_id=123 -v pdf_sha256='' -f 02_approve_document.sql
-- Empty sha = metadata only. Otherwise stage reviewed PDF named 123.pdf and enter SHA256.
-- Review full document and redactions before running. This does not publish directly on JDIH.
BEGIN;
SELECT source_id,type_name,title,number,year,legal_status,revision
FROM jdih_export.review_candidates WHERE source_id=:'source_id'::bigint;
INSERT INTO jdih_export.approval(source_id,reviewed_revision,pdf_sha256,approved_by)
SELECT source_id,revision,nullif(lower(:'pdf_sha256'),''),current_user
FROM jdih_export.review_candidates WHERE source_id=:'source_id'::bigint
ON CONFLICT (source_id) DO UPDATE SET reviewed_revision=excluded.reviewed_revision,
 pdf_sha256=excluded.pdf_sha256,approved_by=excluded.approved_by,approved_at=now();
COMMIT;
