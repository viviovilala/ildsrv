<?php

/**
 * Sanitized schema of the tables used by PeraturanWorkflowTest.
 *
 * Derived from the isolated test database's information_schema (column names
 * and nullability only - no rows, no production data, no connection details).
 * Each entry is "table:column!,column?" where "!" marks a NOT NULL column.
 * Kept as plain metadata so the workflow test can run without the excluded
 * DATABASE/ildis_v4.sql dump.
 */
return [
    'document:id!,tipe_dokumen?,judul!,teu?,nomor_peraturan?,nomor_panggil?,dokumen_type_id?,bentuk_peraturan?,jenis_peraturan?,singkatan_jenis?,cetakan?,tempat_terbit?,penerbit?,tanggal_penetapan?,deskripsi_fisik?,sumber?,isbn?,bahasa?,bidang_hukum?,nomor_induk_buku?,singkatan_bentuk?,tipe_koleksi_nomor_eksemplar?,pola_nomor_eksemplar?,jumlah_eksemplar?,kala_terbit?,tahun_terbit?,tanggal_dibacakan?,pernyataan_tanggung_jawab?,edisi?,gmd?,judul_seri?,klasifikasi?,info_detil_spesifik?,abstrak?,gambar_sampul?,label?,sembunyikan_di_opac?,promosikan_ke_beranda?,status_terakhir?,status?,integrasi?,_created_by?,_updated_by?,created_at?,updated_at?,inisiatif?,pemrakarsa?,tanggal_pengundangan?,daerah?,penandatanganan?,lembaga_peradilan?,pemohon?,termohon?,jenis_perkara?,sub_klasifikasi?,amar_status?,berkekuatan_hukum_tetap?,urusan_pemerintahan?,catatan_status_peraturan?,hit_see?,hit_download?,sumber_perolehan?,is_publish?,subjek_data?,slug?,siridum_id?',
    'data_lampiran:id!,id_dokumen!,judul_lampiran!,url_lampiran?,deskripsi_lampiran?,fulltext?,akses_lampiran?,dokumen_lampiran?,pembatasan_lampiran?,status?,integrasi?,_created_by?,_updated_by?,created_at?,updated_at?,urutan?',
    'document_type:id!,second_id!,parent_id!,name!,singkatan!,status?,integrasi?,created_by?,updated_by?,created_at?,updated_at?,document_group_label?,slug?',
    'log_pustakawan:id!,controller?,dokumen_id?,keterangan?,aksi?,created_at?,updated_at?,created_by?,updated_by?',
    'data_pengarang:id!,id_dokumen!,nama_pengarang?,tipe_pengarang?,jenis_pengarang?,status?,integrasi?,_created_by?,_updated_by?,created_at?,updated_at?',
    'jenis_pengarang:id!,name!,status!,orders?,created_by?,updated_by?,created_at?,updated_at?',
    'tipe_pengarang:id!,name!,status!,orders?,created_by?,updated_by?,created_at?,updated_at?',
];
