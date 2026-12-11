<?php

namespace app\models;

use app\services\AgendaStatusResolver;
use yii\data\ActiveDataProvider;
use yii\db\Expression;

/**
 * AgendaSearch dipakai di halaman index untuk filter, search, & sorting.
 */
class AgendaSearch extends Agenda
{
    /** @var string|null 'akan_datang' | 'selesai' | null (semua) */
    public $waktuFilter;

    public function rules()
    {
        return [
            [['agenda_id', 'lokasi_id'], 'integer'],
            [['nomor_surat', 'pembahasan', 'tahun_akademik', 'tanggal', 'waktuFilter'], 'safe'],
            // Whitelist ketat: nilai status dari query string tidak pernah
            // masuk ke SQL kalau bukan salah satu status yang dikenal.
            ['status', 'in', 'range' => array_keys(self::statusList())],
        ];
    }

    /**
     * @param array $params parameter request (biasanya Yii::$app->request->queryParams)
     * @param \DateTimeImmutable|null $sekarang waktu acuan; null = waktu sekarang
     *        pada zona waktu aplikasi. Bisa diinjeksi supaya filter dan status
     *        yang ditampilkan bisa diuji pada satu titik waktu yang sama.
     */
    public function search(array $params, ?\DateTimeImmutable $sekarang = null): ActiveDataProvider
    {
        $query = Agenda::find()->andWhere(['deleted_at' => null]);

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'sort' => [
                'defaultOrder' => ['tanggal' => SORT_DESC, 'waktu_mulai' => SORT_ASC],
            ],
            'pagination' => ['pageSize' => 10],
        ]);

        $this->load($params);

        if (!$this->validate()) {
            return $dataProvider;
        }

        $query->andFilterWhere(['tanggal' => $this->tanggal]);

        if (!empty($this->pembahasan)) {
            $keyword = $this->pembahasan;

            $matchingLokasiIds = Lokasi::find()
                ->select('lokasi_id')
                ->leftJoin('{{%unit}}', '{{%unit}}.unit_id = {{%lokasi}}.unit_id')
                ->where(['like', '{{%lokasi}}.lokasi', $keyword])
                ->orWhere(['like', '{{%unit}}.nama_unit', $keyword])
                ->column();

            $query->andWhere(['or',
                ['like', 'pembahasan', $keyword],
                ['like', 'nomor_surat', $keyword],
                ['lokasi_id' => $matchingLokasiIds],
            ]);
        }

        // Sumber waktu tunggal: zona waktu aplikasi (Asia/Jakarta), bukan
        // date() mentah yang bergantung pada zona waktu PHP. Di proses
        // CLI/cron zona waktu PHP bisa berbeda, dan filter tidak boleh ikut
        // bergeser karenanya.
        $now = AgendaStatusResolver::sekarangDb($sekarang);

        if (!empty($this->status)) {
            $query->andWhere(AgendaStatusResolver::sqlKondisiStatus($this->status, $now));
        }

        if ($this->waktuFilter === 'akan_datang') {
            // "Akan Datang" = jadwal belum selesai, memakai titik waktu yang
            // sama dengan resolver (detik dipotong).
            $query->andWhere(new Expression(
                AgendaStatusResolver::sqlTitikSelesai() . ' >= :nowUpcoming',
                [':nowUpcoming' => $now]
            ));
        } elseif ($this->waktuFilter === 'selesai') {
            $query->andWhere(new Expression(
                AgendaStatusResolver::sqlTitikSelesai() . ' < :nowPast',
                [':nowPast' => $now]
            ));
        }

        return $dataProvider;
    }
}
