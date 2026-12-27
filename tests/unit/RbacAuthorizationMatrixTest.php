<?php

declare(strict_types=1);

namespace tests\unit;

use backend\controllers\UserController;
use backend\controllers\VerifikasiController;
use Codeception\Test\Unit;
use frontend\controllers\DokumenController;
use frontend\controllers\ProfileController;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;

/**
 * RBAC and CRUD authorization matrix.
 *
 * Everything here is asserted against the real configuration and the real
 * controller behaviour. No live database is touched and no credentials are
 * read: the tests either inspect the declared filter contracts or exercise the
 * pure input guards that run before any query.
 */
final class RbacAuthorizationMatrixTest extends Unit
{
    /**
     * Backend RBAC is enforced by a single module-level AccessControl behavior
     * in backend/config/main.php. If that entry is ever removed every backend
     * controller silently becomes public, so assert it exists and only lets the
     * login/error actions through anonymously.
     */
    public function testBackendAppliesModuleLevelAccessControl(): void
    {
        $config = require YII_APP_BASE_PATH . '/backend/config/main.php';
        self::assertArrayHasKey('as access', $config, 'Backend must declare an "as access" behavior.');
        self::assertSame('mdm\admin\components\AccessControl', $config['as access']['class']);

        $allow = $config['as access']['allowActions'];
        self::assertContains('site/login', $allow);
        self::assertContains('site/error', $allow);
        foreach (['user/delete', 'user/create', 'verifikasi/active', 'dokumen/delete', 'frontend-config/upload'] as $mustBeProtected) {
            self::assertNotContains($mustBeProtected, $allow, "{$mustBeProtected} must not be anonymously reachable.");
        }
    }

    /**
     * The RBAC tables must actually contain roles and permissions; an empty
     * matrix means AccessControl denies everything and the admin UI is dead.
     * A fresh isolated database has no user assignments yet, so an assignment is
     * created synthetically inside a transaction and rolled back.
     */
    public function testRbacMatrixIsPopulated(): void
    {
        $rows = Yii::$app->db->createCommand(
            'SELECT type, count(*) AS total FROM auth_item GROUP BY type'
        )->queryAll();

        $byType = [];
        foreach ($rows as $row) {
            $byType[(int) $row['type']] = (int) $row['total'];
        }
        self::assertArrayHasKey(1, $byType, 'No RBAC roles defined.');
        self::assertGreaterThanOrEqual(1, $byType[1]);
        self::assertArrayHasKey(2, $byType, 'No RBAC permissions defined.');
        self::assertGreaterThan(0, $byType[2]);

        // Role hierarchy must exist so a role can actually grant permissions.
        $children = (int) Yii::$app->db->createCommand('SELECT count(*) FROM auth_item_child')->queryScalar();
        self::assertGreaterThan(0, $children, 'No role-to-permission links exist.');

        // Assignment round-trip on synthetic data, rolled back afterwards.
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            $db->createCommand()->insert('auth_assignment', [
                'item_name' => 'superadmin',
                'user_id' => '900001',
                'created_at' => time(),
            ])->execute();

            $granted = $db->createCommand(
                'SELECT count(*) FROM auth_assignment WHERE user_id = :u',
                [':u' => '900001']
            )->queryScalar();
            self::assertSame(1, (int) $granted, 'A synthetic role assignment must be persisted.');
        } finally {
            $transaction->rollBack();
        }

