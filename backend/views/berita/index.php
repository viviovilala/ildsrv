
<?php

use mdm\admin\components\Helper;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use kartik\grid\GridView;
use yii\widgets\Pjax;
use common\components\FrontendFeature;
/* @var $this yii\web\View */
/* @var $searchModel backend\models\search\BeritaSearch */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = 'Berita';
$this->params['breadcrumbs'][] = $this->title;
$newsEnabled = FrontendFeature::isEnabled(FrontendFeature::NEWS);
?>

<div class="alert" style="display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:15px;background:#e8f5e9;border:1px solid #a5d6a7;color:#1b5e20;">
    <strong>Segmen berita publik</strong>
    <?= Html::beginForm(['toggle-news'], 'post', ['style' => 'margin:0;']) ?>
    <label style="display:flex;align-items:center;gap:8px;margin:0;font-weight:600;cursor:pointer;">
        <?= Html::checkbox('enabled', $newsEnabled, ['value' => '1', 'onchange' => 'this.form.submit()']) ?>
        Tampilkan berita di halaman publik
    </label>
    <?= Html::endForm() ?>
</div>

<?php Pjax::begin(['enablePushState' => false]); ?>

<div class="box-body table-responsive no-padding">
    <?php // echo $this->render('_search', ['model' => $searchModel]); 
    ?>
    <?= GridView::widget([

        'panel' => [
            'type' => GridView::TYPE_PRIMARY,
            'heading' => '<h3 class="panel-title"><i class="glyphicon glyphicon-book"></i> Data ' . 'Berita' . '</h3>',
        ],
        'toolbar' =>  [
            ['content' => Html::a('<i class="fa fa-plus-circle"></i> Tambah Data', ['create'], ['class' => 'btn btn-success'])],
            '{export}',
            '{toggleData}'
        ],
        'dataProvider' => $dataProvider,
        'summary' => 'Ditampilkan {begin} - {end} dari {totalCount} Data',
        'filterModel' => $searchModel,
        'layout' => "{items}\n{summary}\n{pager}",
        'columns' => [

            [
                'class' => 'yii\grid\SerialColumn',
                'contentOptions' => ['style' => 'width: 50px;', 'class' => 'text-center'],
                'header' => 'No',
                'headerOptions' => ['class' => 'text-center'],
            ],


            //'tanggal',
            [
                'attribute' => 'tanggal',
                'contentOptions' => ['style' => 'width: 150px;', 'class' => 'text-left'],
                'value' => function ($data) {
                    return \common\components\DateHelper::formatIndonesian($data->tanggal);
                }
            ],

            //'judul',
            [
                'attribute' => 'judul',
                'contentOptions' => ['style' => 'width: 300px;', 'class' => 'text-left'],
            ],
            [
                'label' => 'Isi Berita',
                'format' => 'raw',
                'attribute' => 'isi',
            ],
            //'image:ntext',
            // 'status',
            // 'created_at',
            // 'created_by',
            // 'update_at',
            // 'updated_by',


            [
                'class' => 'yii\grid\ActionColumn',
                'headerOptions' => ['style' => 'width: 150px;', 'class' => 'text-center'],
                'contentOptions' => ['style' => 'width: 150px;', 'class' => 'text-center'],
                'header' => 'Aksi',
                'template' => Helper::filterActionColumn('{view}&nbsp;&nbsp;{update}&nbsp;&nbsp;{delete}'),

                'buttons' => [
                    'view' => function ($url, $model) {
                        return
                            Html::a('<span class="btn btn-sm btn-success"><b class="fa fa-search-plus"></b></span>', ['view', 'id' => $model->id], ['title' => 'Lihat']);
                    },
                    'update' => function ($id, $model) {
                        return Html::a('<span class="btn btn-sm btn-warning"><b class="fa fa-pencil"></b></span>', ['update', 'id' => $model->id], ['title' => 'Ubah']);
                    },
                    'delete' => function ($url, $model) {
                        return Html::a('<span class="btn btn-sm btn-danger"><b class="fa fa-trash"></b></span>', ['delete', 'id' => $model->id], ['title' => 'Hapus', 'class' => '', 'data' => ['confirm' => 'Yakin akan menghapus data ini.', 'method' => 'post', 'data-pjax' => false],]);
                    },
                ],
            ],
        ],
    ]); ?>

    <?php Pjax::end(); ?>
</div>