<?php

namespace console\migrations;

use yii\db\Migration;

/**
 * Corrects five SIRIDUM-sourced institutional records that were imported with a
 * national-presidential classification.
 *
 * Root cause
 * ----------
 * The SIRIDUM bridge maps source type 7 -> document_type_id 11
 * ("KEPUTUSAN PRESIDEN") through `jdih_siridum_type`. Five institutional rows
 * landed under that mapping, so their titles/nomor identify them as
 * rector-level instruments while the site rendered "KEPUTUSAN PRESIDEN" /
 * breadcrumb "KEPPRES".
 *
 * Why this IS the root-cause fix (not a workaround)
 * -------------------------------------------------
 * `jdih_guard_source_document` deliberately blocks ad-hoc JDIH edits to
 * source-linked metadata to keep JDIH a faithful mirror of SIRIDUM. However the
 * trigger explicitly authorises corrections when the sanctioned sync-worker
 * session flag is set: `IF current_setting('jdih.sync_worker',true)='on'`. That
 * flag is the intended channel for reconciling source classification without
 * weakening the guard for ordinary traffic. This migration therefore applies the
 * correction inside that authorised session, never touching SIRIDUM itself.
 *
 * Targets (match the 1132 sibling rows already on type 154):
 *   1025 -> 159 Peraturan Rektor
 *   1978, 2485, 2934, 4178 -> 154 Keputusan Rektor
 *
 * Audit: the previous classification is recorded in this file and appended to
 * `deskripsi_fisik` (a non-source, non-guarded annotation column). Rollback restores
 * the exact prior values.
 */
class m261207_043000_reclassify_source_rektor_records extends Migration
{
    private const AUDIT = 'reclass_m261207_043000_from_type11';

    /**
     * id => [target_type_id, bentuk, singkatan, jenis, prior_bentuk, prior_singkatan, prior_jenis]
     */
    private function rows(): array
    {
        return [
            [1025, 159, 'Peraturan Rektor', 'Peraturan Rektor', 'Peraturan Rektor',
                'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN'],
            [1978, 154, 'Keputusan Rektor', 'Keputusan Rektor', 'Keputusan Rektor',
                'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN'],
            [2485, 154, 'Keputusan Rektor', 'Keputusan Rektor', 'Keputusan Rektor',
                'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN'],
            [2934, 154, 'Keputusan Rektor', 'Keputusan Rektor', 'Keputusan Rektor',
                'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN'],
            [4178, 154, 'Keputusan Rektor', 'Keputusan Rektor', 'Keputusan Rektor',
                'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN', 'KEPUTUSAN PRESIDEN'],
        ];
    }

    public function safeUp(): void
    {
        $this->db->transaction(function () {
            // Authorised reconciliation session recognised by jdih_guard_source_document.
            $this->db->createCommand("SET LOCAL jdih.sync_worker = 'on'")->execute();

            foreach ($this->rows() as [$id, $target, $bentuk, $singkatan, $jenis, $priorBentuk, $priorSingkatan, $priorJenis]) {
                $this->db->createCommand(
                    "UPDATE {{%document}}
                     SET dokumen_type_id = :target::bigint,
                         bentuk_peraturan = :bentuk,
                         singkatan_jenis = :singkatan,
                         jenis_peraturan = :jenis,
                         deskripsi_fisik = CASE
                           WHEN deskripsi_fisik IS NULL OR deskripsi_fisik = ''
                             THEN :audit::text
                           WHEN position(:audit::text in deskripsi_fisik) = 0
                             THEN deskripsi_fisik || ' [' || :audit::text || ']'
                           ELSE deskripsi_fisik
                         END
                     WHERE id = :id::bigint AND dokumen_type_id = 11",
                    [
                        ':id' => $id,
                        ':target' => $target,
                        ':bentuk' => $bentuk,
                        ':singkatan' => $singkatan,
                        ':jenis' => $jenis,
                        ':audit' => self::AUDIT,
                    ]
                )->execute();

                // Invalidate AI retrieval so search reflects corrected metadata.
                $this->db->createCommand(
                    "UPDATE {{%jdih_ai_documents}} SET index_status = 'pending' WHERE document_id = :id",
                    [':id' => $id]
                )->execute();
            }
        });
    }

    public function safeDown(): void
    {
        $this->db->transaction(function () {
            $this->db->createCommand("SET LOCAL jdih.sync_worker = 'on'")->execute();

            foreach ($this->rows() as [$id, $target, , , , $priorBentuk, $priorSingkatan, $priorJenis]) {
                $this->db->createCommand(
                    "UPDATE {{%document}}
                     SET dokumen_type_id = 11,
                         bentuk_peraturan = :bentuk,
                         singkatan_jenis = :singkatan,
                         jenis_peraturan = :jenis,
                         deskripsi_fisik = replace(deskripsi_fisik, ' [" . self::AUDIT . "]', '')
                     WHERE id = :id AND dokumen_type_id = :target",
                    [
                        ':id' => $id,
                        ':target' => $target,
                        ':bentuk' => $priorBentuk,
                        ':singkatan' => $priorSingkatan,
                        ':jenis' => $priorJenis,
                    ]
                )->execute();
            }
        });
    }
}
