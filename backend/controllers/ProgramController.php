<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting programme (program).
 *
 * `backend\models\Program` does not exist as a class at all, and no `program`
 * table is present in the schema. The controller rendered a `program` view
 * directory that has never been committed. No role holds any `/program/*`
 * grant.
 */
class ProgramController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Program';
}
