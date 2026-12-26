<?php

declare(strict_types=1);

namespace tests\unit;

use backend\controllers\UserController;
use backend\controllers\VerifikasiController;
use Codeception\Test\Unit;
use frontend\controllers\DokumenController;
use frontend\controllers\ProfileController;
use ReflectionClass;
use ReflectionMethod;
use Yii;

final class SecurityAndCrudRegressionTest extends Unit
{
    public function testDokumenJenisRejectsNonNumericInputWithoutDatabaseQuery(): void
    {
        $controller = new DokumenController('dokumen', Yii::$app);
        self::assertSame([], $controller->actionJenis('abc'));
        self::assertSame([], $controller->actionJenis("1' OR '1'='1"));
        self::assertSame([], $controller->actionJenis('0'));
        self::assertSame([], $controller->actionJenis('-5'));
    }

    public function testProfileUpdateAllowlistExcludesPrivilegedAttributes(): void
    {
        $ref = new ReflectionClass(ProfileController::class);
        $allowed = $ref->getConstant('ALLOWED_PROFILE_ATTRIBUTES');
        self::assertIsArray($allowed);
        foreach (['status', 'password_hash', 'auth_key', 'password_reset_token', 'member_type_id', 'username', 'created_by', 'updated_by'] as $forbidden) {
            self::assertNotContains($forbidden, $allowed, "Privileged field {$forbidden} must not be mass-assignable in profile update.");
        }
    }

    public function testBackendUserCreateAllowsGetAndPostWhileDeleteRequiresPost(): void
    {
        $controller = new UserController('user', Yii::$app);
        $behaviors = $controller->behaviors();
        $actions = $behaviors['verbs']['actions'] ?? [];
        self::assertSame(['POST'], $actions['delete']);
        self::assertSame(['POST'], $actions['bulkdelete']);
        self::assertContains('GET', $actions['create']);
        self::assertContains('POST', $actions['create']);
    }

    public function testVerifikasiControllerEnforcesPostAndOptionalTahunOnActive(): void
    {
        $controller = new VerifikasiController('verifikasi', Yii::$app);
        $behaviors = $controller->behaviors();
        $actions = $behaviors['verbs']['actions'] ?? [];
        foreach (['delete', 'active', 'inactive', 'publish-view', 'unpublish-view'] as $action) {
            self::assertSame(['POST'], $actions[$action] ?? null, "Verifikasi action {$action} must require POST.");
        }

        $method = new ReflectionMethod(VerifikasiController::class, 'actionActive');
        $params = $method->getParameters();
        self::assertCount(2, $params);
        self::assertTrue($params[1]->isOptional(), 'actionActive($id, $tahun = null) must allow omitting $tahun.');
    }
}
