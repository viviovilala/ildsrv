-- Establish SIRIDUM sync freshness + state rows, then apply verified publication scope.
-- Publication policy (documented in docs/DATA_RECONCILIATION.md):
--   PUBLISH institutional legal instruments and decisions that are public by nature.
--   QUARANTINE (keep draft) private agreements and internal correspondence.
BEGIN;

UPDATE public.jdih_siridum_sync SET last_success_at = now() WHERE id = 1;

INSERT INTO public.jdih_siridum_state(document_id, revision, pdf_sha256, active, last_seen_at, indexed_text, index_status)
SELECT d.id, 1, NULL, true, now(), NULL, 'metadata_only'
FROM public.document d
WHERE d.siridum_id IS NOT NULL
ON CONFLICT (document_id) DO UPDATE SET active = true, last_seen_at = now();

-- Publishable types (by document_type.id): national laws + institutional regulations/decisions.
UPDATE public.document SET is_publish = 1, updated_at = now()
WHERE siridum_id IS NOT NULL
  AND dokumen_type_id IN (
    7, 10, 11, 25, 27,          -- legacy: UU, Perpres, Keppres, Permen, Kepmen
    152, 153, 154,              -- Kepmen, Keppres, Keputusan Rektor
    157, 158, 159, 160, 161,    -- Permen, Perpres, Peraturan Rektor, Peraturan Senat, SE Rektor
    162                         -- Undang-undang
  );

-- Explicitly quarantine private agreements + internal memos (fail-closed).
UPDATE public.document SET is_publish = 0, updated_at = now()
WHERE siridum_id IS NOT NULL
  AND dokumen_type_id IN (155, 156, 165, 166, 167);

COMMIT;
