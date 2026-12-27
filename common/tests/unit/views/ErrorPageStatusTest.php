<?php

namespace common\tests\unit\views;

use Codeception\Test\Unit;
use Yii;
use yii\web\Application;
use yii\web\HttpException;

/**
 * Regression tests for the backend and frontend error views.
 *
 * Two defects are covered:
 *
 * 1. `backend/views/site/error.php` hardcoded "404 Oops! Page not found" for
 *    every status, so a `410 Gone` or `500` looked like a `404`.
 * 2. `Yii::$app->homeUrl` is configured as a route array (`['site/index']`) in
 *    `backend/config/main.php`. Encoding it with `Html::encode()` raised
 *    "Array to string conversion", so the error page for a normal `403` was
 *    itself an error. Rendering the view must therefore never raise.
 *
 * The backend application is built from the real backend configuration so the
 * array form of `homeUrl` is exercised exactly as it is in production.
 */
class ErrorPageStatusTest extends Unit
{
    /** @var Application|null */
    private $previousApp;

    protected function _before(): void
    {
        parent::_before();

        $this->previousApp = Yii::$app instanceof Application ? Yii::$app : null;

        $config = \yii\helpers\ArrayHelper::merge(
            require Yii::getAlias('@common/config/main.php'),
            require Yii::getAlias('@common/config/test.php'),
            require Yii::getAlias('@backend/config/main.php'),
            [
                // Restore the backend identity so the view resolves under
                // backend/views, and keep the test off any real database.
                'id' => 'app-backend-error-test',
                'basePath' => Yii::getAlias('@backend'),
                'components' => [
                    'db' => [
                        'class' => \yii\db\Connection::class,
                        'dsn' => getenv('TEST_DB_DSN') ?: 'sqlite::memory:',
                        'username' => getenv('TEST_DB_USER') ?: null,
                        'password' => getenv('TEST_DB_PASSWORD') ?: null,
                        'charset' => 'utf8',
                        'enableSchemaCache' => false,
                    ],
                    'cache' => ['class' => \yii\caching\ArrayCache::class],
                    'request' => [
                        'cookieValidationKey' => getenv('TEST_COOKIE_KEY') ?: 'test-only-cookie-key',
                    ],
                ],
            ]
        );

        new Application($config);
    }

    protected function _after(): void
    {
        if ($this->previousApp !== null) {
            Yii::$app = $this->previousApp;
        }
        parent::_after();
    }

    /**
     * Render the backend error view for a status and return the HTML.
     */
    private function renderBackend(int $statusCode): string
    {
        $view = Yii::$app->getView();
        $message = 'Uji coba status ' . $statusCode;

        return $view->renderFile(
            Yii::getAlias('@backend/views/site/error.php'),
            [
                'name' => 'Error',
                'message' => $message,
                'exception' => new HttpException($statusCode, $message),
            ]
        );
    }

    public function testHomeUrlIsConfiguredAsAnArray(): void
    {
        // Guards the assumption the fix depends on: if this ever becomes a
        // plain string the array branch in the view stops being exercised.
        $this->assertIsArray(Yii::$app->homeUrl);
    }

    public function testGoneStatusIsReportedNot404(): void
    {
        $html = $this->renderBackend(410);

        $this->assertStringContainsString('410', $html);
        $this->assertStringNotContainsString('404', $html);
        $this->assertStringContainsString('sudah tidak tersedia', $html);
    }

    public function testForbiddenStatusIsReportedNot404(): void
    {
        $html = $this->renderBackend(403);

        $this->assertStringContainsString('403', $html);
        $this->assertStringNotContainsString('404', $html);
        $this->assertStringContainsString('tidak memiliki akses', $html);
    }

    public function testNotFoundStatusStillReadsAsNotFound(): void
    {
        $html = $this->renderBackend(404);

        $this->assertStringContainsString('404', $html);
        $this->assertStringContainsString('tidak ditemukan', $html);
    }

    public function testErrorPageNeverRaisesOnArrayHomeUrl(): void
    {
        // The previous implementation threw "Array to string conversion" here.
        $html = $this->renderBackend(403);

        $this->assertStringNotContainsString('Array to string', $html);
        $this->assertStringContainsString('href=', $html);
    }

    public function testFrontendErrorViewReportsRealStatus(): void
    {
        $view = new \yii\web\View();
        $html = $view->renderFile(
            Yii::getAlias('@frontend/views/site/error.php'),
            [
                'name' => 'Gone',
                'message' => 'Konten sudah dipindahkan.',
                'exception' => new HttpException(410, 'Konten sudah dipindahkan.'),
            ]
        );

        $this->assertStringContainsString('410', $html);
        $this->assertStringContainsString('Konten sudah dipindahkan.', $html);
    }
}
