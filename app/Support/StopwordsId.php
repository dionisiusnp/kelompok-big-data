<?php

namespace App\Support;

class StopwordsId
{
    /**
     * Stopword umum Bahasa Indonesia (kata fungsi: partikel, kata ganti, kata sambung, dsb).
     * Daftar ini dipakai untuk LDA saja (BoW) — tidak diterapkan ke korpus BERTopic
     * karena BERTopic butuh struktur kalimat utuh (lihat docs/feature-documentation.md).
     */
    private const GENERAL = [
        'yang', 'untuk', 'dengan', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'ada',
        'tidak', 'juga', 'akan', 'saya', 'kami', 'kita', 'mereka', 'dia', 'anda', 'kamu',
        'adalah', 'atau', 'karena', 'jika', 'maka', 'tapi', 'tetapi', 'namun', 'serta',
        'oleh', 'pada', 'dalam', 'sudah', 'belum', 'masih', 'telah', 'sangat', 'lebih',
        'paling', 'bisa', 'dapat', 'harus', 'perlu', 'ingin', 'mau', 'agar', 'supaya',
        'saat', 'ketika', 'waktu', 'tahun', 'hari', 'bulan', 'satu', 'dua', 'tiga',
        'bagi', 'antara', 'terhadap', 'sebagai', 'sebuah', 'suatu', 'para', 'semua',
        'setiap', 'banyak', 'sedikit', 'hanya', 'saja', 'pun', 'lah', 'kah', 'nya',
        'yaitu', 'yakni', 'seperti', 'lainnya', 'lain', 'begitu', 'demikian',
    ];

    /**
     * Stopword domain khusus proyek ini (nama institusi dan variannya).
     * Dibuang supaya tidak mendominasi kata kunci topik pada hasil LDA.
     */
    private const DOMAIN = [
        'kampus', 'universitas', 'undika', 'dinamika', 'stikom', 'surabaya', 'kampusnya',
    ];

    public static function all(): array
    {
        return array_values(array_unique(array_merge(self::GENERAL, self::DOMAIN)));
    }

    public static function isStopword(string $token): bool
    {
        static $set = null;
        $set ??= array_fill_keys(self::all(), true);

        return isset($set[$token]);
    }
}
