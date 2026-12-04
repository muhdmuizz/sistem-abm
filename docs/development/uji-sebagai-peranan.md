# Uji sebagai Peranan

Selaras dengan [AD-005](../architecture/AD-005-identity-roles-organisation.md), pelaku audit ialah Superadmin yang menjalankan ujian. Peranan, skop dan ID profil ujian direkod bersama tindakan melalui JejakAudit.

1. Gunakan pemasangan local atau staging dengan pangkalan data PostgreSQL khusus yang berakhir dengan `_uji_peranan`. Gunakan data contoh sahaja.
2. Untuk pemasangan local baharu, daftar Superadmin pertama dengan `php artisan abm:bootstrap-local-superadmin --role-test` bersama pilihan identiti, organisasi, alasan dan pengesahan yang sama seperti [pendaftaran local](google-local-setup.md). Tetapkan `ABM_UJI_PERANAN=true` terlebih dahulu. Pilihan itu memerlukan pangkalan data PostgreSQL `sistem_abm_uji_peranan`.
3. Tetapkan `ABM_UJI_PERANAN=true` dan log masuk sebagai Superadmin JPNT dalam sandbox.
4. Buka **Uji sebagai Peranan**, pilih Aktiviti Kewangan dan klik **Sediakan Profil Ujian**.
5. Pilih **Mula Ujian** pada peranan yang hendak diuji. Pilih **Kembali ke Superadmin** sebelum bertukar profil.

Profil yang disediakan dalam sandbox menggunakan alamat dalaman `@role-test.invalid` tanpa identiti Google. Profil lama yang dikonfigurasikan melalui `ABM_UJI_PERANAN_PROFILES` terus disokong.

Tetapan lalai mematikan fungsi ini. Ujian menggunakan penguatkuasaan peranan profil, termasuk skop PTJ, Tempat Bertugas dan Aktiviti Kewangan. Gunakan perkhidmatan e-mel ujian di pemasangan tersebut.
