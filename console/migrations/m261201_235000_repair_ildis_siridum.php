<?php
namespace console\migrations;

use yii\db\Migration;
use yii\db\Query;

class m261201_235000_repair_ildis_siridum extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->schema->getTableSchema('document', true);
        if (!$schema->getColumn('siridum_id')) {
            $this->addColumn('document', 'siridum_id', $this->bigInteger());
            $this->createIndex('ux_document_siridum_id', 'document', 'siridum_id', true);
        }
        $auth = \Yii::$app->authManager;
        foreach (['admin', 'superadmin'] as $roleName) {
            $role = $auth->getRole($roleName);
            if (!$role) { continue; }
            foreach (['/peraturan/*', '/catatan-verifikasi/*', '/site/index', '/site/logout'] as $name) {
                $permission = $auth->getPermission($name);
                if (!$permission) {
                    $permission = $auth->createPermission($name);
                    $permission->description = 'Administrative route ' . $name;
                    $auth->add($permission);
                }
                if (!$auth->hasChild($role, $permission)) {
                    $auth->addChild($role, $permission);
                }
            }
        }
        $auth->invalidateCache();
    }

    public function safeDown()
    {
        echo "Not automatically reversible; source links must be preserved.\n";
        return false;
    }
}
