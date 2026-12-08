# Panduan setup dan alur Metrotech HRM

Panduan perilaku aplikasi setelah pembaruan 8 Desember 2026. Menu dan proses Timesheet mingguan sudah dihentikan. Data historisnya disimpan untuk audit, tetapi tidak lagi menjadi syarat cuti, koreksi absensi, atau Payroll.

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

## 2. Pastikan mode approval yang sedang berlaku

Pengaturan server `HRM_COMPANY_POLICY_ENABLED` menentukan alur cuti dan attendance request. Instalasi pembaruan ini tidak mengubah nilainya.

| Pengaturan | Review pertama | Keputusan akhir | Posisi HR/Admin |
|---|---|---|---|
| `true` — aturan perusahaan | Team Lead yang ditugaskan ke tim | Group Leader yang ditunjuk pada tim | Mengelola setup, jadwal, allowance dan monitoring. Tidak otomatis boleh melewati approver. |
| `false` — alur lama | Team Lead tim atau HR/Admin | Executive | Bisa melakukan review pertama. |

Pada mode baru, tidak ada pengalihan diam-diam ke Executive jika Group Leader kosong. Review pertama dan final harus dilakukan akun berbeda; pengaju/pemilik tidak dapat memberi final approval untuk permintaannya sendiri. Team Leader yang mengajukan cuti pribadi memerlukan Team Leader lain untuk tahap review.

Payroll selalu menggunakan **HR/Admin → Executive → HR/Admin**, terpisah dari pengaturan ini.

## 3. Urutan setup awal oleh HR/Admin

1. **Divisions:** buat Division paling atas, misalnya Infrastructure.
2. **Departments:** pilih Division, lalu buat Department, misalnya Operations.
3. **Positions:** pilih Division → Department, lalu buat jabatan, misalnya Engineer.
4. **Worksites:** isi lokasi, zona waktu dan geofence. Periksa titik peta terhadap lokasi sebenarnya.
5. **Teams:** buat kelompok operasional dan pilih kebijakan Shift atau Mobile. Kebijakan tidak bebas diganti setelah tim digunakan.
6. **Employees:** isi nama, NIK unik, email kerja unik, tanggal mulai bekerja, Position dan Team aktif.
7. **User Access:** buat/hubungkan akun employee. Pilih role sesuai tugas; jangan memberikan Executive hanya karena seseorang menjadi Group Leader.
8. **Reviewer:** tugaskan Team Lead melalui User Access. Pada mode baru, pilih Group Leader pada Teams → Edit. Sediakan Team Lead pengganti untuk pengajuan pribadi Team Lead utama.
9. **Shift Roster:** siapkan template jam kerja. **Schedule:** tempatkan shift, OFF atau ONCALL pada tanggal masing-masing employee.
10. **Leave:** periksa allowance dan saldo awal. Jangan memasukkan kembali hari yang sudah tercatat sebagai cuti pada aplikasi.
11. **Uji satu siklus:** employee mengajukan, reviewer meninjau, final approver memutuskan, employee mengecek hasil. Setelah itu uji Payroll secara terpisah.

### Organisasi lama setelah upgrade

Migration Update-3.8 membalik struktur menjadi **Division → Department → Position** tanpa mengganti ID Position maupun Employee. Department lama dengan beberapa Division dibagi menjadi unit Department terpisah pada setiap Division, dengan penamaan migration yang dapat ditinjau HR. Division lama bernama General menggunakan nama Department sebelumnya agar tidak muncul sebagai General tanpa konteks. Periksa kembali hasil mapping setelah deployment.

Tombol Delete tersedia untuk data organisasi yang belum dipakai. Division yang masih memiliki Department/Position, Department yang masih memiliki Position, dan Position yang masih digunakan employee tidak dapat dihapus. Pindahkan keterkaitan terlebih dahulu atau nonaktifkan datanya. Penghapusan yang diizinkan masuk audit log.

## 4. Siapa melakukan apa?

| Pengguna | Tindakan sehari-hari | Batas penting |
|---|---|---|
| Employee | Melihat jadwal, Clock In/Out, mengajukan cuti, mengajukan attendance request, melihat status dan payslip sendiri | Tidak menyetujui permintaan sendiri atau melihat data tim lain |
| Team Lead | Review permintaan anggota tim, memverifikasi interval kerja OFF/ONCALL, melihat tim yang ditugaskan | Tidak otomatis menangani semua tim; pengajuan pribadinya perlu reviewer lain |
| Group Leader | Final approval cuti dan attendance request tim yang ditugaskan setelah review | Harus berbeda dari reviewer dan pengaju/pemilik; tidak otomatis memperoleh akses Payroll |
| HR/Admin | Setup organisasi/employee/akses/jadwal/allowance, pemantauan, menyiapkan dan menindaklanjuti Payroll | Pada mode baru, role HR saja tidak menggantikan TL/GL |
| Executive | Meninjau laporan dan menyetujui atau mengembalikan Payroll | Tidak perlu employee profile untuk pekerjaan manajemen. Pada mode baru menangani cuti/attendance hanya jika ditugaskan sebagai GL |

