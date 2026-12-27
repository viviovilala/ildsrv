<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting planning (perencanaan).
 *
 * `backend\models\Perencanaan` does not exist as a class at all, and no
 * `perencanaan` table is present in the schema. The controller rendered a
 * `perencanaan` view directory that has never been committed. No role holds
 * any `/perencanaan/*` grant.
 */
class PerencanaanController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Perencanaan';

    /**
     * The controller also declared a download action before it was retired;
     * keep it declared so it answers 410 rather than 404.
     */
    protected const ACTIONS = [
        'index', 'view', 'create', 'update', 'delete', 'download', 'parent',
    ];
}
