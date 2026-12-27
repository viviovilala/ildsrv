<?php

declare(strict_types=1);

namespace tests\unit;

use backend\models\Member as MemberRecord;
use Codeception\Test\Unit;
use common\models\Member as MemberIdentity;
use frontend\controllers\ProfileController;
use Yii;
use yii\web\Request;
use yii\web\Response;

final class ProfilePasswordChangeTest extends Unit
{
    private const TABLE = '{{%member}}';

    public function testCurrentPasswordIsRequiredAndAuthKeyOnlyRotatesOnSuccess(): void
    {
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        $member = new MemberRecord([
            'username' => 'synthetic_pw_' . bin2hex(random_bytes(8)),
            'status' => MemberRecord::STATUS_ACTIVE,
            'member_name' => 'Synthetic password test',
            'gender' => 'L',
            'birth_date' => '1990-01-01',
            'member_type_id' => '2',
            'member_email' => 'synthetic-' . bin2hex(random_bytes(8)) . '@example.invalid',
        ]);
        $oldPassword = 'old-' . bin2hex(random_bytes(8));
        $newPassword = 'new-' . bin2hex(random_bytes(8));
        $member->setPassword($oldPassword);
        $member->generateAuthKey();

        try {
            self::assertTrue($member->save(), json_encode($member->errors));
            Yii::$app->user->setIdentity(MemberIdentity::findIdentity((int) $member->id));
            Yii::$app->set('request', ['class' => PasswordChangeRequest::class]);
            Yii::$app->set('response', ['class' => Response::class]);

            $controller = new TestableProfileController('profile', Yii::$app);
            $controller->enableCsrfValidation = false;

            $beforeHash = $member->password_hash;
            $beforeAuthKey = $member->auth_key;
            $this->post($controller, [
                'Member' => ['password_hash' => $newPassword],
                'current_password' => 'incorrect',
            ], (int) $member->id);
            $member->refresh();
            self::assertSame($beforeHash, $member->password_hash, 'Wrong current password must not change the stored hash.');
            self::assertSame($beforeAuthKey, $member->auth_key, 'Rejected changes must not rotate the auth key.');

            $this->post($controller, [
                'Member' => ['password_hash' => $newPassword],
            ], (int) $member->id);
            $member->refresh();
            self::assertSame($beforeHash, $member->password_hash, 'Missing current password must be rejected.');
            self::assertSame($beforeAuthKey, $member->auth_key, 'Missing current password must leave the auth key unchanged.');

            $this->post($controller, [
                'Member' => ['password_hash' => $newPassword],
                'current_password' => $oldPassword,
            ], (int) $member->id);
            $member->refresh();
            self::assertNotSame($beforeHash, $member->password_hash);
            self::assertTrue(Yii::$app->security->validatePassword($newPassword, $member->password_hash));
            self::assertFalse(Yii::$app->security->validatePassword($oldPassword, $member->password_hash));
            self::assertNotSame($beforeAuthKey, $member->auth_key);
        } finally {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
        }
    }

    private function post(ProfileController $controller, array $body, int $memberId): void
    {
        PasswordChangeRequest::$body = $body;
        Yii::$app->set('request', ['class' => PasswordChangeRequest::class]);
        $controller->actionPassword($memberId);
    }
}

final class TestableProfileController extends ProfileController
{
    public function render($view, $params = [], $context = null)
    {
        return '';
    }

    /**
     * Resolve the post-change redirect without an active controller. The real
     * controller redirects to ['profile', 'id' => ...]; in a bare unit context
     * there is no controller route to resolve that relative path against, so
     * the target is returned as a plain URL string.
     */
    public function redirect($url, $statusCode = 302)
    {
        if (is_array($url)) {
            return Yii::$app->getUrlManager()->createAbsoluteUrl($url);
        }

        return parent::redirect($url, $statusCode);
    }
}

final class PasswordChangeRequest extends Request
{
    public static array $body = [];

    public function post($name = null, $defaultValue = null)
    {
        if ($name === null) {
            return self::$body;
        }

        return self::$body[$name] ?? $defaultValue;
    }
}