**My Tasks** dan badge **Task Review** menghitung tindakan yang memang dapat dilakukan akun tersebut. Angka nol tidak berarti tidak ada pengajuan di seluruh perusahaan: pengajuan mungkin sedang menunggu role lain. Employee biasa dapat memantau pengajuan sendiri di Leave atau Attendance requests; tidak ada kewajiban submit Timesheet lagi.

## 5. Absensi normal

1. HR menyiapkan employee, tim dan jadwal aktif terlebih dahulu.
2. Employee membuka halaman attendance melalui HTTPS, mengizinkan kamera dan lokasi, lalu memilih shift yang tersedia.
3. Employee mengambil foto dan lokasi terbaru untuk Clock In.
4. Setelah bekerja, employee melakukan Clock Out dan mencatat unpaid break sesuai kolom yang tersedia.
5. HR/TL melihat hasil pada Attendance Records. Tidak ada submit mingguan setelah langkah ini.

Foto adalah evidence, **belum face recognition**. Mobile tetap memerlukan evidence lokasi/foto, tetapi tidak memakai radius worksite seperti Shift. Pada mode aturan perusahaan, batas keterlambatan dan lokasi mengikuti kebijakan yang tampil pada aplikasi.

Jadwal kosong, employee/tim tidak aktif, sesi sebelumnya masih terbuka, izin kamera ditolak, lokasi tidak memenuhi aturan, atau waktu punch di luar jendela dapat menolak tindakan. Baca pesan pada form; jangan mengulangi klik tanpa memeriksa penyebab.

## 6. Jika ada masalah absensi

Buka **Attendance requests → New request**. Pilih jenis yang sesuai, tanggal roster, alasan dan lampiran bila diperlukan.

| Jenis request | Kapan dipilih | Setelah disetujui |
|---|---|---|
| Attendance time correction | Record sudah memiliki Clock In dan Clock Out, tetapi jam aktual perlu dikoreksi | Effective minutes dan break disesuaikan. Waktu punch, foto dan GPS asli tetap tersimpan. |
| Insufficient hours explanation | Status record `insufficient_hours`; employee perlu menjelaskan kekurangan jam | Penjelasan diterima dan dapat diaudit. Jam kerja tidak otomatis ditambah dan status short-hours tidak dipalsukan menjadi valid. |
| Missing Clock Out | Ada Clock In dan sesi masih terbuka | Waktu akhir yang dilaporkan dan break menghasilkan effective minutes; tidak dibuat foto/GPS/punch Clock Out palsu. |
| GPS / camera incident | Bukti gagal diambil atau ada masalah perangkat | Insiden dan keputusan dicatat. Tidak otomatis membuat attendance atau jam kerja baru. |
| Late Clock In unlock | Mode aturan baru, shift aktif sudah melewati batas telat, belum Clock In | Setelah final approval, employee masih harus melakukan Clock In dengan foto/GPS baru dalam jendela waktu yang tersedia. Jam tidak dibalik ke masa lalu. |
| Rest-day work / On-call | Bekerja pada hari OFF / ONCALL | Setelah approval, employee mencatat interval kerja aktual; TL memverifikasinya. Standby saja tidak menghasilkan jam kerja. |

Alur mode baru: **Pending → Team Lead review → Reviewed → Group Leader approve → Approved**. Reviewer dapat Reject dengan alasan. Akun final tidak dapat langsung approve status Pending.

HR/TL dapat meminta rest-day work untuk anggota tim sesuai hak akses. Koreksi jam, penjelasan dan insiden pribadi diajukan employee pemiliknya sendiri.

### Kondisi yang perlu diperhatikan

- Form koreksi meminta kedua waktu aktual dan unpaid break; gunakan zona waktu worksite. Checkout yang dilaporkan tidak boleh di masa depan.
- Request dengan jenis/tanggal yang sama tidak dapat diduplikasi selama masih Pending, Reviewed atau Approved.
- Jika record absensi berubah setelah request dibuat, final approval koreksi ditolak agar tidak menimpa perubahan baru. Reject permintaan lama, periksa record, lalu ajukan koreksi yang sesuai.
- Jika employee pindah tim atau jadwal dasar berubah, permintaan lama perlu ditangani terlebih dahulu; approver tidak boleh menerapkan data yang sudah tidak sesuai.
- **Jika sama sekali tidak ada Clock In**, GPS/camera incident hanya mencatat insiden. Rilis ini belum menyediakan penciptaan record jam kerja manual tanpa punch. HR harus merekonsiliasinya; jangan menganggap approval insiden otomatis menambahkan jam.
- Kerja OFF/ONCALL biasa perlu approval sebelum mulai. Emergency harus dijelaskan, bukan dipakai untuk melewati aturan tanpa dasar.

## 7. Pengajuan cuti

