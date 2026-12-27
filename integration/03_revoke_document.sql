\set ON_ERROR_STOP on
DELETE FROM jdih_export.approval WHERE source_id=:'source_id'::bigint;
