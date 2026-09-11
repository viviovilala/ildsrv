<?php

namespace common\components;

use Yii;

class FrontendFeature
{
    public const NEWS = 'news_enabled';

    public static function isEnabled(string $feature): bool
    {
        $value = (new \yii\db\Query())
            ->select('isi_konfig')
            ->from('{{%frontend_config}}')
            ->where(['nama_konfig' => $feature])
            ->scalar(Yii::$app->db);

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}