# Panduan setup dan alur Metrotech HRM

Panduan perilaku aplikasi setelah pembaruan feedback leader approval, Desember 2026. Menu dan proses Timesheet mingguan sudah dihentikan. Data historisnya disimpan untuk audit, tetapi tidak lagi menjadi syarat cuti, koreksi absensi, atau Payroll.

Panduan ini menjelaskan implementasi HRM, bukan penetapan hak ketenagakerjaan baru. Pengaturan perusahaan dan keputusan HR tetap harus diperiksa sebelum digunakan untuk operasional.

## 1. Lima hal yang perlu dibedakan

| Bagian | Artinya | Contoh |
|---|---|---|
| Struktur organisasi | Tempat jabatan employee berada | Operations → Infrastructure → Engineer |
| Employee | Identitas pekerja | Nama, NIK, email, tanggal mulai bekerja, Position |
| User Access | Akun dan wewenang menggunakan HRM | Employee, Team Lead, HR/Admin, Executive |
| Team | Kelompok operasional untuk jadwal dan review | Tim DC A, dengan Team Leader dan Group Leader yang ditunjuk |
| Shift / Schedule | Rencana hari dan jam bekerja | 08:00–17:00, lokasi kantor, atau OFF / ONCALL |

**Position tidak otomatis memberikan hak akses.** Mengisi jabatan Manager tidak otomatis membuat akun Executive atau Group Leader. Team juga tidak otomatis sama dengan Division.

**Group Leader adalah penugasan akun pada Team, bukan application role baru.** Seseorang dapat tetap memiliki role Employee atau HR/Admin dan mendapat tugas final approval untuk tim tertentu.

## 2. Approval langsung oleh leader tim (10 Desember 2026)

Untuk cuti, pembatalan cuti, koreksi jam, penjelasan absensi, perubahan roster, kerja OFF/ONCALL dan Payroll, satu keputusan Team Leader atau Group Leader tim sudah cukup. Khusus **Missing Clock In** dan **Missing Clock Out**, hanya Team Lead aktif yang ditugaskan pada tim tersebut yang dapat mengambil keputusan.

Tidak ada lagi tahap Review → Executive. Salah satu leader yang ditugaskan dapat approve/reject (Payroll: approve/return). Leader lain tidak perlu menyetujui ulang. Pemilik, pengaju dan pembuat Payroll tidak boleh menyetujui request sendiri. Jika leader mengajukan permintaan pribadi, siapkan leader lain. Group Leader tetap berupa penugasan akun di Team, bukan application role baru.

Executive melihat pengajuan sejak masuk sampai hasil akhir melalui **Task → All requests**, termasuk histori. Executive menerima notifikasi tetapi tidak mempunyai hak keputusan, bahkan jika akun Executive dahulu dipilih sebagai Group Leader. HR harus memilih akun non-Executive sebagai GL atau menugaskan Team Lead melalui User Access.

`HRM_COMPANY_POLICY_ENABLED` masih mengatur aturan absensi dan cuti, tetapi tidak mengembalikan approval dua tahap. Payroll yang sudah Submitted sebelum pembaruan memakai tim aktif saat migration. Jika tim tidak tersedia, HR menarik Payroll ke Draft, memperbaiki tim, lalu submit ulang. Pengajuan lama berstatus Reviewed tetap dapat diputuskan oleh TL/GL.

## 3. Urutan setup awal oleh HR/Admin

