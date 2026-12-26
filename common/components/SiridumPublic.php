<?php
namespace common\components;

use Yii;
use yii\db\Query;

class SiridumPublic
{
    public static function ids(): Query
    {
        return (new Query())->select('id')->from('public.jdih_public_document_ids');
    }

    public static function file(int $id): ?string
    {
        $r=(new Query())->select(['d.siridum_id','s.pdf_sha256','s.index_status'])
            ->from(['d'=>'document'])->innerJoin(['s'=>'jdih_siridum_state'],'s.document_id=d.id')
            ->where(['d.id'=>$id])->andWhere(['in','d.id',self::ids()])->one();
        if (!$r || !preg_match('/^[a-f0-9]{64}$/D',(string)$r['pdf_sha256']) || in_array($r['index_status'],['pdf_unavailable','pdf_hash_mismatch'],true)) { return null; }
        $file='/var/lib/jdih-siridum/'.(int)$r['siridum_id'].'-'.$r['pdf_sha256'].'.pdf';
        return is_file($file) && !is_link($file) && is_readable($file) ? $file : null;
    }
}
