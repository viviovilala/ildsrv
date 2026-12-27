<?php
/**
 * Build the local YUPI mascot assets used by the JDIH frontend.
 *
 * Input is the user-provided close-up of YUPI (151x148). The source is kept
 * untouched: the image is copied onto a transparent square canvas ("contain",
 * never cropped) so the face, smile, crown and colours are preserved, then
 * downscaled for each UI size. No upscaling and no invented artwork.
 *
 * The reference folder and the posters are never copied into the repository.
 *
 * Usage (PowerShell):
 *   php scripts/assets/build-yupi-assets.php "C:\path\to\referensi\download (5).webp"
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php build-yupi-assets.php <path-to-yupi-closeup.webp>\n");
    exit(1);
}

$source = $argv[1];
if (!is_file($source)) {
    fwrite(STDERR, "Source image not found: {$source}\n");
    exit(1);
}

$info = getimagesize($source);
if ($info === false) {
    fwrite(STDERR, "Unreadable image: {$source}\n");
    exit(1);
}

$src = imagecreatefromwebp($source);
if ($src === false) {
    fwrite(STDERR, "GD could not decode the WebP source.\n");
    exit(1);
}

$sw = imagesx($src);
$sh = imagesy($src);

$outDir = dirname(__DIR__, 2) . '/frontend/assets/img/yupi';
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

/**
 * Contain the full source image (aspect preserved, nothing cropped) inside a
 * transparent square canvas of $size x $size.
 */
function containOnCanvas($src, int $sw, int $sh, int $size)
{
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));

    $scale = min($size / $sw, $size / $sh);
    $w = max(1, (int) round($sw * $scale));
    $h = max(1, (int) round($sh * $scale));
    $x = (int) floor(($size - $w) / 2);
    $y = (int) floor(($size - $h) / 2);

    imagealphablending($dst, true);
    imagecopyresampled($dst, $src, $x, $y, 0, 0, $w, $h, $sw, $sh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);

    return $dst;
}

// Display sizes are <= the native width, so every output is a downscale.
$targets = [
    // Floating "Tanya AI" launcher + assistant avatar (displayed at 26-40px).
    'yupi-avatar-128.png' => 128,
    // Splash / preloader brand mark (displayed at ~120-140px).
    'yupi-mascot-151.png' => 151,
];

foreach ($targets as $name => $size) {
    $img = containOnCanvas($src, $sw, $sh, $size);
    $path = $outDir . '/' . $name;
    if (!imagepng($img, $path, 9)) {
        fwrite(STDERR, "Failed to write {$path}\n");
        exit(1);
    }
    imagedestroy($img);
    echo "wrote {$path}\n";
}

// WebP variants (same pixels) so the deployment exercises the WebP MIME path.
foreach ($targets as $name => $size) {
    $img = containOnCanvas($src, $sw, $sh, $size);
    $path = $outDir . '/' . str_replace('.png', '.webp', $name);
    if (!imagewebp($img, $path, 92)) {
        fwrite(STDERR, "Failed to write {$path}\n");
        exit(1);
    }
    imagedestroy($img);
    echo "wrote {$path}\n";
}

imagedestroy($src);
echo "done: source {$sw}x{$sh} preserved, no upscaling, no crop\n";
