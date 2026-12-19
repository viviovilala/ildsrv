<?php
namespace frontend\controllers;
use frontend\models\Dokumen;
use frontend\models\DataLampiran;
use yii\db\ActiveQuery;
use yii\web\Controller;
use yii\web\Response;
class FeedController extends Controller
{
    public function actionIndex() {
        \Yii::$app->response->format=Response::FORMAT_JSON;
        \Yii::$app->response->headers->set('Cache-Control','no-store');
        return $this->enrichRows($this->fetchDocuments($this->buildBaseQuery()));
    }
    private function getDocumentSelectColumns(): array
    {
        return [
            'd.id AS idData',
            'd.tahun_terbit AS tahun_pengundangan',
            'd.tanggal_penetapan',
            'd.tanggal_pengundangan',
            'd.jenis_peraturan AS jenis',
            'd.nomor_peraturan AS noPeraturan',
            'd.judul',
            'd.nomor_panggil AS noPanggil',
            'd.singkatan_jenis AS singkatanJenis',
            'd.tempat_terbit AS tempatTerbit',
            'd.penerbit',
            'd.deskripsi_fisik AS deskripsiFisik',
            'd.sumber',
            'd.isbn',
            'd.status',
            'd.bahasa',
            'd.bidang_hukum AS bidangHukum',
            'd.teu AS teuBadan',
            'd.nomor_induk_buku AS nomorIndukBuku',
            'd.abstrak',
            'd.updated_at AS last_updated',
        ];
    }

    private function buildBaseQuery(): ActiveQuery
    {
        return Dokumen::find()
            ->alias('d')
            ->select($this->getDocumentSelectColumns())
            ->where(['in','d.id',\common\components\SiridumPublic::ids()]);
    }

    private function fetchDocuments(ActiveQuery $query): array
    {
        return $query->asArray()->all();
    }

    private function enrichRows(array $dokumen): array
    {
        $baseUrl = \Yii::$app->request->hostInfo;

        $lampiranMap = [];
        $allLampiran = DataLampiran::find()
            ->select(['id_dokumen', 'dokumen_lampiran', 'url_lampiran'])
            ->where(['id_dokumen' => array_column($dokumen, 'idData')])
            // Restricted originals (personal data) are never advertised in the feed.
            ->andWhere(['OR', ['akses_lampiran' => null], ['akses_lampiran' => '']])
            ->andWhere(['OR', ['pembatasan_lampiran' => null], ['pembatasan_lampiran' => '']])
            ->orderBy(['urutan' => SORT_ASC, 'id' => SORT_ASC])
            ->asArray()
            ->all();

        foreach ($allLampiran as $lampiran) {
            $docId = $lampiran['id_dokumen'];
            if (!isset($lampiranMap[$docId]) && !empty($lampiran['dokumen_lampiran'])) {
                $lampiranMap[$docId] = $lampiran;
            }
        }

        foreach ($dokumen as &$row) {
            if (!empty($row['abstrak'])) {
                $row['urlAbstrak'] = \Yii::$app->urlManager->createAbsoluteUrl(['/dokumen/download','id'=>$row['abstrak'],'docId'=>$row['idData']]);
            } else {
                $row['abstrak'] = '';
                $row['urlAbstrak'] = '';
            }

            $row['urlDetailPeraturan'] = \Yii::$app->urlManager->createAbsoluteUrl([
                'dokumen/view', 'id' => $row['idData']
            ]);

            $docId = $row['idData'];
            if (isset($lampiranMap[$docId])) {
                $row['fileDownload'] = $lampiranMap[$docId]['dokumen_lampiran'];
                if (!empty($lampiranMap[$docId]['url_lampiran'])) {
                    $row['urlDownload'] = $lampiranMap[$docId]['url_lampiran'];
                } else {
                    $row['urlDownload'] = \Yii::$app->urlManager->createAbsoluteUrl(['/dokumen/download','id'=>$lampiranMap[$docId]['dokumen_lampiran'],'docId'=>$docId]);
                }
            } else {
                $row['fileDownload'] = '-';
                $row['urlDownload'] = '-';
            }

            if (\common\components\SiridumPublic::file((int)$docId)) {
                $row['fileDownload']='dokumen-'.$docId.'.pdf';
                $row['urlDownload']=\Yii::$app->urlManager->createAbsoluteUrl(['/ai/pdf','id'=>$docId]);
            }
            $row['subjek'] = '';
            $row['operasi'] = '4';
            $row['display'] = '1';
        }

        return $dokumen;
    }

}
