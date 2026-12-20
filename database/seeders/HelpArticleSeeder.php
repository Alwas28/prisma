<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Isi awal Panduan Penggunaan. Hanya menambah artikel yang belum ada (berdasarkan slug),
 * sehingga artikel yang sudah diubah admin tidak tertimpa saat seeder dijalankan ulang.
 */
class HelpArticleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->articles() as $order => $article) {
            HelpArticle::firstOrCreate(['slug' => $article['slug']], [
                ...$article,
                'sort_order' => $article['sort_order'] ?? $order,
                'is_published' => true,
            ]);
        }
    }

    /**
     * @return list<array{slug: string, category: string, title: string, summary: string, body: string, audience: ?list<string>}>
     */
    private function articles(): array
    {
        $lecturers = [Role::DOSEN, Role::ANGGOTA];
        $admins = [Role::SUPER_ADMIN, Role::ADMIN_LPPM];

        return [
            [
                'slug' => 'mengenal-aplikasi',
                'category' => 'memulai',
                'title' => 'Mengenal {aplikasi} dan alur hibah internal',
                'summary' => 'Gambaran singkat alur hibah dari pembukaan sampai penutupan, serta peran setiap pengguna.',
                'audience' => null,
                'body' => <<<'MD'
{aplikasi} adalah sistem untuk mengelola hibah internal **penelitian** dan **pengabdian kepada masyarakat (PkM)** di LPPM.

## Alur hibah

1. **Pembukaan hibah**: LPPM membuka hibah beserta skema dan jadwal tiap tahapan.
2. **Pengajuan**: dosen menyusun dan mengajukan proposal bersama timnya.
3. **Verifikasi administrasi**: LPPM memeriksa kelengkapan proposal.
4. **Penilaian**: reviewer menilai proposal; validator TKT memvalidasi pengukuran TKT.
5. **Penetapan & pengumuman**: pimpinan/LPPM menetapkan penerima dan mengumumkan hasil.
6. **Pelaksanaan**: kontrak, pencairan dana, monitoring & evaluasi (monev), laporan kemajuan, laporan akhir, dan luaran.
7. **Penutupan**: hibah dinyatakan selesai setelah laporan dan luaran diterima.

## Peran pengguna

| Peran | Tugas utama |
|---|---|
| Dosen (Ketua) | Mengajukan proposal, laporan, dan luaran |
| Anggota | Bergabung dalam tim proposal |
| Reviewer | Menilai proposal dan menjadi evaluator monev |
| Validator TKT | Memvalidasi pengukuran TKT |
| Admin LPPM | Mengelola program, seleksi, dan pelaksanaan |
| Pimpinan | Menetapkan penerima dan memantau rekap |
| Auditor | Melihat laporan dan audit log |
| Super Admin | Mengatur pengguna, role, dan pengaturan sistem |

Satu akun dapat memiliki beberapa peran, misalnya Dosen sekaligus Reviewer.
MD,
            ],
            [
                'slug' => 'masuk-dan-melengkapi-profil',
                'category' => 'memulai',
                'title' => 'Masuk, melengkapi profil, dan foto',
                'summary' => 'Cara masuk, mengisi NIDN, program studi, nomor HP, foto profil, dan mengganti kata sandi.',
                'audience' => null,
                'body' => <<<'MD'
## Masuk ke sistem

Buka halaman **Masuk {aplikasi}**, lalu isi email dan kata sandi. Bila lupa kata sandi, gunakan tautan **Lupa kata sandi** untuk menerima tautan atur ulang lewat email.

## Melengkapi profil

1. Buka menu **Akun → Profil Saya**.
2. Unggah **foto profil** (JPG/PNG/WEBP, maks. 3 MB). Foto dipotong persegi otomatis.
3. Isi **NIDN/NIDK**, **nomor HP/WhatsApp**, dan **Program Studi (homebase)**. Fakultas mengikuti program studi.
4. Simpan.

Di halaman yang sama Anda dapat mengatur **notifikasi email** dan **mengganti kata sandi**.

> Dosen juga perlu melengkapi **Profil Riset** (ORCID, SINTA, Scopus, Google Scholar) sebelum dapat mengajukan proposal. Lihat panduan *Profil Riset*.
MD,
            ],
            [
                'slug' => 'notifikasi-dan-pengumuman',
                'category' => 'memulai',
                'title' => 'Notifikasi, pengingat, dan pengumuman',
                'summary' => 'Di mana melihat pemberitahuan, pengingat tenggat, dan pengumuman LPPM.',
                'audience' => null,
                'body' => <<<'MD'
- **Lonceng** di kanan atas menampilkan notifikasi terbaru, misalnya undangan anggota tim, hasil verifikasi, atau tugas penilaian. Klik notifikasi untuk membuka halaman terkait.
- Semua notifikasi ada di menu **Akun → Notifikasi**; tandai sudah dibaca atau saring yang belum dibaca.
- **Pengingat tenggat** dikirim otomatis beberapa hari sebelum batas pengajuan, penilaian, atau laporan.
- **Pengumuman** LPPM tampil di dashboard dan di menu **Pengumuman**.
- Notifikasi juga dikirim lewat email bila pilihan email di **Profil Saya** aktif.
MD,
            ],
            [
                'slug' => 'mengajukan-proposal',
                'category' => 'proposal',
                'title' => 'Mengajukan proposal hibah',
                'summary' => 'Langkah demi langkah menyusun proposal dari Identitas sampai Ajukan.',
                'audience' => $lecturers,
                'body' => <<<'MD'
## Sebelum mulai

- Pastikan **Profil Riset** sudah lengkap (ORCID, ID SINTA, Scopus Author ID atau "belum memiliki", dan Google Scholar).
- Pastikan jadwal pengajuan pada pembukaan hibah sedang berlangsung.

## Langkah pengajuan

1. Buka **Hibah Saya → Hibah Dibuka**, pilih pembukaan dan skema, lalu buat proposal.
2. Lengkapi setiap langkah di halaman ubah proposal:
   - **Identitas**: judul, ringkasan, kata kunci, bidang ilmu, durasi, dan mitra (wajib untuk PkM).
   - **Tim Pengusul**: undang anggota (lihat panduan *Mengundang anggota tim*).
   - **Substansi**: isi setiap bagian sesuai panjang minimal.
   - **RAB**: tambahkan komponen biaya; total tidak boleh melebihi pagu skema.
   - **TKT**: isi pengukuran TKT awal bila skema mewajibkan.
   - **Dokumen**: unggah dokumen wajib skema.
   - **Ajukan**: periksa daftar kekurangan, lalu ajukan.
3. Langkah yang belum lengkap ditandai beserta daftar masalahnya. Proposal hanya dapat diajukan bila semua langkah lengkap.

> Proposal yang **dikembalikan** saat verifikasi dapat diperbaiki dan diajukan ulang selama jadwal perbaikan dibuka. Riwayat versi RAB dan dokumen tersimpan otomatis.
MD,
            ],
            [
                'slug' => 'mengundang-anggota-tim',
                'category' => 'proposal',
                'title' => 'Mengundang anggota tim dan menanggapi undangan',
                'summary' => 'Ketua mengundang dosen lain; anggota menyetujui atau menolak undangan.',
                'audience' => $lecturers,
                'body' => <<<'MD'
## Untuk ketua

1. Pada langkah **Tim Pengusul**, cari dosen berdasarkan nama atau NIDN, isi peran/kontribusinya, lalu undang.
2. Anggota menerima notifikasi. Status **Menunggu Persetujuan** berubah menjadi **Bersedia** atau **Menolak**.
3. Hapus anggota yang menolak. Proposal tidak dapat diajukan selama masih ada undangan yang menunggu atau ditolak.
4. Jumlah anggota tidak boleh melebihi batas skema.

> Ingin mencari rekan dengan kepakaran tertentu? Gunakan **Direktori Riset**.

## Untuk anggota

Buka notifikasi undangan atau menu **Proposal Saya**, lalu pilih **setuju** atau **tolak** bergabung.
MD,
            ],
            [
                'slug' => 'pengukuran-tkt',
                'category' => 'tkt',
                'title' => 'Mengisi pengukuran TKT',
                'summary' => 'Cara mengisi indikator TKT, mengunggah bukti, dan memahami hasil validasi.',
                'audience' => [Role::DOSEN, Role::ANGGOTA, Role::VALIDATOR_TKT],
                'body' => <<<'MD'
Tingkat Kesiapterapan Teknologi (TKT) mengukur kematangan hasil riset pada skala 1–9.

## Mengisi TKT awal

1. Buka langkah **TKT** pada proposal (atau menu **Hibah Saya → Pengukuran TKT**).
2. Pilih instrumen yang sesuai bidang, lalu isi capaian setiap indikator mulai dari level terendah.
3. Unggah **bukti** pendukung untuk indikator yang diminta.
4. Tetapkan **TKT target** di akhir kegiatan.
5. Level TKT dihitung otomatis dari capaian indikator.

## Validasi

Setelah proposal diajukan, **validator TKT** yang ditugaskan LPPM memeriksa pengukuran dan buktinya, lalu menetapkan level tervalidasi. Bila diminta perbaikan, perbarui isian dan ajukan ulang.

Pengukuran **TKT akhir** dilakukan menjelang akhir pelaksanaan hibah.
MD,
            ],
            [
                'slug' => 'menilai-proposal',
                'category' => 'penilaian',
                'title' => 'Menilai proposal (Reviewer)',
                'summary' => 'Membuka tugas penilaian, mengisi skor per kriteria, dan mengirim rekomendasi.',
                'audience' => [Role::REVIEWER],
                'body' => <<<'MD'
1. Buka **Penilaian → Daftar Tugas**. Tugas baru juga diberitahukan lewat notifikasi.
2. Isi **pernyataan konflik kepentingan** pada formulir penilaian. Bila ada konflik, jelaskan agar LPPM dapat menugaskan reviewer lain.
3. Baca substansi, RAB, TKT, dan dokumen proposal.
4. Isi **skor setiap kriteria** sesuai rubrik skema dan beri komentar.
5. Pilih **rekomendasi**, lalu **kirim** penilaian sebelum batas tahap penilaian.

Penilaian yang sudah dikirim tidak dapat diubah, kecuali LPPM membukanya kembali.

> Reviewer juga dapat ditugaskan sebagai **evaluator monev** (menu **Penilaian → Jadwal Monev**).
MD,
            ],
            [
                'slug' => 'validasi-tkt',
                'category' => 'penilaian',
                'title' => 'Memvalidasi TKT (Validator TKT)',
                'summary' => 'Memeriksa pengukuran TKT dan bukti dari pengusul, lalu menetapkan level tervalidasi.',
                'audience' => [Role::VALIDATOR_TKT],
                'body' => <<<'MD'
1. Buka **Validator TKT → Validasi TKT** untuk melihat pengukuran yang ditugaskan.
2. Periksa capaian setiap indikator dan bukti yang diunggah pengusul.
3. Tetapkan **level TKT tervalidasi** dan beri catatan.
4. Bila bukti belum memadai, minta perbaikan. Pengusul akan menerima notifikasi dan dapat mengajukan ulang.
MD,
            ],
            [
                'slug' => 'pelaksanaan-hibah',
                'category' => 'pelaksanaan',
                'title' => 'Pelaksanaan hibah: kontrak, pencairan, laporan, dan luaran',
                'summary' => 'Yang perlu dilakukan ketua setelah proposal didanai.',
                'audience' => $lecturers,
                'body' => <<<'MD'
Buka **Pelaksanaan → Hibah Berjalan**, lalu pilih hibah Anda.

## Kontrak dan pencairan

- LPPM mencatat **kontrak** dan **pencairan dana** per tahap. Riwayat pencairan tampil di halaman pelaksanaan.
- Pencairan tahap II dilakukan setelah tahap I cair dan **laporan kemajuan diterima**.

## Laporan

1. Unggah **laporan kemajuan** dan **laporan keuangan** sebelum batas tahapnya, lengkap dengan persentase capaian dan penggunaan dana.
2. LPPM mengevaluasi laporan: diterima atau diminta perbaikan.
3. Unggah **laporan akhir** menjelang akhir kegiatan.

## Luaran

Catat setiap **luaran** (artikel, HKI, buku, video, produk, dll.) beserta status capaian dan tautan/bukti. LPPM memvalidasi luaran tersebut.

## Monev

Bila LPPM menjadwalkan **monev**, Anda menerima notifikasi berisi waktu, metode, dan evaluator. Setelah monev, tanggapi rekomendasi evaluator melalui kolom **tindak lanjut**.
MD,
            ],
            [
                'slug' => 'monev-evaluator',
                'category' => 'pelaksanaan',
                'title' => 'Melaksanakan monev (Evaluator)',
                'summary' => 'Mengisi hasil monitoring dan evaluasi untuk hibah yang ditugaskan.',
                'audience' => [Role::REVIEWER, Role::ADMIN_LPPM, Role::SUPER_ADMIN],
                'body' => <<<'MD'
1. Buka **Jadwal Monev** untuk melihat jadwal yang ditugaskan kepada Anda.
2. Pada atau setelah tanggal monev, buka jadwal tersebut lalu isi **hasil monev**: kesesuaian dengan target, temuan, dan rekomendasi.
3. Ketua pengusul menerima notifikasi dan menanggapi rekomendasi lewat tindak lanjut.
MD,
            ],
            [
                'slug' => 'profil-riset-identitas',
                'category' => 'profil_riset',
                'title' => 'Melengkapi Profil Riset dan kepakaran',
                'summary' => 'Mengisi ORCID, SINTA, Scopus, Google Scholar, kepakaran, dan metrik SINTA.',
                'audience' => null,
                'body' => <<<'MD'
Buka **Akun → Profil Riset**, lalu klik **Ubah** pada kartu Identitas Peneliti.

## Isian wajib (sebelum mengajukan proposal)

| Isian | Cara mendapatkan |
|---|---|
| ORCID iD | Daftar gratis di orcid.org; format 0000-0000-0000-0000 |
| ID SINTA | Angka di akhir tautan profil SINTA Anda |
| Scopus Author ID | Dari profil Scopus; centang **Belum memiliki** bila belum ada |
| Google Scholar | Salin tautan profil Scholar Anda |

## Kepakaran

Isi **jabatan fungsional**, **bidang ilmu**, dan **kata kunci kepakaran** (pisahkan dengan koma, maks. 10). Kepakaran dipakai untuk **Direktori Riset** dan untuk **merekomendasikan Anda sebagai reviewer** proposal yang sesuai bidang.

## Metrik SINTA

SINTA tidak menyediakan API publik, jadi salin **skor SINTA** dan **h-index** dari halaman profil SINTA Anda. Tanggal pembaruan dicatat otomatis.
MD,
            ],
            [
                'slug' => 'sinkronisasi-publikasi',
                'category' => 'profil_riset',
                'title' => 'Sinkronisasi publikasi: ORCID/OpenAlex, Google Scholar, SISTER',
                'summary' => 'Menarik publikasi otomatis, meninjau pratinjau, dan memilih karya milik Anda.',
                'audience' => null,
                'body' => <<<'MD'
Pada kartu **Sinkronisasi Data** di Profil Riset:

- **ORCID & OpenAlex**: klik **Sinkronkan**. Publikasi ber-DOI dan jumlah sitasi ditarik berdasarkan ORCID Anda.
- **Google Scholar**: Scholar tidak menyediakan API. Buka profil Scholar, klik **Tampilkan lainnya** sampai semua artikel muncul, tekan **Ctrl+S** (jenis *Halaman web, lengkap*), lalu unggah berkas **.html**-nya. Ekspor BibTeX/CSV juga diterima, tetapi Scholar tidak menyertakan jumlah sitasi di dalamnya.
- **SISTER**: klik **Tarik dari SISTER** (aktif bila LPPM sudah mengonfigurasi koneksi). Data SISTER langsung berlabel terverifikasi.

## Pratinjau

Hasil tarikan selalu tampil sebagai **pratinjau**. Centang hanya karya yang benar milik Anda. Karya yang sudah ada di profil ditandai **Sudah ada** dan dilewati.

> Kuartil jurnal (Q1–Q4) terisi otomatis dari daftar Scimago bila ISSN jurnal ditemukan.
MD,
            ],
            [
                'slug' => 'input-manual-hki-dan-penelitian-lama',
                'category' => 'profil_riset',
                'title' => 'Input manual: HKI, penelitian lama, dan pengabdian',
                'summary' => 'Menambahkan HKI, penelitian/pengabdian yang sudah selesai, dan karya tanpa DOI.',
                'audience' => null,
                'body' => <<<'MD'
Klik **Tambah Manual** pada kartu **Rekam Riset**, lalu pilih jenisnya.

## HKI

Isi judul, tahun, **jenis HKI** (hak cipta, paten, paten sederhana, merek, desain industri), **nomor pencatatan/permohonan**, **status** (Permohonan atau Terdaftar/Granted), tanggal, pemegang hak, dan inventor/pencipta. Tambahkan **sertifikat HKI** pada bagian **Dokumen Pendukung**.

## Penelitian atau pengabdian yang sudah selesai

1. Pilih **Penelitian** atau **Pengabdian**.
2. Isi **Tahun Mulai** dan **Tahun Selesai** (boleh tahun-tahun lalu).
3. Pilih **Sumber Pendanaan** (Internal PT, Kemdiktisaintek, BRIN, Kementerian/Lembaga, Pemda, Industri, Luar Negeri, atau Mandiri). **Lingkup** terisi otomatis dan dapat diubah.
4. Isi peran (ketua/anggota), skema/program, nama pemberi dana, jumlah dana, dan anggota tim.
5. Pada **Dokumen Pendukung**, klik **Tambah Dokumen** untuk melampirkan kontrak, SK, surat tugas, laporan akhir, atau dokumen lain (opsional, bisa lebih dari satu).

> Hibah internal yang dikelola lewat {aplikasi} **tidak perlu** diinput; datanya tampil otomatis. Hibah internal sebelum {aplikasi} dipakai diinput dengan sumber pendanaan **Internal Perguruan Tinggi**.

## Luaran dari penelitian

Saat menambah publikasi atau HKI, pilih **Luaran dari Penelitian/Pengabdian** untuk menautkannya ke kegiatan asalnya.

## Verifikasi

Rekam manual menunggu **verifikasi LPPM**. Bila ditolak, alasan tampil di rekam tersebut; perbaiki lalu simpan untuk diverifikasi ulang. Rekam yang sudah terverifikasi tidak dapat diubah.
MD,
            ],
            [
                'slug' => 'portal-riset-dan-privasi',
                'category' => 'profil_riset',
                'title' => 'Portal Riset publik dan menyembunyikan profil',
                'summary' => 'Apa yang tampil di portal, dan cara menyembunyikan profil Anda.',
                'audience' => null,
                'body' => <<<'MD'
**Portal Riset** (halaman beranda dan **Direktori Riset**) menampilkan kepakaran, foto, publikasi, HKI, dan kegiatan dosen kepada publik.

## Yang tidak pernah ditampilkan

NIDN, email, nomor HP, nominal dana, dan berkas bukti.

## Menyembunyikan profil

1. Buka **Profil Riset → Ubah**.
2. Matikan **Tampilkan profil saya di Portal Riset**, lalu simpan.

Profil, foto, dan karya Anda tidak lagi muncul di portal, tetapi tetap dipakai di {aplikasi} (proposal dan rekap LPPM). Anda masih dapat membuka pratinjau profil publik sendiri.
MD,
            ],
            [
                'slug' => 'mengelola-program-hibah',
                'category' => 'administrasi',
                'title' => 'Menyiapkan periode, skema, dan pembukaan hibah',
                'summary' => 'Urutan menyiapkan program hibah sebelum dibuka untuk dosen.',
                'audience' => $admins,
                'body' => <<<'MD'
Gunakan menu **Program Hibah** sesuai urutan berikut:

1. **Periode Hibah**: buat periode tahun anggaran.
2. **Skema Hibah**: atur jenis kegiatan (penelitian/PkM), batas anggota, dokumen wajib, kewajiban TKT, dan **rubrik penilaian** (total bobot harus 100%).
3. **Instrumen TKT**: impor atau periksa instrumen pengukuran TKT.
4. **Pembukaan Hibah**: pilih periode, skema beserta pagu, dan **jadwal setiap tahap** (pengajuan, verifikasi, penilaian, pengumuman, laporan kemajuan, laporan akhir). Terbitkan agar tampil di **Hibah Dibuka**.

> Pengingat tenggat otomatis mengikuti jadwal tahap. Hari pengingat diatur Super Admin di **Pengaturan**.
MD,
            ],
            [
                'slug' => 'seleksi-proposal',
                'category' => 'administrasi',
                'title' => 'Seleksi: verifikasi, reviewer, dan validasi TKT',
                'summary' => 'Memeriksa kelengkapan, menugaskan reviewer berdasarkan kepakaran, dan validator TKT.',
                'audience' => $admins,
                'body' => <<<'MD'
## Verifikasi administrasi

Buka **Seleksi → Verifikasi Proposal**. Periksa kelengkapan, lalu tetapkan hasilnya: **lolos**, **dikembalikan** untuk perbaikan (dengan catatan), atau **tidak lolos**.

## Reviewer & penilaian

1. Buka **Seleksi → Reviewer & Penilaian**, lalu pilih proposal.
2. Lihat **Rekomendasi berdasarkan kepakaran**: reviewer diurutkan menurut kecocokan kepakarannya dengan judul, kata kunci, dan bidang ilmu proposal. Tim pengusul otomatis dikecualikan.
3. Tugaskan minimal dua reviewer. Penilaian yang sudah dikirim dapat dibuka kembali bila perlu.

## Validasi TKT

Buka **Seleksi → Validasi TKT** untuk menugaskan validator pada pengukuran TKT proposal.
MD,
            ],
            [
                'slug' => 'verifikasi-rekam-riset',
                'category' => 'administrasi',
                'title' => 'Memverifikasi rekam riset dosen',
                'summary' => 'Menggunakan antrean verifikasi untuk menyetujui atau menolak rekam riset.',
                'audience' => $admins,
                'body' => <<<'MD'
Buka **Pelaksanaan → Verifikasi Rekam Riset**.

1. Tab **Menunggu** berisi rekam yang belum diperiksa; rekam yang memiliki bukti tampil lebih dulu.
2. Saring berdasarkan jenis, ada/tidaknya bukti, fakultas, atau cari judul/nama dosen.
3. Unduh dan periksa bukti, lalu **verifikasi** satu per satu atau centang beberapa rekam dan pilih **Verifikasi Terpilih**.
4. Untuk rekam yang tidak sesuai, pilih **Tolak** dan tulis alasannya. Dosen menerima notifikasi dan dapat memperbaikinya; rekam yang diperbaiki kembali ke antrean.

> Waspadai rekam penelitian manual yang menduplikasi hibah internal {aplikasi}, karena dapat terhitung dua kali di rekap LKPS.
MD,
            ],
            [
                'slug' => 'penetapan-dan-pengumuman',
                'category' => 'laporan',
                'title' => 'Penetapan penerima dan pengumuman hasil',
                'summary' => 'Menetapkan proposal didanai, mencetak berita acara, dan mengumumkan hasil.',
                'audience' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM, Role::PIMPINAN],
                'body' => <<<'MD'
1. Buka **Hasil & Penetapan** (Admin) atau **Persetujuan & Penetapan** (Pimpinan), lalu pilih pembukaan hibah.
2. Tinjau nilai reviewer dan rekomendasi setiap proposal, lalu **tetapkan** didanai (dengan jumlah dana) atau tidak didanai.
3. Setelah semua proposal pada tahap penilaian ditetapkan dan tahap pengumuman dibuka, **umumkan hasil**. Pengusul menerima notifikasi.
4. Cetak **Berita Acara** dan **Lampiran SK** dari menu **Laporan & Ekspor**. Dokumen bertanda DRAF sampai hasil diumumkan.
MD,
            ],
            [
                'slug' => 'laporan-ekspor-dan-rekap-riset',
                'category' => 'laporan',
                'title' => 'Laporan, ekspor Excel, dan Rekap Riset Dosen (LKPS)',
                'summary' => 'Mengunduh rekap hibah, rekap riset dosen, dan tabel penelitian & PkM format LKPS.',
                'audience' => [Role::SUPER_ADMIN, Role::ADMIN_LPPM, Role::PIMPINAN, Role::AUDITOR],
                'body' => <<<'MD'
## Laporan & Ekspor

Menu **Laporan & Informasi → Laporan & Ekspor** menampilkan rekap hibah per periode, pembukaan, dan fakultas, serta unduhan Excel rekap proposal, penilaian, dan luaran.

## Rekap Riset Dosen

Menu **Rekap Riset Dosen** menampilkan:

- Tren publikasi, HKI, penelitian, dan pengabdian per tahun.
- Publikasi per fakultas/program studi.
- Tabel **Penelitian & PkM per Sumber Pembiayaan (LKPS)** untuk TS-2 s.d. TS, termasuk hibah internal {aplikasi}.
- Rekap per dosen beserta kelengkapan identitas peneliti.

Klik **Ekspor Excel** untuk mengunduh lembar rekap dosen, seluruh rekam riset, dan lembar **LKPS Penelitian & PkM**. Auditor fakultas hanya melihat data fakultasnya.

> Admin LPPM dapat mengimpor daftar **Scimago (SJR)** setiap tahun di halaman ini agar kuartil jurnal terisi otomatis.
MD,
            ],
            [
                'slug' => 'pengguna-role-dan-pengaturan',
                'category' => 'administrasi',
                'title' => 'Pengguna, role & permission, dan pengaturan sistem',
                'summary' => 'Mengelola akun, memberi role, mengatur hak akses, dan pengaturan global.',
                'audience' => $admins,
                'body' => <<<'MD'
## Pengguna

Menu **Administrasi Sistem → Pengguna**: tambah atau nonaktifkan akun, atur program studi, dan berikan role. Role Super Admin, Admin LPPM, Pimpinan, dan Auditor hanya dapat diberikan Super Admin.

## Fakultas & Prodi

Kelola daftar fakultas dan program studi yang dipakai di profil pengguna dan rekap.

## Role & Permission (Super Admin)

Atur role mana yang boleh membuka Laporan & Ekspor, Audit Log, Kelola Pengumuman, dan **Kelola Panduan**.

## Pengaturan (Super Admin)

- Identitas institusi, logo, dan penanda tangan dokumen.
- Notifikasi email dan hari pengingat tenggat.
- **Integrasi Data Riset**: kewajiban identitas peneliti, Portal Riset publik, OpenAlex, dan kredensial **SISTER**.
MD,
            ],
            [
                'slug' => 'mengelola-panduan',
                'category' => 'administrasi',
                'title' => 'Menulis dan mengelola Panduan Penggunaan',
                'summary' => 'Cara menambah artikel panduan, memakai format Markdown, dan menentukan sasaran.',
                'audience' => $admins,
                'body' => <<<'MD'
Buka **Laporan & Informasi → Kelola Panduan**, lalu klik **Tulis Panduan**.

- **Kategori** dan **urutan** menentukan letak artikel di halaman Panduan.
- **Sasaran**: pilih role yang boleh melihat artikel; kosongkan untuk semua pengguna.
- Simpan sebagai **draf** bila belum siap diterbitkan.
- Gunakan tab **Pratinjau** untuk melihat hasil tampilan.

## Format Markdown

| Tulis | Hasil |
|---|---|
| `## Judul bagian` | Subjudul |
| `**teks**` | **tebal** |
| `1. langkah` | daftar bernomor |
| `- poin` | daftar poin |
| `[teks](https://…)` | tautan |
| `> catatan` | kotak catatan |

HTML mentah tidak diizinkan demi keamanan.
MD,
            ],
            [
                'slug' => 'faq-tidak-bisa-mengajukan',
                'category' => 'faq',
                'title' => 'Mengapa proposal saya belum bisa diajukan?',
                'summary' => 'Penyebab umum tombol Ajukan belum aktif.',
                'audience' => $lecturers,
                'body' => <<<'MD'
Periksa langkah yang bertanda belum lengkap di halaman ubah proposal. Penyebab yang paling sering:

- **Identitas peneliti** di Profil Riset belum lengkap (ORCID, SINTA, Scopus/"belum memiliki", Google Scholar).
- Masih ada **anggota** yang belum menyetujui undangan atau yang menolak.
- Bagian **substansi** belum memenuhi panjang minimal.
- **Total RAB** melebihi pagu skema.
- **TKT awal** atau **dokumen wajib** belum dilengkapi.
- **Jadwal pengajuan** sudah ditutup.
MD,
            ],
            [
                'slug' => 'faq-data-sinkronisasi',
                'category' => 'faq',
                'title' => 'Publikasi saya tidak muncul saat sinkronisasi',
                'summary' => 'Hal yang perlu dicek bila hasil sinkronisasi kosong atau kurang lengkap.',
                'audience' => null,
                'body' => <<<'MD'
- Pastikan **ORCID** di Profil Riset benar, dan publikasi Anda sudah tercantum di profil ORCID (bersifat publik).
- OpenAlex hanya menemukan karya yang tertaut ke ORCID Anda; karya tanpa DOI sering tidak terbaca.
- Untuk karya di Google Scholar, unggah **halaman profil Scholar (.html)** atau berkas BibTeX/CSV.
- Karya yang tetap tidak ada dapat ditambahkan lewat **Tambah Manual**.
- Bila muncul pesan *terlalu sering*, tunggu beberapa menit lalu coba lagi.
MD,
            ],
        ];
    }
}
