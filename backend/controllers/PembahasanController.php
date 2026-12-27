<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: legislative drafting discussion (pembahasan).
 *
 * `backend\models\Rancangan` points at a `rancangan` table that is not in the
 * schema, and the controller rendered a `pembahasan` view directory that has
 * never been committed. No role holds any `/pembahasan/*` grant.
 */
class PembahasanController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Pembahasan';
}
