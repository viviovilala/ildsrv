<?php

namespace common\fixtures;

use yii\test\ActiveFixture;

/**
 * Isolated synthetic administrator used by frontend functional login tests.
 * Never reuse a production identity here.
 */
class MemberFixture extends ActiveFixture
{
    public $modelClass = 'common\models\Member';
    public $tableName = '{{%user}}';
}
