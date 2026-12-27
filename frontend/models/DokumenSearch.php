<?php

namespace frontend\models;

use common\components\DocumentGroup;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;

/** Public document search with publication and page category enforced in SQL. */
class DokumenSearch extends Dokumen
{
    public $subyek;

    /** PDF availability filter: '' (any), '1' (has attachment), '0' (metadata only). */
    public $pdf;

    public function rules()
    {
        return [
            [['id', 'tipe_dokumen', 'daerah', 'hit_see', 'hit_download', 'dokumen_type_id', 'integrasi'], 'integer'],
            [['tanggal_penetapan', 'tanggal_dibacakan', 'tanggal_pengundangan', 'created_at', 'updated_at'],
                'date', 'format' => 'php:Y-m-d'],
            [$this->textFilters(), 'string'],
            [['pdf'], 'safe'],
        ];
    }

    public function scenarios()
    {
        return Model::scenarios();
    }

    public function search($params)
    {
        $query = Dokumen::find()->alias('document')->with('authors')->where(['document.is_publish' => 1]);

        // Controller defaults describe the page, so GET parameters cannot replace them.
        $scope = [];
        foreach (['tipe_dokumen', 'jenis_peraturan', 'bentuk_peraturan', 'singkatan_jenis', 'status'] as $attribute) {
            if ($this->$attribute !== null && $this->$attribute !== '') {
                $scope[$attribute] = $this->$attribute;
                $query->andWhere(['document.' . $attribute => $this->$attribute]);
            }
        }

        if ((int) ($scope['tipe_dokumen'] ?? 0) === Dokumen::TYPE_MONOGRAFI) {
            $formationNames = DocumentType::groupTypeNames(DocumentGroup::LEGISLATION_FORMATION);
            if ($formationNames !== []) {
                $query->andWhere(['or', ['document.jenis_peraturan' => null],
                    ['not in', 'document.jenis_peraturan', $formationNames]]);
            }
        }

        return $this->filteredProvider($query, $params, $scope);
    }

    /** @param string[] $names Exact names belonging to the requested document group. */
    public function searchByTypeNames(array $names, array $params): ActiveDataProvider
    {
        $query = Dokumen::find()->alias('document')->with('authors')->where([
            'document.is_publish' => 1,
            'document.tipe_dokumen' => Dokumen::TYPE_MONOGRAFI,
            'document.jenis_peraturan' => $names,
        ]);

        return $this->filteredProvider($query, $params, ['tipe_dokumen' => Dokumen::TYPE_MONOGRAFI]);
    }

