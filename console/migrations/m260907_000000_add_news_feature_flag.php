<?php

namespace console\migrations;

use yii\db\Migration;

class m260907_000000_add_news_feature_flag extends Migration
{
    private const FEATURE_NAME = 'news_enabled';

    public function safeUp()
    {
        $exists = (new \yii\db\Query())
            ->from('{{%frontend_config}}')
            ->where(['nama_konfig' => self::FEATURE_NAME])
            ->exists($this->db);

        if (!$exists) {
            $this->insert('{{%frontend_config}}', [
                'nama_konfig' => self::FEATURE_NAME,
                'isi_konfig' => '0',
                'default' => '0',
                'jenis' => 'boolean',
            ]);
        }
    }

    public function safeDown()
    {
        $this->delete('{{%frontend_config}}', ['nama_konfig' => self::FEATURE_NAME]);
    }
}