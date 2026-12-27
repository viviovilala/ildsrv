<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting-status master data (status rancangan).
 *
 * `backend\models\StatusRancangan` points at a `status_rancangan` table that is
 * not in the schema, and the controller rendered a `status-rancangan` view
 * directory that has never been committed. No role holds any
 * `/status-rancangan/*` grant.
 */
class StatusRancanganController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Status Rancangan';
}
