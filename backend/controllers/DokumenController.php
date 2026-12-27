<?php

namespace backend\controllers;

use common\components\AliasController;

/**
 * Legacy alias for document management.
 *
 * Document management moved to {@see PeraturanController}; this route name
 * survives in RBAC (`pustakawan` holds `/dokumen/index`, `/dokumen/view`,
 * `/dokumen/create`, `/dokumen/update`, `/dokumen/delete`) and in bookmarks.
 * The controller itself never worked: it rendered a `dokumen` view directory
 * that has never existed in this repository, so every action ended in a
 * missing-view error.
 *
 * Rather than reimplement the CRUD (which would fork document management into
 * two places), each action forwards to the canonical action with the query
 * string intact. See {@see AliasController} for why authorization still holds
 * on both the old and the new route.
 */
class DokumenController extends AliasController
{
    /**
     * @inheritdoc
     */
    protected const CANONICAL_CONTROLLER = 'peraturan';
}
