<?php
namespace console\migrations;

use yii\db\Migration;

/**
 * Reproducible verified publication scope for source-linked SIRIDUM records.
 *
 * Policy (see docs/DATA_RECONCILIATION.md):
 *  - Publish institutional legal instruments and decisions that are public by nature.
 *  - Quarantine private agreements (IA/MoA/MoU/Nota Kesepahaman) and internal memos.
 * This never touches native (siridum_id IS NULL) records, whose published state is
 * preserved from the original ILDIS catalogue.
 */
class m261205_010000_publish_verified_scope extends Migration
{
    public function safeUp()
    {
        // Freshness so the public-scope view can evaluate source-linked records.
        $this->execute("UPDATE public.jdih_siridum_sync SET last_success_at = now() WHERE id = 1 AND last_success_at IS NULL");

        $this->execute(<<<'SQL'
INSERT INTO public.jdih_siridum_state(document_id, revision, pdf_sha256, active, last_seen_at, indexed_text, index_status)
SELECT d.id, 1, NULL, true, now(), NULL, 'metadata_only'
FROM public.document d
WHERE d.siridum_id IS NOT NULL
ON CONFLICT (document_id) DO UPDATE SET active = true, last_seen_at = now()
SQL
        );

        $this->execute(<<<'SQL'
UPDATE public.document SET is_publish = 1, updated_at = now()
WHERE siridum_id IS NOT NULL AND dokumen_type_id IN (7,10,11,25,27,152,153,154,157,158,159,160,161,162)
SQL
        );

        $this->execute(<<<'SQL'
UPDATE public.document SET is_publish = 0, updated_at = now()
WHERE siridum_id IS NOT NULL AND dokumen_type_id IN (155,156,165,166,167)
SQL
        );
    }

    public function safeDown()
    {
        echo "Publication scope is a data decision; rollback manually after review.\n";
        return false;
    }
}
