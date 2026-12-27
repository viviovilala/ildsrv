<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: public input collection (masukan masyarakat).
 *
 * `backend\models\MasukanMasyarakat` points at a `masukan_masyarakat` table
 * that is not in the schema, and the controller rendered a
 * `masukan-masyarakat` view directory that has never been committed.
 *
 * No role holds any `/masukan-masyarakat/*` grant. Public feedback is handled
 * by `SaranController` (`/saran/*`, table `saran`), which is complete, so
 * nothing is lost by retiring this route.
 */
class MasukanMasyarakatController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Masukan Masyarakat';

    /**
     * The controller also declared download/publish/unpublish actions before
     * it was retired; keep them declared so they answer 410 rather than 404.
     */
    protected const ACTIONS = [
        'index', 'view', 'create', 'download', 'update', 'publish',
        'unpublish', 'delete', 'parent',
    ];
}
