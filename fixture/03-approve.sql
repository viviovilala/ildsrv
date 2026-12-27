INSERT INTO jdih_export.approval(source_id,reviewed_revision,pdf_sha256,approved_by) SELECT source_id,revision,'1ccb0c174907d11d9a80c96868c626bcefd0d3b158c4822ea93cc5bdf869fe65','synthetic fixture' FROM jdih_export.review_candidates WHERE source_id=900001;
-- Only the isolated demo DB uses the temporary fixture reader password from the container env.
\getenv fixture_password POSTGRES_PASSWORD
ALTER ROLE jdih_reader PASSWORD :'fixture_password';
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC;