1. **Divisions:** buat Division paling atas, misalnya Infrastructure.
2. **Departments:** pilih Division, lalu buat Department, misalnya Operations.
3. **Positions:** pilih Division → Department, lalu buat jabatan, misalnya Engineer.
4. **Worksites:** isi lokasi, zona waktu dan geofence. Periksa titik peta terhadap lokasi sebenarnya.
5. **Teams:** buat kelompok operasional dan pilih kebijakan Shift atau Mobile. Kebijakan tidak bebas diganti setelah tim digunakan.
6. **Employees:** isi nama, NIK unik, email kerja unik, tanggal mulai bekerja, Position dan Team aktif.
7. **User Access:** employee aktif baru otomatis dibuatkan akun Employee yang belum aktif, link sekali pakai, dan email aktivasi. Employee menentukan password sendiri melalui email. Atur role/penugasan setelahnya sesuai tugas.
8. **Reviewer:** tugaskan Team Lead melalui User Access. Pilih Group Leader non-Executive pada Teams → Edit. Sediakan Team Lead pengganti untuk pengajuan pribadi Team Lead utama.
9. **Shift Roster:** siapkan template jam kerja. **Schedule:** tempatkan shift, OFF atau ONCALL pada tanggal masing-masing employee.
10. **Leave:** periksa allowance dan saldo awal. Jangan memasukkan kembali hari yang sudah tercatat sebagai cuti pada aplikasi.
11. **Uji satu siklus:** employee mengajukan, TL atau GL memutuskan langsung, employee mengecek hasil. Setelah itu uji Payroll secara terpisah.

### Organisasi lama setelah upgrade

Migration Update-3.8 membalik struktur menjadi **Division → Department → Position** tanpa mengganti ID Position maupun Employee. Department lama dengan beberapa Division dibagi menjadi unit Department terpisah pada setiap Division, dengan penamaan migration yang dapat ditinjau HR. Division lama bernama General menggunakan nama Department sebelumnya agar tidak muncul sebagai General tanpa konteks. Periksa kembali hasil mapping setelah deployment.

Tombol Delete tersedia untuk data organisasi yang belum dipakai. Division yang masih memiliki Department/Position, Department yang masih memiliki Position, dan Position yang masih digunakan employee tidak dapat dihapus. Pindahkan keterkaitan terlebih dahulu atau nonaktifkan datanya. Penghapusan yang diizinkan masuk audit log.

## 4. Siapa melakukan apa?

| Pengguna | Tugas | Batas |
|---|---|---|
| Employee | Melihat jadwal, absen, request cuti/absensi, payslip sendiri | Tidak memutuskan request sendiri |
| Team Lead | Menyetujui/menolak request dan Payroll tim yang ditugaskan | Tidak melihat Payroll tim lain; bukan hanya berdasarkan nama jabatan |
| Group Leader | Alternatif approver final untuk tim yang dipilih, kecuali Missing Clock In dan Missing Clock Out | Satu tahap, bukan tahap lanjutan TL |
| HR/Admin | Setup, jadwal, allowance, request untuk employee, backup cuti, menyiapkan Payroll dan konfirmasi pembayaran/pengiriman | HR bukan approver otomatis; jika juga GL tetap tidak boleh approve pengajuan sendiri |
| Executive | Monitoring seluruh pengajuan dan hasil, menerima notifikasi | View only; tidak approve/reject/return atau mengubah request |

**Pending Task / My Tasks** hanya menghitung tindakan yang bisa dilakukan akun tersebut. Executive memakai **All requests** untuk monitoring; nol pending task tidak berarti tidak ada pengajuan. HR melihat permintaan backup melalui email dan bagian Team coverage pada detail cuti.

## 5. Absensi normal

1. HR menyiapkan employee, tim dan jadwal aktif terlebih dahulu.
2. Employee membuka halaman attendance melalui HTTPS, mengizinkan kamera dan lokasi, lalu memilih shift yang tersedia.
3. Employee mengambil foto dan lokasi terbaru untuk Clock In.
4. Setelah bekerja, employee melakukan Clock Out dan mencatat unpaid break sesuai kolom yang tersedia.
5. HR/TL melihat hasil pada Attendance Records. Tidak ada submit mingguan setelah langkah ini.

Selfie tetap menjadi bukti default. Pilot satu akun dijelaskan di [panduan pilot](FACE_PILOT.md). Mobile tetap memerlukan evidence lokasi/foto, tetapi tidak memakai radius worksite seperti Shift. Pada mode aturan perusahaan, batas keterlambatan dan lokasi mengikuti kebijakan yang tampil pada aplikasi.

Jadwal kosong, employee/tim tidak aktif, sesi sebelumnya masih terbuka, izin kamera ditolak, lokasi tidak memenuhi aturan, atau waktu punch di luar jendela dapat menolak tindakan. Baca pesan pada form; jangan mengulangi klik tanpa memeriksa penyebab.

