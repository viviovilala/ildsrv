<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: category master data.
 *
 * The feature never existed in this application. `backend\models\Kategori`
 * points at a `kategori` table that is empty, and no backend view, no frontend
 * feature and no controller outside this one references the model. The
 * controller's actions render a `kategori` view directory that has never been
 * committed.
 *
 * Master data for document management is served by `TipeDokumenController`
 * (`/tipe-dokumen/*`, table `document_type`), which is complete.
 *
 * RBAC still grants `pustakawan` seven `/kategori/*` permissions, so the route
 * must answer something deliberate rather than raise a missing-view error.
 */
class KategoriController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Kategori';
}
