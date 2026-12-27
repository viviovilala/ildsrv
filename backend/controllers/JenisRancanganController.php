<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting-rule types (jenis rancangan).
 *
 * `backend\models\JenisRancangan` does not exist as a class at all, and no
 * `jenis_rancangan` table is present in the schema. The controller rendered a
 * `jenis-rancangan` view directory that has never been committed, so every
 * action could only fail.
 *
 * `pustakawan` still holds seven `/jenis-rancangan/*` grants, so the route
 * answers `410 Gone` rather than raising a missing-view error.
 */
class JenisRancanganController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Jenis Rancangan';
}
