<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting initiator master data (pemrakarsa).
 *
 * `backend\models\Pemrakarsa` points at a `pemrakarsa` table that is not in the
 * schema, and the controller rendered a `pemrakarsa` view directory that has
 * never been committed. No role holds any `/pemrakarsa/*` grant.
 */
class PemrakarsaController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Pemrakarsa';
}
