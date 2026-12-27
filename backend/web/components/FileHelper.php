<?php

// FileHelper.php
namespace backend\web\components;

use yii\base\Module;

class FileHelper extends Module
{
    /**
     * Reduce a client-supplied filename to a single safe leaf. Strips directory
     * components (both / and \), parent-directory tokens, control bytes, and any
     * character outside a conservative allowlist, then normalises the extension.
     *
     * The previous implementation only rewrote the extension and returned the name
     * unchanged otherwise, which let an authenticated upload carry `/`, `\`, `..`, or
     * NUL into the destination path and write outside the intended directory.
     *
     * Always returns a non-empty basename so the ~40 existing callers keep their
     * string-only contract. Non-allowlisted extensions are rewritten to `txt` (the
     * original behaviour). When nothing usable remains after sanitisation a random
     * fallback name is generated so the caller never writes to the directory itself.
     *
     * @param string $filename the browser-supplied filename
     * @param string[] $allowedExtensions lowercase extensions without dots
     * @return string a safe basename (never null, never empty, never a traversal)
     */
    public static function sanitizeFilename($filename, $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'])
    {
        // Normalise separators first so basename() treats both / and \ as directory bounds.
        $base = basename(str_replace('\\', '/', (string) $filename));
        // Drop control bytes (NUL, CR, LF, TAB, ...) before any filesystem call.
        $base = preg_replace('/[\x00-\x1F\x7F]/', '', $base);
        // Collapse everything outside [A-Za-z0-9._-] to underscore (spaces, unicode, ...).
        $base = preg_replace('/[^A-Za-z0-9._-]/', '_', $base);
        // A leading dot would make the file hidden or form a `..` component.
        $base = ltrim((string) $base, '.');
        // Drop any interior '..' tokens that survived (defence in depth).
        $base = str_replace('..', '.', $base);

        $extension = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            // Preserve the original behaviour: rewrite a non-allowlisted extension to txt.
            $base = pathinfo($base, PATHINFO_FILENAME) . '.txt';
            $extension = 'txt';
        }

        // If sanitisation consumed the whole name, mint a random leaf so callers never
        // write to the directory itself.
        if ($base === '' || $base === '.' || $base === '.txt') {
            $base = 'file-' . bin2hex(random_bytes(8)) . '.' . $extension;
        }

        return $base;
    }
}