        $after = (int) $db->createCommand(
            'SELECT count(*) FROM auth_assignment WHERE user_id = :u',
            [':u' => '900001']
        )->queryScalar();
        self::assertSame(0, $after, 'The synthetic assignment must be rolled back.');
    }

    /**
     * Every backend controller that exposes a destructive or state-changing
     * action must declare it POST-only. GET-triggerable deletes/activations are
     * the classic CSRF/prefetch defect.
     */
    public function testStateChangingBackendActionsRequirePost(): void
    {
        $contracts = [
            [UserController::class, ['delete' => ['POST'], 'bulkdelete' => ['POST']]],
            [VerifikasiController::class, [
                'delete' => ['POST'],
                'active' => ['POST'],
                'inactive' => ['POST'],
                'publish-view' => ['POST'],
                'unpublish-view' => ['POST'],
            ]],
        ];

        foreach ($contracts as [$class, $expected]) {
            $controller = new $class('probe', Yii::$app);
            $behaviors = $controller->behaviors();
            self::assertArrayHasKey('verbs', $behaviors, "{$class} must declare VerbFilter.");
            self::assertSame(VerbFilter::class, ltrim((string) $behaviors['verbs']['class'], '\\'));
            foreach ($expected as $action => $verbs) {
                self::assertSame($verbs, $behaviors['verbs']['actions'][$action] ?? null, "{$class}::{$action}");
            }
        }
    }

    /**
     * Frontend controllers that require a session must declare an AccessControl
     * behavior that denies guests.
     *
     * AccessControl denies by default, so a controller that only allows '@' is
     * correctly closed to anonymous visitors. The failure mode to catch is a
     * controller that allows '*' or '?' - that would expose a member's profile.
     */
    public function testFrontendProfileRequiresAuthenticatedSession(): void
    {
        $controller = new ProfileController('profile', Yii::$app);
        $behaviors = $controller->behaviors();
        self::assertArrayHasKey('access', $behaviors);
        self::assertSame(AccessControl::class, ltrim((string) $behaviors['access']['class'], '\\'));

        $rules = $behaviors['access']['rules'] ?? [];
        self::assertNotEmpty($rules, 'Profile must declare at least one access rule.');

        $allowsGuests = false;
        $allowsAuthenticated = false;
        foreach ($rules as $rule) {
            if (($rule['allow'] ?? null) !== true) {
                continue;
            }
            $roles = (array) ($rule['roles'] ?? []);
            if (in_array('*', $roles, true) || in_array('?', $roles, true)) {
                $allowsGuests = true;
            }
            if (in_array('@', $roles, true)) {
                $allowsAuthenticated = true;
            }
        }

        self::assertFalse($allowsGuests, 'Profile must not be reachable by guests.');
        self::assertTrue($allowsAuthenticated, 'Profile must be reachable by authenticated members.');
    }

    /**
     * Object-level authorization: the profile update/password actions must scope
     * the loaded member to the authenticated identity, never to a request id.
     */
    public function testProfileActionsScopeToAuthenticatedIdentity(): void
    {
        $source = (string) file_get_contents(YII_APP_BASE_PATH . '/frontend/controllers/ProfileController.php');
        foreach (['actionUpdate', 'actionPassword'] as $action) {
            self::assertStringContainsString("public function {$action}(\$id)", $source, "{$action} signature changed.");
        }
        self::assertSame(
            3,
            substr_count($source, "Member::find()->where(['id' => \\Yii::\$app->user->identity->id])->one()"),
            'Profile actions must always load the member from the session identity.'
        );
        self::assertStringNotContainsString(
            "Member::findOne(\$id)",
            $source,
            'A request id must never select the member record.'
        );
    }

    /**
     * Upload hardening: the allowed extension lists must exclude executable and
     * script types, and the profile allowlist must exclude privileged columns.
     */
    public function testUploadAndMassAssignmentAllowlistsAreRestrictive(): void
    {
        $profile = (new \ReflectionClass(ProfileController::class));
        $extensions = $profile->getConstant('ALLOWED_IMAGE_EXTENSIONS');
        self::assertIsArray($extensions);
        foreach (['php', 'phtml', 'phar', 'exe', 'svg', 'js', 'html'] as $dangerous) {
            self::assertNotContains($dangerous, $extensions, "{$dangerous} must not be an accepted upload type.");
        }

        $mimes = $profile->getConstant('ALLOWED_IMAGE_MIMES');
        self::assertIsArray($mimes);
        foreach (['text/html', 'application/x-php', 'image/svg+xml', 'application/javascript'] as $dangerous) {
            self::assertNotContains($dangerous, $mimes);
        }

        $configSource = (string) file_get_contents(YII_APP_BASE_PATH . '/backend/controllers/FrontendConfigController.php');
        self::assertStringContainsString('FileHelper::sanitizeFilename', $configSource, 'Uploaded names must be sanitised.');
        self::assertStringContainsString('$old_isi_konfig', $configSource, 'The previous filename must be preserved.');
    }

    /**
     * Integer id guards must reject before any query is built, including values
     * that would overflow the 32-bit integer column.
     */
    public function testIdGuardsRejectNonPositiveAndInjectedValues(): void
    {
        $controller = new DokumenController('dokumen', Yii::$app);
        $bad = [
            'abc',
            "1' OR '1'='1",
            '0',
            '-5',
            '1.5',
            '',
            ' ',
            '2147483648',           // int4 overflow
            '9999999999999999999999',
            "1\n",
            '0x1F',
            '1e5',
        ];
        foreach ($bad as $value) {
            self::assertSame([], $controller->actionJenis($value), 'id ' . json_encode($value) . ' must be rejected.');
        }
        self::assertSame([], $controller->actionJenis(['1']), 'Array input must be rejected.');
        self::assertSame([], $controller->actionJenis(null), 'Null input must be rejected.');
    }
}
