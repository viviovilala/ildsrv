<?php

namespace common\components;

use frontend\models\DataLampiran;
use frontend\models\Dokumen;
use Yii;
use yii\db\Expression;
use yii\web\BadRequestHttpException;

class DocumentCounter
{
    public static function recordView(int $documentId): void
    {
        Dokumen::updateAll(
            ['hit_see' => new Expression('COALESCE(hit_see, 0) + 1')],
            ['id' => $documentId]
        );

        if (Yii::$app->has('visitorCounter')) {
            Yii::$app->visitorCounter->trackVisit((string) $documentId);
        }
    }

    public static function recordDownload(int $documentId): void
    {
        Dokumen::updateAll(
            ['hit_download' => new Expression('COALESCE(hit_download, 0) + 1')],
            ['id' => $documentId]
        );
    }

    /**
     * @return array{views: int, downloads: int}
     */
    public static function getCounts(int $documentId): array
    {
        $model = Dokumen::find()
            ->select(['hit_see', 'hit_download'])
            ->where(['id' => $documentId])
            ->one();

        return [
            'views' => (int) ($model->hit_see ?? 0),
            'downloads' => (int) ($model->hit_download ?? 0),
        ];
    }

    public static function fileBelongsToDocument(int $documentId, string $filename): bool
    {
        if (DocumentStorage::filename($filename) !== $filename) {
            return false;
        }
        $doc = Dokumen::findOne($documentId);
        if ($doc === null) {
            return false;
        }

        if (!empty($doc->abstrak) && DocumentStorage::filename($doc->abstrak) === $filename) {
            return true;
        }

        $references = DataLampiran::find()
            ->select('dokumen_lampiran')
            ->where(['id_dokumen' => $documentId])
            ->column();
        foreach ($references as $reference) {
            if (DocumentStorage::filename((string) $reference) === $filename) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the filename is a public attachment or the document abstract.
     * Restricted attachments (personal data) fail closed, including when the
     * caller knows the exact filename.
     */
    public static function fileIsPubliclyServable(int $documentId, string $filename): bool
    {
        $doc = Dokumen::findOne($documentId);
        if ($doc === null) {
            return false;
        }
        if (!empty($doc->abstrak) && DocumentStorage::filename($doc->abstrak) === $filename) {
            return true;
        }
        foreach (DataLampiran::find()->where(['id_dokumen' => $documentId])->all() as $attachment) {
            if (DocumentStorage::filename((string) $attachment->dokumen_lampiran) === $filename) {
                return $attachment->isPubliclyAccessible();
            }
        }
        return false;
    }

    public static function assertFileBelongsToDocument(int $documentId, string $filename): void
    {
        if (!self::fileBelongsToDocument($documentId, $filename)) {
            throw new BadRequestHttpException('File tidak terkait dengan dokumen ini.');
        }
    }
}
