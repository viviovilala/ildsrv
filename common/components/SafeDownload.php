<?php

namespace common\components;

use Yii;
use yii\web\NotFoundHttpException;

/** File responses for callers which have already checked document access. */
class SafeDownload
{
    private const ALLOWED_BASE_ALIASES = [
        '@common/dokumen',
        '@common/uploads',
        '@common/uploads/rancangan',
        '@common/uploads/masyarakat',
        '@frontend/web/uploads/dokumen',
        '@backend/web/uploads',
    ];

    private const ALLOWED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'doc', 'docx',
        'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'zip',
    ];


    public static function sendFile($baseAlias, $filename, bool $inline = false)
    {
        if (!in_array($baseAlias, self::ALLOWED_BASE_ALIASES, true) || !is_string($filename)) {
            throw new NotFoundHttpException('File tidak ditemukan.');
        }
        return self::sendResolvedFile(DocumentStorage::resolveInBase($baseAlias, $filename), $inline);
    }

    public static function sendDocument(string $reference, bool $inline = false)
    {
        return self::sendResolvedFile(DocumentStorage::resolve($reference), $inline);
    }

    private static function sendResolvedFile(?string $path, bool $inline)
    {
        if ($path === null) {
            throw new NotFoundHttpException('File tidak ditemukan.');
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new NotFoundHttpException('Tipe file tidak diizinkan.');
        }
        $response = Yii::$app->response;
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response->sendFile($path, basename($path), [
            'inline' => $inline,
            'mimeType' => $ext === 'pdf' ? 'application/pdf' : \yii\helpers\FileHelper::getMimeType($path),
        ]);
    }
}
