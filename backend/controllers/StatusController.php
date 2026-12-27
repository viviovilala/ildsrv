<?php

namespace backend\controllers;

use common\components\RetiredFeatureController;

/**
 * Retired: document status lookup.
 *
 * The `status` table still holds eight rows (`Berlaku`, `Tidak Berlaku`, and
 * six relation values), but the only views that read it are dead: the
 * `data-subjek` and `artikel` view trees are rendered by no controller, and no
 * live controller imports `backend\models\Status`. `document.status` stores the
 * value directly rather than by foreign key, so nothing depends on this table
 * at runtime.
 *
 * This controller rendered a `status` view directory that has never been
 * committed, so it could only fail. `pustakawan` still holds seven
 * `/status/*` grants, so the route answers `410 Gone` instead of erroring.
 */
class StatusController extends RetiredFeatureController
{
    /**
     * @inheritdoc
     */
    protected const FEATURE = 'Fitur Status';
}