1. Employee membuka **Leave → Request Leave**; HR juga dapat membuat permintaan untuk employee.
2. Pilih leave type. Kolom berikutnya menyesuaikan jenis cuti.
3. Pilih tanggal mulai/akhir dan tulis alasan. Event-based leave meminta tanggal peristiwa yang relevan.
4. **Sick leave:** gunakan Supporting reference → upload file. PDF/JPEG/PNG maksimal 5 MB, disimpan privat. Lampiran masih opsional pada implementasi ini.
5. Periksa ringkasan allowance; Submit memvalidasi ulang di server. Jika ada kesalahan, form dibuka kembali dengan alasan yang harus diperbaiki.
6. TL melakukan review; untuk jenis event tertentu reviewer harus mengonfirmasi dasar dan durasi.
7. Pada mode baru, GL memberi keputusan akhir. Saat approved, shift yang bertabrakan dibatalkan dan snapshot jadwal disimpan.
8. Employee melihat status akhir di Leave. Selama masih Pending/Reviewed, pengajuan belum dianggap final approved.

### Annual leave dan allowance

- Tanggal mulai bekerja diperlukan agar kelayakan dapat dihitung.
- Dalam kedua mode approval, aplikasi menyediakan baseline 12 hari kerja sejak tanggal mulai bekerja, tanpa menunggu 12 bulan, untuk periode Januari–Desember. Saldo yang sudah disetel HR tetap dipertahankan. Pada mode aturan perusahaan, peningkatan menjadi 15 memerlukan reference evaluasi yang diisi HR.
- Pengajuan annual leave baru pada mode ini harus paling lambat 7 hari kalender sebelum mulai.
- Saldo tersedia memperhitungkan cuti approved, saldo awal yang terpakai, dan pengajuan Pending/Reviewed yang sudah mencadangkan hari.
- Roster tanggal yang dipilih harus lengkap: shift, OFF atau ONCALL. Kalender libur nasional tidak otomatis mengubah seluruh roster menjadi OFF.
- Periode allowance lama yang berbeda tidak dikonversi diam-diam. HR harus merekonsiliasi periode/saldo.
- Pengajuan lintas periode allowance perlu dipecah. Carryover tetap mengikuti pengaturan aplikasi; tidak ada lagi syarat otorisasi untuk penggunaan annual leave dalam 12 bulan pertama.
- Sick leave tidak diperlakukan sebagai kuota tahunan 12 hari. Durasi kasus dikonfirmasi saat review. Jenis cuti peristiwa menggunakan allowance per peristiwa; jangan mengganti tanggal peristiwa untuk menghindari limit.

### Membatalkan cuti

Pending/Reviewed dapat ditarik dengan alasan oleh pemilik atau HR sesuai akses. Pada mode baru, cuti yang sudah Approved perlu **permintaan pembatalan dan review terpisah**. Cuti tetap berlaku sampai pembatalan disetujui. Pembatalan approved hanya dapat dilakukan sebelum cuti dimulai dan bila shift asal dapat dipulihkan tanpa bentrok.

Jika attendance sudah ada pada tanggal cuti, final approval tidak boleh menimpa bukti itu dengan cuti. Tangani ketidaksesuaian datanya terlebih dahulu.

## 8. Payroll

1. HR membuat **Draft** untuk employee dan periode, mengisi earning/deduction, lalu memeriksa nilai bersih.
2. HR **Submit**; status **Submitted**, tugas masuk ke Executive.
3. Executive **Approve** atau **Return** dengan alasan. Return mengembalikan ke Draft untuk diperbaiki dan disubmit ulang.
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

1. HR memperlihatkan satu Division → Department → Position, satu employee, satu team dan dua approver berbeda.
2. HR membuat jadwal. Employee menunjukkan Clock In/Out dan Attendance Records.
3. Employee mengajukan satu attendance correction; tunjukkan perpindahan badge TL → GL dan perubahan effective minutes setelah approval.
4. Employee mengajukan Sick leave dengan lampiran, TL review, GL approve. Perlihatkan status dan dampak pada jadwal.
5. Demonstrasikan satu penolakan dengan alasan, lalu jelaskan siapa yang harus memperbaikinya.
6. HR membuat Payroll, Executive approve, HR mengonfirmasi pembayaran simulasi dan memperlihatkan preview payslip. Kirim email hanya ke alamat uji yang memang disepakati.
7. Akhiri dengan dashboard masing-masing role: setiap orang tahu menu awal dan tugas berikutnya.

## 12. Batas hasil pemeriksaan rilis

Pengujian otomatis memakai SQLite dan akun/data sintetis; mencakup batas role, dua mode approval, migrasi organisasi dengan employee lama, upload privat, koreksi tanpa mengubah raw punch, serta interaksi modal pada beberapa ukuran layar. Pemeriksaan ini tidak menggantikan pengujian GPS/kamera di perangkat kantor, gateway email nyata, atau sesi akun pada VM live.

Setelah deployment, lakukan skenario pada bagian 11 dengan akun uji. Jangan menyimpulkan konfigurasi live benar hanya karena container berstatus healthy.
