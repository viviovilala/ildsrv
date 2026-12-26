<?php

namespace console\migrations;

use yii\db\Migration;

/**
 * Server-side sliding-window rate-limit table for the expensive AI endpoint paths
 * (chat / summary / search), which make synchronous calls into the local Ollama
 * service. The previous guard stored only a per-session timestamp, which is both
 * bypassable (the client discards its cookie) and absent entirely for search and
 * summary. This table is written on the server, keyed on session_id + client_ip,
 * and cleaned up by the same job that already prunes expired sessions.
 */
class m261207_013000_create_ai_rate_limit extends Migration
{
    public function up(): void
    {
        $this->createTable('{{%ai_rate_limit}}', [
            'id' => $this->primaryKey(),
            // Composite throttle key (e.g. "chat:<session_id>|<ip>").
            'throttle_key' => $this->string(255)->notNull(),
            // Epoch seconds of the most recent allowed attempt in the window.
            'last_attempt' => $this->bigInteger()->notNull(),
            'attempt_count' => $this->integer()->notNull()->defaultValue(1),
            'window_start' => $this->bigInteger()->notNull(),
        ]);

        $this->createIndex(
            'idx_ai_rate_limit_key',
            '{{%ai_rate_limit}}',
            'throttle_key'
        );
    }

    public function down(): void
    {
        $this->dropIndex('idx_ai_rate_limit_key', '{{%ai_rate_limit}}');
        $this->dropTable('{{%ai_rate_limit}}');
    }
}
