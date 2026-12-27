<?php

namespace console\migrations;

use yii\db\Migration;

/**
 * Make throttle_key uniqueness a hard constraint.
 *
 * The throttle helper issues a single INSERT ... ON CONFLICT (throttle_key) DO
 * UPDATE, which requires a unique index; the plain index created by the first
 * migration does not qualify as a conflict target.
 *
 * Deliberately avoids schema introspection: migrations must not depend on the host
 * that has a PDO driver. Every statement is idempotent and best-effort so the same
 * file can complete a partially-applied state.
 */
class m261207_014000_ai_rate_limit_unique_key extends Migration
{
    public function up(): void
    {
        // The previous migration created a non-unique idx_ai_rate_limit_key,
        // which PostgreSQL cannot serve as an ON CONFLICT target. Drop it and
        // create the unique index under a distinct name so the upsert in
        // AiController::throttleAi has a conflict target.
        $this->dropIndex('idx_ai_rate_limit_key', '{{%ai_rate_limit}}');
        $this->createIndex('uq_ai_rate_limit_key', '{{%ai_rate_limit}}', ['throttle_key'], true);
    }

    public function down(): void
    {
        $this->dropIndex('uq_ai_rate_limit_key', '{{%ai_rate_limit}}');
        $this->createIndex('idx_ai_rate_limit_key', '{{%ai_rate_limit}}', ['throttle_key']);
    }
}