### Kapan Clock In dan Clock Out tersedia?

Aplikasi menggunakan waktu server dan zona waktu pada jadwal. Clock In dibuka 60 menit sebelum shift dan ditutup 120 menit setelah shift berakhir. Jika halaman sudah terbuka sebelum waktu mulai absensi, muat ulang **My Attendance**.

Berikut contoh untuk shift 16.00–00.00 WIB.

| Waktu WIB | Hasil pemeriksaan waktu |
|---|---|
| 14.59.59 | Clock In belum tersedia. |
| 15.00.00 | Clock In mulai tersedia. |
| 16.15.00 | Belum perlu izin telat. |
| Mulai 16.15.01 | Untuk shift MS dengan `HRM_COMPANY_POLICY_ENABLED=true`, ajukan **Late Clock In unlock**. Setelah disetujui, lakukan Clock In dengan foto dan lokasi baru. |
| Lewat 02.00 hari berikutnya | Batas akhir Clock In sudah terlewati, termasuk untuk izin telat yang sudah disetujui. |

Clock Out langsung tersedia sampai delapan jam setelah akhir shift. Bila ada sesi lama berstatus terbuka, selesaikan sesi tersebut sebelum Clock In berikutnya. Jika batas Clock Out sudah lewat, gunakan **Request Clock Out** untuk mengajukan **Missing Clock Out** dan tunggu persetujuan Team Lead. Pengajuan yang masih pending belum menutup sesi.

Jika employee pindah dari MS ke Mobile saat masih ada sesi terbuka, pilih **Request Clock Out** pada sesi lama di **My Attendance**. Tautan Clock Out lama juga membuka permintaan ini. Isi jam pulang sebenarnya sesuai zona waktu shift awal dan menit istirahat tanpa upah. Tanggal roster tetap tanggal mulai shift, termasuk ketika jam pulang melewati tengah malam. Team Lead aktif pada tim shift awal yang memutuskan. Jika tidak ada Team Lead yang memenuhi syarat, hubungi HR. Setelah disetujui, status sesi menjadi `corrected` dan employee dapat Clock In untuk jadwal aktif berikutnya. Pindah tim tidak mengubah aturan lokasi atau bukti punch lama.

## 6. Jika ada masalah absensi

Buka **Attendance requests → New request**. Pilih jenis yang sesuai, tanggal roster, alasan dan lampiran bila diperlukan.

| Jenis request | Kapan dipilih | Setelah disetujui |
|---|---|---|
| Attendance time correction | Record sudah memiliki Clock In dan Clock Out, tetapi jam aktual perlu dikoreksi | Effective minutes dan break disesuaikan. Waktu punch, foto dan GPS asli tetap tersimpan. |
| Insufficient hours explanation | Status record `insufficient_hours`; employee perlu menjelaskan kekurangan jam | Penjelasan diterima dan dapat diaudit. Jam kerja tidak otomatis ditambah dan status short-hours tidak dipalsukan menjadi valid. |
| Missing Clock In | Jendela Clock In sudah ditutup dan belum ada sesi untuk shift tersebut | Masukkan jam masuk, jam pulang, istirahat tanpa upah dan alasan. Persetujuan membuat sesi manual tertutup berstatus corrected tanpa punch perangkat, GPS atau foto. |
| Missing Clock Out | Ada Clock In dan sesi masih terbuka | Waktu akhir yang dilaporkan dan break menghasilkan effective minutes; tidak dibuat foto/GPS/punch Clock Out palsu. |
| GPS / camera incident | Bukti gagal diambil atau ada masalah perangkat | Insiden dan keputusan dicatat. Tidak otomatis membuat attendance atau jam kerja baru. |
| Late Clock In unlock | Mode aturan baru, shift aktif sudah melewati batas telat, belum Clock In | Setelah final approval, employee masih harus melakukan Clock In dengan foto/GPS baru dalam jendela waktu yang tersedia. Jam tidak dibalik ke masa lalu. |
| Rest-day work / On-call | Bekerja pada hari OFF / ONCALL | Setelah approval, employee mencatat interval kerja aktual; TL memverifikasinya. Standby saja tidak menghasilkan jam kerja. |

