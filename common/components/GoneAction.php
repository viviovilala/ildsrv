<?php

namespace common\components;

use yii\base\Action;
use yii\web\GoneHttpException;

/**
 * Placeholder action that lets a retired route resolve.
 *
 * Yii calls `createAction()` before any `beforeAction()` filter runs, so a
 * controller whose actions are all handled in `beforeAction()` still has to
 * declare them. Without this, the route would fail with
 * `Unable to resolve the request` before the retired-feature response could
 * ever be produced.
 *
 * The action body is never reached in normal operation: the controller's
 * `beforeAction()` raises the `410 Gone` first, after the authorization filter
 * has allowed the request through. Throwing here as well keeps the behaviour
 * correct even if the action is dispatched directly.
 */
class GoneAction extends Action
{
    /**
     * @inheritdoc
     */
    public function run()
    {
        throw new GoneHttpException('Fitur ini sudah tidak tersedia pada sistem ini.');
    }
}
