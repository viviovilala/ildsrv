<?php

namespace common\components;

use Yii;
use yii\helpers\Inflector;
use yii\web\Controller;
use yii\web\GoneHttpException;

/**
 * Base class for backend routes that were renamed to a canonical controller.
 *
 * The alias keeps working for anyone who bookmarked it or who holds a grant on
 * the old route name, but it does not reimplement anything: it forwards the
 * request to the canonical action, preserving the query string, and lets the
 * canonical controller answer.
 *
 * Authorization is deliberately checked twice, and both checks matter:
 *
 * 1. The global `as access` filter runs against the *requested* route, so the
 *    caller must hold the grant for the old route. An alias therefore can
 *    never be used to reach a canonical action the caller could not reach
 *    directly.
 * 2. The canonical controller's own filters run when it is dispatched, so the
 *    caller must also be allowed to reach the canonical route.
 *
 * Requiring both means the redirect is a pure rename, never an escalation.
 */
abstract class AliasController extends Controller
{
    /**
     * Canonical controller id that handles this feature, e.g. `peraturan`.
     */
    protected const CANONICAL_CONTROLLER = '';

    /**
     * Actions that exist on the alias but have no canonical equivalent.
     *
     * `parent` is the only one: in every backend controller it builds an
     * institution autocomplete from `backend\models\peraturan\Institutions`,
     * a class that does not exist in this repository, reading an
     * `institutions` table that is not in the schema. Nothing calls it, so
     * there is nothing to redirect to and the honest answer is that the action
     * is retired.
     *
     * @var string[]
     */
    protected const RETIRED_ACTIONS = ['parent'];

    /**
     * Action ids this alias forwards.
     *
     * Yii resolves the action before any filter runs, so the alias has to
     * declare the ids it accepts. They are listed explicitly (rather than with
     * a catch-all `createAction()` override) so an unknown action stays a
     * normal 404 and this list documents the exact surface of the old route.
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
            $actions[$id] = in_array($id, static::RETIRED_ACTIONS, true)
                ? GoneAction::class
                : AliasForwardAction::class;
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

        $actionId = $action->id;

        if (in_array($actionId, static::RETIRED_ACTIONS, true)
            || !$this->canonicalActionExists($actionId)) {
            throw new GoneHttpException(
                'Aksi ini sudah tidak tersedia pada sistem ini.'
            );
        }

        $params = Yii::$app->request->queryParams;
        unset($params[Yii::$app->urlManager->routeParam]);

        // `redirect()` stores the response on the application; `end()` then
        // sends it exactly once.
        $this->redirect(array_merge([static::CANONICAL_CONTROLLER . '/' . $actionId], $params));
        Yii::$app->end();
    }

    /**
     * Confirms the canonical controller really exposes the same action.
     *
     * Yii derives action IDs by kebab-casing the method name, so
     * `actionDownloadPeraturan` is reached as `download-peraturan`. The lookup
     * must therefore compare inflected IDs, not method names, or the alias
     * would wrongly treat a real canonical action as missing.
     *
     * Without this check an alias could forward to an action that does not
     * exist and turn a retired route into a misleading 404 from the wrong
     * place.
     *
     * Reflection is used rather than instantiating the controller so that this
     * check has no side effects on the canonical controller's state.
     *
     * @param string $actionId
     * @return bool
     */
    protected function canonicalActionExists(string $actionId): bool
    {
        $className = 'backend\\controllers\\'
            . str_replace(' ', '', ucwords(str_replace('-', ' ', static::CANONICAL_CONTROLLER)))
            . 'Controller';

        if (!class_exists($className)) {
            return false;
        }

        foreach ((new \ReflectionClass($className))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (strncmp($method->getName(), 'action', 6) !== 0) {
                continue;
            }
            $methodId = Inflector::camel2id(substr($method->getName(), 6));
            if (strcasecmp($methodId, $actionId) === 0) {
                return true;
            }
        }

        return false;
    }
}