Untuk **Missing Clock In** dan **Missing Clock Out**, Team Lead aktif dari tim shift asal mengambil keputusan. Untuk pengajuan lain, TL atau GL dapat menyetujui atau menolak dengan alasan. HR dapat mengajukan atas nama employee. Data punch asli tetap tersimpan.

HR/TL dapat meminta rest-day work untuk anggota tim sesuai hak akses. Koreksi jam, penjelasan dan insiden dapat diajukan employee pemilik atau HR/Admin.

### Kondisi yang perlu diperhatikan

- Form koreksi meminta kedua waktu aktual dan unpaid break; gunakan zona waktu worksite. Checkout yang dilaporkan tidak boleh di masa depan.
- Request dengan jenis/tanggal yang sama tidak dapat diduplikasi selama masih Pending, Reviewed atau Approved.
- Jika record absensi berubah setelah request dibuat, final approval koreksi ditolak agar tidak menimpa perubahan baru. Reject permintaan lama, periksa record, lalu ajukan koreksi yang sesuai.
- Jika employee pindah tim atau jadwal dasar berubah, permintaan lama perlu ditangani terlebih dahulu; approver tidak boleh menerapkan data yang sudah tidak sesuai.
- Jika sama sekali tidak ada Clock In, pilih **My Attendance → Request Clock In** setelah jendela Clock In berakhir (dua jam setelah akhir shift). Alternatifnya pilih **My Tasks → Attendance Request → New request → Missing Clock In**. Gunakan tanggal mulai shift sebagai Roster date dan isi tanggal pulang yang sebenarnya, termasuk bila sudah berganti hari. Lampiran opsional. Pengajuan GPS/camera incident sendiri tidak menambahkan jam kerja.
- Perubahan tim dari Edit Employee menyelaraskan shift yang memenuhi syarat. Untuk perpindahan lama pilih Sync team pada Schedule. Periksa approval. Jika jam, zona waktu atau worksite tujuan perlu ditentukan, HR memilih ulang shift secara manual. Untuk Mobile kosongkan worksite. Selesaikan persetujuan jadwal bila diwajibkan dan pastikan tim di My Attendance sudah sesuai.
- Kerja OFF/ONCALL biasa perlu approval sebelum mulai. Emergency harus dijelaskan, bukan dipakai untuk melewati aturan tanpa dasar.

## 7. Pengajuan cuti

1. Employee membuka **Leave → Request Leave**; HR juga dapat membuat permintaan untuk employee.
2. Pilih leave type. Kolom berikutnya menyesuaikan jenis cuti.
3. Pilih tanggal mulai/akhir dan tulis alasan. Event-based leave meminta tanggal peristiwa yang relevan.
4. **Sick leave:** gunakan Supporting reference → upload file. PDF/JPEG/PNG maksimal 5 MB, disimpan privat. Lampiran masih opsional pada implementasi ini.
5. Periksa ringkasan allowance; Submit memvalidasi ulang di server. Jika ada kesalahan, form dibuka kembali dengan alasan yang harus diperbaiki.
6. TL atau GL memeriksa dan mengonfirmasi dasar/durasi untuk cuti yang membutuhkan verifikasi.
7. Salah satu leader memberi keputusan akhir. Saat approved, shift yang bertabrakan dibatalkan dan snapshot jadwal disimpan.
8. Employee melihat status akhir di Leave. Selama masih Pending/Reviewed, pengajuan belum dianggap final approved.

### Annual leave dan allowance

