# Uji sebagai Peranan

Selaras dengan [AD-005](../architecture/AD-005-identity-roles-organisation.md), pelaku audit ialah Superadmin yang menjalankan ujian. Peranan, skop dan ID profil ujian direkod bersama tindakan melalui JejakAudit.

1. Gunakan pemasangan local atau staging dengan pangkalan data PostgreSQL khusus yang berakhir dengan `_uji_peranan`. Gunakan data contoh sahaja.
2. Untuk pemasangan local baharu, daftar Superadmin pertama dengan `php artisan abm:bootstrap-local-superadmin --role-test` bersama pilihan identiti, organisasi, alasan dan pengesahan yang sama seperti [pendaftaran local](google-local-setup.md). Tetapkan `ABM_UJI_PERANAN=true` terlebih dahulu. Pilihan itu memerlukan pangkalan data PostgreSQL `sistem_abm_uji_peranan`.
3. Sediakan akaun profil ujian aktif untuk setiap peranan dan skop yang diperlukan menggunakan Pengguna & Peranan. Profil memerlukan satu jenis peranan bukan Superadmin dan identiti Google yang telah didaftarkan.
4. Tetapkan `ABM_UJI_PERANAN=true` dan `ABM_UJI_PERANAN_PROFILES` kepada senarai e-mel profil ujian dipisahkan dengan koma. Kosongkan cache konfigurasi selepas mengubah tetapan.
5. Log masuk sebagai Superadmin. Pilih **Uji sebagai Peranan** dan **Mula Ujian** pada profil yang dikehendaki. Pilih **Kembali ke Superadmin** sebelum bertukar ke profil seterusnya.

Tetapan lalai mematikan fungsi ini. Ujian menggunakan penguatkuasaan peranan profil, termasuk skop PTJ, Tempat Bertugas dan Aktiviti Kewangan. Gunakan perkhidmatan e-mel ujian di pemasangan tersebut.