    private function filteredProvider($query, array $params, array $scope): ActiveDataProvider
    {
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => 10],
            'sort' => ['defaultOrder' => [
                'tahun_terbit' => SORT_DESC,
                'dokumen_type_id' => SORT_ASC,
                'id' => SORT_DESC,
            ]],
        ]);

        if (isset($params[$this->formName()]) && !is_array($params[$this->formName()])) {
            $this->addError('judul', 'Filter pencarian tidak valid.');
            $query->andWhere('0=1');
            return $dataProvider;
        }
        $this->load($params);
        foreach ($scope as $attribute => $value) {
            $this->$attribute = $value;
        }

        if (!$this->validate()) {
            $query->andWhere('0=1');
            return $dataProvider;
        }

        foreach (['id', 'tipe_dokumen', 'daerah', 'hit_see', 'hit_download', 'dokumen_type_id', 'integrasi',
            'tanggal_penetapan', 'tanggal_dibacakan', 'tanggal_pengundangan', 'created_at', 'updated_at',
            'nomor_peraturan', 'tahun_terbit', 'jenis_peraturan', 'status'] as $attribute) {
            $query->andFilterWhere(['document.' . $attribute => $this->$attribute]);
        }

        foreach ($this->textFilters() as $attribute) {
            if (!in_array($attribute, ['subyek', 'nama_pengarang', 'nomor_peraturan', 'tahun_terbit',
                'jenis_peraturan', 'status'], true)) {
                // ILIKE: human-readable text search must be case-insensitive on
                // PostgreSQL (LIKE is case-sensitive there). Identifier-like
                // columns such as nomor_peraturan stay exact matches above.
                $query->andFilterWhere($this->caseInsensitiveLike('document.' . $attribute, $this->$attribute));
            }
        }

        // EXISTS keeps pagination and counts correct when a document has several subjects/authors.
        if ($this->subyek !== null && $this->subyek !== '') {
            $subjects = (new Query())->select('subject.id')->from(['subject' => 'data_subyek'])
                ->where('[[subject.id_dokumen]] = [[document.id]]')
                ->andWhere($this->caseInsensitiveLike('subject.subyek', $this->subyek));
            $query->andWhere(['exists', $subjects]);
        }
        if ($this->nama_pengarang !== null && $this->nama_pengarang !== '') {
            $authors = (new Query())->select('author_data.id')->from(['author_data' => 'data_pengarang'])
                ->innerJoin(['author' => 'pengarang'], '[[author.id]] = [[author_data.nama_pengarang]]')
                ->where('[[author_data.id_dokumen]] = [[document.id]]')
                ->andWhere($this->caseInsensitiveLike('author.name', $this->nama_pengarang));
            $query->andWhere(['exists', $authors]);
        }

        // PDF availability: metadata-only documents must stay findable, so
        // this is an explicit opt-in filter over the attachment relation.
        $attachments = (new Query())->select('attachment.id')->from(['attachment' => 'data_lampiran'])
            ->where('[[attachment.id_dokumen]] = [[document.id]]')
            ->andWhere(['not', ['attachment.dokumen_lampiran' => null]])
            ->andWhere(['<>', 'attachment.dokumen_lampiran', '']);
        if ($this->pdf === '1') {
            $query->andWhere(['exists', $attachments]);
        } elseif ($this->pdf === '0') {
            $query->andWhere(['not exists', $attachments]);
        } elseif ($this->pdf !== null && $this->pdf !== '') {
            $this->addError('pdf', 'Filter PDF tidak valid.');
            $query->andWhere('0=1');
        }

        return $dataProvider;
    }

    /**
     * Trims surrounding whitespace and escapes LIKE wildcards so user input is
     * matched literally ("%" or "_" in a query must not widen the result set).
     */
    private function normalizeLike($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $value));
    }

    /**
     * Keep case-insensitive searches portable to SQLite-backed isolated tests.
     */
    private function caseInsensitiveLike(string $column, $value): array
    {
        $pattern = $this->normalizeLike($value);
        if (\Yii::$app->db->driverName === 'sqlite') {
            return ['like', new Expression('LOWER([[' . $column . ']])'), mb_strtolower($pattern)];
        }

        return ['ilike', $column, $pattern];
    }

    private function textFilters(): array
    {
        return ['judul', 'teu', 'nomor_peraturan', 'nomor_panggil', 'bentuk_peraturan', 'jenis_peraturan',
            'singkatan_jenis', 'cetakan', 'tempat_terbit', 'penerbit', 'deskripsi_fisik', 'sumber', 'isbn',
            'bahasa', 'bidang_hukum', 'nomor_induk_buku', 'singkatan_bentuk', 'tipe_koleksi_nomor_eksemplar',
            'pola_nomor_eksemplar', 'jumlah_eksemplar', 'kala_terbit', 'tahun_terbit', 'pernyataan_tanggung_jawab',
            'edisi', 'gmd', 'judul_seri', 'klasifikasi', 'info_detil_spesifik', 'abstrak', 'gambar_sampul',
            'label', 'sembunyikan_di_opac', 'promosikan_ke_beranda', 'status_terakhir', 'status', '_created_by',
            '_updated_by', 'inisiatif', 'pemrakarsa', 'penandatanganan', 'lembaga_peradilan', 'pemohon',
            'termohon', 'jenis_perkara', 'sub_klasifikasi', 'subyek', 'nama_pengarang', 'amar_status',
            'berkekuatan_hukum_tetap', 'urusan_pemerintahan', 'catatan_status_peraturan'];
    }
}
