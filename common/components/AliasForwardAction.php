<?php

namespace common\components;

use yii\base\Action;
use yii\web\GoneHttpException;

/**
 * Placeholder action that lets an alias route resolve.
 *
 * Yii resolves the action id before any `beforeAction()` filter runs, so an
 * alias controller that redirects from `beforeAction()` still has to declare
 * its action ids. This class is that declaration.
 *
 * `run()` is never reached in normal operation: the alias redirects in
 * `beforeAction()`, after the authorization filter has allowed the request.
 * Throwing here keeps the behaviour honest if the action is ever dispatched
 * directly, rather than rendering an empty page.
 */
class AliasForwardAction extends Action
{
    /**
     * @inheritdoc
     */
    public function run()
    {
        throw new GoneHttpException('Rute ini sudah dialihkan ke alamat lain.');
    }
}
