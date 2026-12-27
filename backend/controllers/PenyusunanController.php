<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: drafting preparation (penyusunan).
 *
 * The controller rendered a `penyusunan` view directory that has never been
 * committed, and the model and table it targets are not present in this
 * application. No role holds any `/penyusunan/*` grant.
 */
class PenyusunanController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Penyusunan';

    /**
     * The controller also declared a download action before it was retired;
     * keep it declared so it answers 410 rather than 404.
     */
    protected const ACTIONS = [
        'index', 'view', 'create', 'update', 'delete', 'download', 'parent',
    ];
}