- Tanggal mulai bekerja diperlukan agar kelayakan dapat dihitung.
- Saldo standar 12 hari kerja diperbarui tiap 1 Januari tanpa prorata masa kerja. Jika HR hanya memiliki tahun masuk, gunakan Joining year. Sistem membatasi pengajuan ke tahun masuk dan setelahnya tanpa menyimpan tanggal fiktif. Jika tersedia, tanggal mulai kerja lengkap menjadi batas awal. Saldo yang sudah disetel HR tetap dipertahankan. Pada mode aturan perusahaan, peningkatan menjadi 15 memerlukan reference evaluasi yang diisi HR.
- Pengajuan annual leave baru pada mode ini harus paling lambat 7 hari kalender sebelum mulai.
- Saldo tersedia memperhitungkan cuti approved, saldo awal yang terpakai, dan pengajuan Pending/Reviewed yang sudah mencadangkan hari.
- Roster tanggal yang dipilih harus lengkap: shift, OFF atau ONCALL. Kalender libur nasional tidak otomatis mengubah seluruh roster menjadi OFF.
- Periode allowance lama yang berbeda tidak dikonversi diam-diam. HR harus merekonsiliasi periode/saldo.
- Pengajuan lintas periode allowance perlu dipecah. Carryover tetap mengikuti pengaturan aplikasi; tidak ada lagi syarat otorisasi untuk penggunaan annual leave dalam 12 bulan pertama.
- Sick leave tidak diperlakukan sebagai kuota tahunan 12 hari. Durasi kasus dikonfirmasi saat final approval. Jenis cuti peristiwa menggunakan allowance per peristiwa; jangan mengganti tanggal peristiwa untuk menghindari limit.

### Membatalkan cuti

Pending/Reviewed dapat ditarik dengan alasan oleh pemilik atau HR sesuai akses. Cuti yang sudah Approved perlu **permintaan pembatalan dan keputusan leader tersendiri**. Cuti tetap berlaku sampai pembatalan disetujui. Pembatalan approved hanya dapat dilakukan sebelum cuti dimulai dan bila shift asal dapat dipulihkan tanpa bentrok.

Jika attendance sudah ada pada tanggal cuti, final approval tidak boleh menimpa bukti itu dengan cuti. Tangani ketidaksesuaian datanya terlebih dahulu.

## 8. Payroll

1. HR membuat **Draft** untuk employee dan periode, mengisi earning/deduction, lalu memeriksa nilai bersih.
2. HR **Submit**; status **Submitted**, tugas masuk ke TL/GL tim.
3. TL atau GL **Approve** atau **Return** dengan alasan. Return mengembalikan ke Draft untuk diperbaiki dan disubmit ulang.
4. Setelah Approved, tugas kembali ke HR untuk **Confirm payment**. HRM tidak melakukan transfer bank. Konfirmasi ini harus mengikuti pembayaran yang benar-benar dilakukan.
5. Status menjadi **Paid**, payslip dapat dikirim HR melalui email individual atau batch sesuai fitur yang tersedia.
6. Employee melihat payslip sendiri. Email membawa PDF dan informasi password sesuai template yang sudah ada.

Payroll tidak menunggu Timesheet. Koreksi absensi, short-hours atau insiden tidak otomatis menghitung gaji/potongan. HR memeriksa laporan dan memasukkan komponen Payroll sesuai keputusan yang berlaku.

Status delivery `uncertain` perlu diperiksa sebelum retry agar penerima tidak mendapat email berulang. Email yang masuk antrean belum sama dengan email diterima; worker dan gateway harus berjalan.

## 9. Kalender dan dashboard

- Grafik attendance adalah bar chart dengan pilihan rentang tanggal/custom range. Grafik adalah ringkasan record, bukan keputusan approval.
- Bulan kalender dan periode grafik dapat berbeda; periksa keduanya saat membandingkan data.
- Notes kalender bersifat pribadi. Menghubungkan Google menggunakan akun masing-masing; bukan otomatis login bersama untuk seluruh perusahaan.
- Sinkron dua arah berlaku untuk notes pada kalender integrasi HRM. Agenda kantor yang dibaca tidak berarti HRM boleh mengedit seluruh agenda kantor.
- Event libur nasional atau agenda Google tidak menggantikan kewajiban HR menyiapkan roster.
- Pada layar kecil, panel/detail dapat discroll. Kontrol tanggal, tombol dan pilihan dropdown dijaga agar tidak mengubah ukuran panel secara mendadak.

## 10. Jika tombol atau pengajuan terasa tidak merespons

