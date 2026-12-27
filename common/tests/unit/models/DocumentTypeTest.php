<?php

namespace common\tests\unit\models;

use Codeception\Test\Unit;
use common\components\DocumentGroup;
use common\models\DocumentType;
use Yii;

class DocumentTypeTest extends Unit
{
    public function testFindBySlugInGroupReturnsPenelitianHukum(): void
    {
        $this->insertType('synthetic-penelitian', 0, 'PENELITIAN HUKUM',
            DocumentGroup::LEGISLATION_FORMATION, 'penelitian-hukum');
        $type = DocumentType::findBySlugInGroup(
            'penelitian-hukum',
            DocumentGroup::LEGISLATION_FORMATION
        );
        $this->assertNotNull($type);
        $this->assertSame('PENELITIAN HUKUM', $type->name);
    }

    public function testFindBySlugInGroupRejectsUntaggedSlug(): void
    {
        $this->insertType('synthetic-book', 0, 'BUKU HUKUM', 'legislation', 'buku-hukum');
        $type = DocumentType::findBySlugInGroup(
            'buku-hukum',
            DocumentGroup::LEGISLATION_FORMATION
        );
        $this->assertNull($type);
    }

    public function testRancanganPuuIncludesDescendantNames(): void
    {
        $root = $this->insertType('synthetic-rancangan', 0, 'RANCANGAN PUU',
            DocumentGroup::LEGISLATION_FORMATION, 'rancangan-puu');
        $child = $this->insertType('synthetic-rancangan-child', $root->id,
            'RANCANGAN PERATURAN PERUNDANG-UNDANGAN', DocumentGroup::LEGISLATION_FORMATION);
        $this->insertType('synthetic-rancangan-leaf', $child->id,
            'RANCANGAN PERATURAN DAERAH PROVINSI', DocumentGroup::LEGISLATION_FORMATION);
        $type = DocumentType::findBySlugInGroup(
            'rancangan-puu',
            DocumentGroup::LEGISLATION_FORMATION
        );
        $this->assertNotNull($type);
        $names = $type->descendantTypeNames();
        $this->assertContains('RANCANGAN PERATURAN PERUNDANG-UNDANGAN', $names);
        $this->assertContains('RANCANGAN PERATURAN DAERAH PROVINSI', $names);
    }

    public function testDescendantTraversalTerminatesOnLegacyCycle(): void
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $suffix = bin2hex(random_bytes(6));
            $root = new DocumentType([
                'second_id' => 'test-root-' . $suffix,
                'parent_id' => 0,
                'name' => 'Synthetic cycle root',
                'singkatan' => 'SCR',
                'status' => '1',
            ]);
            $this->assertTrue($root->save(), json_encode($root->errors));

            $child = new DocumentType([
                'second_id' => 'test-child-' . $suffix,
                'parent_id' => $root->id,
                'name' => 'Synthetic cycle child',
                'singkatan' => 'SCC',
                'status' => '1',
            ]);
            $this->assertTrue($child->save(), json_encode($child->errors));

            $root->parent_id = $child->id;
            $this->assertTrue($root->save(false));

            $this->assertSame([(int) $root->id, (int) $child->id], $root->descendantTypeIds());
            $this->assertSame(
                ['Synthetic cycle root', 'Synthetic cycle child'],
                $root->descendantTypeNames()
            );
        } finally {
            $transaction->rollBack();
        }
    }

    private function insertType(string $secondId, int $parentId, string $name, string $group, ?string $slug = null): DocumentType
    {
        $type = new DocumentType([
            'second_id' => $secondId . '-' . bin2hex(random_bytes(4)),
            'parent_id' => $parentId,
            'name' => $name,
            'singkatan' => 'TEST',
            'status' => '1',
            'document_group_label' => $group,
            'slug' => $slug,
        ]);
        $this->assertTrue($type->save(), json_encode($type->errors));
        return $type;
    }
}
