<?php

namespace console\migrations;

use yii\db\Migration;

class m260922_150000_repair_document_type_primary_key extends Migration
{
    public function safeUp()
    {
        $table = '{{%document_type}}';
        $rows = $this->db->createCommand(
            'SELECT name FROM document_type WHERE id IS NULL ORDER BY second_id'
        )->queryAll();
        $nextId = (int) $this->db->createCommand(
            'SELECT COALESCE(MAX(id), 0) + 1 FROM document_type'
        )->queryScalar();

        foreach ($rows as $row) {
            $this->update($table, ['id' => $nextId], ['name' => $row['name'], 'id' => null]);
            $this->update('{{%document}}', ['dokumen_type_id' => $nextId], [
                'jenis_peraturan' => $row['name'],
                'tipe_dokumen' => 1,
            ]);
            $nextId++;
        }

        $this->execute('CREATE SEQUENCE IF NOT EXISTS document_type_id_seq');
        $maxId = (int) $this->db->createCommand(
            'SELECT COALESCE(MAX(id), 0) FROM document_type'
        )->queryScalar();
        $this->execute("SELECT setval('document_type_id_seq', {$maxId}, true)");
        $this->execute(
            "ALTER TABLE document_type ALTER COLUMN id SET DEFAULT nextval('document_type_id_seq')"
        );
        $this->execute(
            'ALTER SEQUENCE document_type_id_seq OWNED BY document_type.id'
        );
        $this->execute('ALTER TABLE document_type ALTER COLUMN id SET NOT NULL');

        $hasPrimaryKey = (bool) $this->db->createCommand(
            "SELECT 1
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             WHERE t.relname = 'document_type' AND c.contype = 'p'"
        )->queryScalar();

        if (!$hasPrimaryKey) {
            $this->addPrimaryKey('pk_document_type_id', $table, 'id');
        }
    }

    public function safeDown()
    {
        $this->dropPrimaryKey('pk_document_type_id', '{{%document_type}}');
        $this->execute('ALTER TABLE document_type ALTER COLUMN id DROP DEFAULT');
        $this->execute('ALTER TABLE document_type ALTER COLUMN id DROP NOT NULL');
        $this->execute('DROP SEQUENCE IF EXISTS document_type_id_seq');
    }
}