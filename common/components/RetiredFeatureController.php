<?php

namespace common\components;

use yii\web\Controller;
use yii\web\GoneHttpException;

/**
 * Base class for backend controllers whose feature has been retired.
 *
 * These routes still exist in RBAC and may be bookmarked, but the feature they
 * fronted was never implemented in this application: no view, no model, and in
 * most cases no database table. Before this class they were reachable routes
 * that could only ever raise a missing-view error, which surfaces as a 500.
 *
 * Answering `410 Gone` states the truth: the route was valid, the feature is
 * retired, and there is nothing to render. A placeholder page would be worse,
 * because it would look like the feature still works.
 *
 * Authorization runs first: the global `as access` filter is a behavior and is
 * triggered by the parent `beforeAction()` call, so a guest is still sent to
 * the login page and a signed-in user without the grant still gets 403. Only a
 * caller who is actually allowed to reach the route learns that it is retired.
 *
 * The action ids are declared explicitly rather than via a catch-all
 * `createAction()` override so that an unknown action id is still a normal
 * 404, and so this list is a written record of exactly which routes existed.
 */
abstract class RetiredFeatureController extends Controller
{
    /** Human readable name of the retired feature, used in the response. */
    protected const FEATURE = 'Fitur ini';

    /**
     * Action ids the retired controller used to declare.
     *
     * @var string[]
     */
    protected const ACTIONS = [
        'index', 'view', 'create', 'update', 'delete', 'parent',
    ];

    /**
     * @inheritdoc
     */
    public function actions()
    {
        $actions = [];
        foreach (static::ACTIONS as $id) {
            $actions[$id] = GoneAction::class;
        }
        return $actions;
    }

    /**
     * @inheritdoc
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        throw new GoneHttpException(
            static::FEATURE . ' sudah tidak tersedia pada sistem ini.'
        );
    }
}
