<?php

/**
 * Retired legacy proxy.
 *
 * This file used to include/read a remote host by URL, which turned the
 * deployment into an open proxy and allowed remote code to run in this
 * context. Public news is served by the Yii application instead:
 *
 *   /berita        -> frontend\controllers\BeritaController::actionIndex()
 *   /berita/view   -> frontend\controllers\BeritaController::actionView()
 *
 * The file is kept as a harmless 404 (no framework bootstrap needed, so it is
 * safe even if a web server executes it directly) and reveals nothing about
 * the former remote endpoint.
 */

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo "Halaman tidak ditemukan.\n";
exit;
