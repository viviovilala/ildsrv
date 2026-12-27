<?php

namespace common\components;

use InvalidArgumentException;
use RuntimeException;
use Yii;
use yii\helpers\FileHelper;
use yii\web\UploadedFile;

/**
 * Stores new PDFs privately and resolves existing document references in legacy storage.
 * Authorization belongs to the controller before a resolved file is sent.
 */
class DocumentStorage
{
    public const MAX_PDF_SIZE = 20 * 1024 * 1024;

    private static $newFiles = [];

    private const BASE_ALIASES = [
        '@common/dokumen',
        '@frontend/web/uploads/dokumen',
        '@backend/web/uploads',
    ];

    /** Validate the actual file instead of trusting its browser-supplied MIME or size. */
    public static function validatePdf(UploadedFile $file): void
    {
        if ($file->error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Unggahan PDF gagal atau tidak lengkap. Silakan unggah kembali.');
        }
        if (preg_match('/[\\\\\/\x00-\x1F\x7F]/', $file->name)
            || strtolower(pathinfo($file->name, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new InvalidArgumentException('Nama berkas harus valid dengan ekstensi PDF.');
        }
        if (!is_file($file->tempName) || !is_readable($file->tempName)) {
            throw new InvalidArgumentException('Berkas unggahan tidak tersedia. Silakan unggah kembali.');
        }
        $size = filesize($file->tempName);
        if ($size === false || $size < 32 || $size > self::MAX_PDF_SIZE) {
            throw new InvalidArgumentException('Ukuran PDF harus lebih dari 31 byte dan maksimal 20 MB.');
        }
        $mime = FileHelper::getMimeType($file->tempName, null, false);
        if ($mime !== 'application/pdf') {
            throw new InvalidArgumentException('Isi berkas harus berupa PDF yang valid.');
        }
        $handle = fopen($file->tempName, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException('Berkas unggahan tidak dapat dibaca.');
        }
        try {
            $header = fread($handle, 16);
            fseek($handle, max(0, $size - 2048));
            $trailer = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
        if (!preg_match('/^%PDF-[12]\.\d\b/', $header) || !preg_match('/%%EOF\s*$/', $trailer)) {
            throw new InvalidArgumentException('Berkas PDF rusak atau belum lengkap.');
        }
    }

    /** Stores a PDF under a unique server-generated name without overwriting any existing file. */
    public static function store(UploadedFile $file): string
    {
        self::validatePdf($file);
        $directory = Yii::getAlias('@common/dokumen');
        if (!is_dir($directory) && !FileHelper::createDirectory($directory, 0770)) {
            throw new RuntimeException('Document storage could not be created.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('Document storage is not writable.');
        }
        $filename = 'pdf-' . bin2hex(random_bytes(20)) . '.pdf';
        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        $target = @fopen($path, 'x+b');
        if ($target === false) {
            throw new RuntimeException('A unique document file could not be created.');
        }
        $source = null;
        try {
            $source = fopen($file->tempName, 'rb');
            if ($source === false
                || stream_copy_to_stream($source, $target, self::MAX_PDF_SIZE + 1) !== filesize($file->tempName)
                || !fflush($target)) {
                throw new RuntimeException('The uploaded document could not be saved completely.');
            }
        } catch (\Throwable $exception) {
            fclose($target);
            if (is_resource($source)) {
                fclose($source);
            }
            @unlink($path);
            throw $exception;
        }
        fclose($source);
        fclose($target);
        @chmod($path, 0640);
        self::$newFiles[$filename] = $path;

        return $filename;
    }

    /** Normalizes only known legacy relative paths, never arbitrary paths or remote URLs. */
    public static function filename(string $reference): ?string
    {
        if ($reference === '' || preg_match('/[\x00-\x1F\x7F:%\\\\]/', $reference)) {
            return null;
        }
        foreach (['common/dokumen/', 'uploads/dokumen/', 'frontend/web/uploads/dokumen/', 'backend/web/uploads/'] as $prefix) {
            if (strpos(ltrim($reference, '/'), $prefix) === 0) {
                $reference = substr(ltrim($reference, '/'), strlen($prefix));
                break;
            }
        }
        if ($reference === '' || $reference[0] === '.' || strpos($reference, '/') !== false) {
            return null;
        }

        return $reference;
    }

    public static function resolve(string $reference): ?string
    {
        $filename = self::filename($reference);
        if ($filename === null) {
            return null;
        }
        foreach (self::BASE_ALIASES as $alias) {
            $path = self::resolveInBase($alias, $filename);
            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    /** Resolves a basename and rejects symlinks escaping the selected storage directory. */
    public static function resolveInBase(string $alias, string $filename): ?string
    {
        if (self::filename($filename) !== $filename) {
            return null;
        }
        $base = realpath(Yii::getAlias($alias));
        if ($base === false) {
            return null;
        }
        $path = realpath($base . DIRECTORY_SEPARATOR . $filename);
        $prefix = $base . DIRECTORY_SEPARATOR;
        if ($path === false || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $contained = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : strpos($path, $prefix) === 0;

        return $contained ? $path : null;
    }

    public static function exists(string $reference): bool
    {
        return self::resolve($reference) !== null;
    }

    /** Rollback may delete only files created by this PHP request, never a previous attachment. */
    public static function deleteNew(string $filename): void
    {
        if (!isset(self::$newFiles[$filename])) {
            return;
        }
        $path = self::$newFiles[$filename];
        if (is_file($path) && !@unlink($path)) {
            Yii::warning('Could not clean up new document after rollback: ' . $filename, __METHOD__);
        }
        unset(self::$newFiles[$filename]);
    }
}
