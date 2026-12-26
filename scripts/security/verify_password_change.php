<?php

declare(strict_types=1);

/**
 * Compatibility entry point for the consolidated Codeception regression test.
 *
 * Fail closed unless the dedicated isolated-test stack supplied its synthetic
 * database endpoint. This script must never be used against a deployment DB.
 */
$expected = [
    'JDIH_TEST_ISOLATED' => '1',
    'TEST_DB_DSN' => 'pgsql:host=postgres;port=5432;dbname=jdih_test',
    'TEST_DB_USER' => 'jdih_test_runner',
    'TEST_DB_PASSWORD' => 'isolated_test_only',
];

foreach ($expected as $name => $value) {
    if (getenv($name) !== $value) {
        fwrite(STDERR, "Refusing to run password regression outside the isolated test stack.\n");
        exit(2);
    }
}

$root = dirname(__DIR__, 2);
$codecept = $root . '/vendor/bin/codecept';
if (!is_file($codecept)) {
    fwrite(STDERR, "Codeception is not installed in the project vendor directory.\n");
    exit(2);
}

$command = [
    PHP_BINARY,
    $codecept,
    'run',
    '-c',
    $root . '/tests',
    'unit',
    'ProfilePasswordChangeTest',
];

$escaped = implode(' ', array_map('escapeshellarg', $command));
passthru($escaped, $status);
exit($status);