| Gejala | Cek dan tindakan |
|---|---|
| Modal tidak terbuka | Refresh halaman setelah deployment; pastikan file JavaScript terbaru dapat dimuat. Bandingkan file domain dengan container jika UI tetap versi lama. |
| Form tidak terkirim | Periksa field wajib, tanggal, dan pesan validasi. Field tambahan hanya wajib untuk jenis request yang sesuai. |
| Checking entitlement lama | Preview memiliki batas waktu. Jika gagal, pesan muncul dan Submit dapat memvalidasi ulang di server. |
| Set allowance gagal memuat saldo | Tutup/buka dan muat ulang. Penyimpanan tetap diblokir sampai saldo lama berhasil dimuat agar tidak tertimpa. |
| Saving / Still waiting | Periksa koneksi atau respons server; cek daftar pengajuan sebelum mengirim ulang. |
| Tidak ada tombol New request | Periksa employee profile aktif dan team aktif; Executive tidak memiliki self-service employee. |
| Request ada tetapi badge approver kosong | Periksa status sekarang, role, Team Lead assignment, Group Leader assignment, mode approval dan larangan menyetujui diri sendiri. |
| Annual leave ditolak | Baca alasan: tanggal mulai kerja, saldo, roster belum lengkap, lead time, bentrok, atau periode allowance. |
| File ditolak | Gunakan PDF/JPEG/PNG maksimal 5 MB; file pribadi hanya dapat diunduh pengguna yang berwenang. |
| Delete organisasi ditolak | Data masih digunakan. Pindahkan relasi atau nonaktifkan; jangan menghapus database secara manual. |
| UI live berbeda dari hasil deploy | Pastikan deployment berada di VM yang benar-benar dipakai reverse proxy domain. Riwayat proyek memiliki dua VM dev berbeda. |

## 11. Skenario induction yang disarankan

Gunakan data uji terpisah dan nonaktifkan pengiriman email nyata selama simulasi.

1. HR memperlihatkan satu Division → Department → Position, satu employee, satu team dan satu atau dua leader yang ditugaskan.
2. HR membuat jadwal. Employee menunjukkan Clock In/Out dan Attendance Records.
3. Employee mengajukan satu attendance correction; tunjukkan badge TL/GL yang selesai setelah satu keputusan dan perubahan effective minutes setelah approval.
4. Employee mengajukan Sick leave dengan lampiran, TL atau GL approve. Perlihatkan status dan dampak pada jadwal.
5. Demonstrasikan satu penolakan dengan alasan, lalu jelaskan siapa yang harus memperbaikinya.
6. HR membuat Payroll, TL atau GL approve, HR mengonfirmasi pembayaran simulasi dan memperlihatkan preview payslip. Kirim email hanya ke alamat uji yang memang disepakati.
7. Akhiri dengan dashboard masing-masing role: setiap orang tahu menu awal dan tugas berikutnya.

## 12. Batas hasil pemeriksaan rilis

Pengujian otomatis memakai SQLite dan akun/data sintetis; mencakup batas role, approval langsung dan batas akses Executive, migrasi organisasi dengan employee lama, upload privat, koreksi tanpa mengubah raw punch, serta interaksi modal pada beberapa ukuran layar. Pemeriksaan ini tidak menggantikan pengujian GPS/kamera di perangkat kantor, gateway email nyata, atau sesi akun pada VM live.

Setelah deployment, lakukan skenario pada bagian 11 dengan akun uji. Jangan menyimpulkan konfigurasi live benar hanya karena container berstatus healthy.

## 13. Backup cuti saat jadwal akan kosong

1. Buka detail cuti → **Team coverage**. Sistem memeriksa tanggal shift yang akan hilang, anggota tim aktif, roster kerja/ONCALL, dan cuti Pending/Reviewed/Approved anggota lain.
2. Jika masih ada minimal satu rekan tim yang dijadwalkan atau standby pada tanggal itu, backup tambahan tidak diwajibkan. Hari tanpa kebutuhan shift tidak menambah kewajiban backup.
3. Jika kosong, HR memilih rekan satu tim melalui **Nominate backup** untuk setiap tanggal terdampak. Tidak boleh memilih diri pemohon, employee nonaktif, employee cuti atau yang sudah dinominasikan untuk backup lain pada tanggal sama.
4. Nominasi belum mengubah roster. TL/GL memeriksa lalu approve; dalam transaksi yang sama sistem membatalkan shift pemohon dan menambahkan ONCALL bagi backup.
5. Ketersediaan diperiksa lagi saat approval. Jika backup ikut cuti atau roster berubah, approval ditolak dan HR harus memilih ulang. Reject/withdraw sebelum approval tidak mengubah roster backup.
6. Pembatalan cuti yang sudah approved memulihkan shift asal jika tidak bentrok. Standby backup tidak otomatis dihapus; HR meninjau kebutuhan roster tersisa.

Cakupan ini adalah **minimal satu orang per tim per tanggal**, bukan per jam/lokasi/keahlian. HR tetap memeriksa kebutuhan teknis, overlap jam, dan kapasitas operasional. Standby tidak otomatis menjadi jam kerja atau pembayaran lembur. Nominasi tidak dapat dibuat mundur ke tanggal lampau.

## 14. Aktivasi dan notifikasi

- Employee aktif baru: profile + akun tidak aktif + invitation + antrean dibuat atomik. Email diproses worker queue `notifications`, sehingga form tidak menunggu gateway.
- Link berlaku 24 jam, satu kali pakai; employee menentukan password sendiri. Link lama tidak berlaku setelah HR mengirim pengganti.
- Lihat User Access → Activation email: `queued`, `sending`, `sent`, `uncertain`, `configuration required`, atau `skipped`. Sent berarti transport menerima pesan, bukan jaminan masuk inbox.
- Jika uncertain/sending terlalu lama, cek inbox sebelum kirim pengganti. Alamat berubah, profil nonaktif, token kedaluwarsa/terganti tidak dikirim oleh job lama.
- Sistem tidak otomatis mengirim massal ke akun lama saat migration. HR dapat memakai Send New Activation Email untuk akun lama yang belum aktif.
- Email permintaan dikirim ke leader tim; Executive menerima pemberitahuan monitoring. Keputusan diteruskan ke employee dan HR yang relevan. Notifikasi yang berdekatan digabung; penerima diperiksa ulang ketika worker mengirim.
- Konfigurasi `WORKFLOW_EMAIL_ENABLED=true` mengaktifkan notifikasi request. Aktivasi akun memakai mailer gateway/SMTP yang sama dan tidak memerlukan flag Payroll. Tidak ada perubahan pada Apps Script EMS.

## Impor profil tanpa aktivasi (HR)

Masukkan tabel dari stdin ke `php artisan hrm:import-employees`. Format TSV atau Markdown dengan 10 kolom: nomor urut, ID karyawan, nama, jabatan, nomor KTP, tahun masuk, telepon, kontak darurat (nama atau relasi - nomor), email kerja, wilayah. Pertahankan angka sebagai teks agar nol di depan dan 16 digit KTP utuh.

- Gunakan satu opsi `--map='Jabatan sumber=Divisi|Departemen|Posisi|Tim'` per jabatan. Biarkan bagian tim kosong setelah pemisah terakhir jika belum ada tim. Opsi `--create-positions` mengizinkan pembuatan posisi yang belum ada dalam departemen yang aktif.
- `--expect=N` memeriksa jumlah baris. Tanpa `--apply` seluruh transaksi dibatalkan setelah validasi. Dengan `--apply` profil yang identik dilewati, konflik membatalkan seluruh batch. Periksa jumlah di hasil akhir.
- Hanya HR/Admin yang dapat mengedit detail. Nomor KTP ditampilkan tersamar, kosongkan untuk mempertahankan atau gunakan opsi hapus. KTP dan kontak terenkripsi dengan kunci aplikasi. Sertakan kunci dalam rencana pemulihan terpisah dari cadangan basis data.
- Mengedit profil hasil impor tidak mengirim undangan. Setelah data dan peran diperiksa, buka **User Access** untuk membuat akun dan mengirim tautan. Jabatan tidak menentukan peran aplikasi. Penambahan employee aktif langsung dari web tetap mengantrekan email.
