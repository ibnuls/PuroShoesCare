# PURO Shoes Care — Dokumentasi Rekayasa Perangkat Lunak (Branch `rpl`)

Sistem Informasi Manajemen Operasional dan Layanan Perawatan Sepatu berbasis web yang dibangun menggunakan **Laravel 12**, **Livewire**, **PHP 8.5**, dan **PostgreSQL**. Pengembangan proyek ini menerapkan metodologi **Agile & Scrum** serta arsitektur **Aspect-Oriented Programming (AOP)** untuk memisahkan *cross-cutting concerns* dari logika bisnis inti.

---

## 1. Profil Proyek

* **Nama Aplikasi:** PURO Shoes Care Operations Center
* **Mata Kuliah:** Rekayasa Perangkat Lunak (RPL)
* **Pengembang:** Alvito Septiawan (NPM `50423140` — Teknik Informatika, Universitas Gunadarma)
* **Repository GitHub:** `ibnuls/PuroShoesCare`
  * Branch `rpl` — Implementasi arsitektur *Aspect-Oriented Programming* (AOP)
  * Branch `main` — *Baseline* aplikasi konvensional (Non-AOP)
* **Tech Stack:** Laravel 12, Livewire, PHP 8.5.13, PostgreSQL, Tailwind CSS, Vite

---

## 2. Metodologi Pengembangan: Agile & Scrum

Pengembangan **PURO Shoes Care** menggunakan kerangka kerja **Agile (Scrum)** agar kebutuhan operasional toko dapat dibangun, diuji, dan dievaluasi secara bertahap.

* **Product Backlog**
  Menghimpun seluruh kebutuhan fungsional dan non-fungsional berdasarkan prioritas bisnis, meliputi pemesanan *online* dan *offline* cabang, penawaran harga (*quotation*), verifikasi pembayaran tunai/QRIS, penugasan teknisi, proses *treatment*, *quality control* (QC), pengantaran kurir, serta pencatatan *audit trail* permanen.
* **Sprint Planning & Sprint Backlog**
  Memecah item prioritas dari *Product Backlog* ke dalam iterasi sprint berdurasi pendek (*time-boxed*) dengan kriteria selesai (*Definition of Done*) berupa fitur yang teruji pada basis data PostgreSQL dan terdokumentasi di GitHub.
* **Daily Scrum & Strategi Branching Git**
  Menjaga sinkronisasi kode dan integrasi fitur secara inkremental melalui pemisahan cabang repository:
  * `main` untuk versi stabil sebelum penerapan AOP.
  * `dev` untuk integrasi fitur operasional harian sebelum rilis.
  * `rpl` untuk implementasi, *refactoring*, dan pengujian arsitektur AOP.
* **Sprint Review & Retrospective**
  Mendemonstrasikan alur transaksi *end-to-end* lintas peran (*Customer*, *Admin Cabang*, *Teknisi*, *Quality Control*, *Kurir*, dan *Super Admin*), lalu mengevaluasi struktur kode yang mendorong pemisahan logika lintas-modul menggunakan AOP pada branch `rpl`.

---

## 3. Arsitektur Aspect-Oriented Programming (AOP)

### Latar Belakang Masalah pada Branch `main`
Pada arsitektur konvensional di branch `main`, setiap method transaksi di dalam `App\Services\Workflow` (`bookOffline`, `quote`, `confirmCashPayment`, `reviewPayment`, `treatment`, `qc`, dan `courier`) menangani validasi peran dan pencatatan *audit log* secara manual di dalam badan fungsi bisnis. Pola ini menimbulkan dua kendala pemeliharaan kode:

* **Code Tangling:** Logika bisnis perawatan sepatu bercampur langsung dengan kode infrastruktur keamanan dan pencatatan log.
* **Code Scattering:** Kode pengecekan hak akses dan penyimpanan log ditulis berulang-ulang di berbagai method transaksi.

### Alur Kerja Dynamic Proxy Weaving (Branch `rpl`)
Pada branch `rpl`, kebutuhan lintas-modul (*cross-cutting concerns*) dipisahkan ke folder terisolasi **`app/Aspects/`** menggunakan **PHP 8 Attributes** dan mekanisme pembungkusan kelas otomatis (*dynamic proxy*):

```text
Livewire UI / Controller
         │
         ▼
┌────────────────────────────────────────────────────────────┐
│   App\Aspects\Generated\Workflow_AopProxy (Dynamic Proxy)  │
│                                                            │
│   1. [Before Advice]          RoleGuardAspect              │
│      └─ Validasi atribut #[AuthorizeRole]                  │
│                                                            │
│   2. [Around Advice]          PerformanceMonitorAspect     │
│      └─ Ukur durasi eksekusi #[MonitorPerformance]         │
│                                                            │
│   3. [Target Method]          App\Services\Workflow        │
│      └─ Jalankan logika bisnis inti (bookOffline, qc, dll) │
│                                                            │
│   4. [After-Returning Advice] AuditLogAspect               │
│      └─ Simpan jejak otomatis #[AopAuditLog] ke PostgreSQL │
└────────────────────────────────────────────────────────────┘
```

### Komponen Utama di Direktori `app/Aspects/`

* **`AspectProxyFactory.php`** *(Proxy Generator & Weaver)*
  Membaca deklarasi PHP 8 Attributes pada `App\Services\Workflow`, menghasilkan kelas pembungkus `Workflow_AopProxy`, dan mendaftarkannya ke Laravel Service Container secara otomatis.
* **`RoleGuardAspect.php`** *(Before Advice — `#[AuthorizeRole]`)*
  Memeriksa kode peran aktor (`admin`, `tech`, `qc`, `courier`, `superadmin`) sebelum method transaksi dijalankan. Jika tidak berwenang, akses langsung ditolak menggunakan `AuthorizationException` (`AOP Security Guard`).
* **`AuditLogAspect.php`** *(After-Returning Advice — `#[AopAuditLog]`)*
  Menyisipkan entri audit log tambahan ke tabel PostgreSQL `audit_logs` secara otomatis hanya apabila method transaksi selesai dieksekusi tanpa error.
* **`PerformanceMonitorAspect.php`** *(Around Advice — `#[MonitorPerformance]`)*
  Mengukur waktu eksekusi setiap transaksi dalam satuan milidetik dan mencatat peringatan `local.WARNING` ke `storage/logs/laravel.log` apabila durasi melampaui batas (`slowThresholdMs: 500`).

---

## 4. Hasil Pengujian & Komparasi (`main` vs. `rpl`)

Pengujian dilakukan secara berdampingan (*side-by-side*) antara branch `main` (port `8001`) dan branch `rpl` (port `8000`) menggunakan basis data PostgreSQL `Puro`.

* **1. Kelas Service yang Berjalan di Server**
  * **Branch `main`:** Menjalankan class `App\Services\Workflow` secara polos tanpa pembungkus proxy.
  * **Branch `rpl`:** Otomatis membungkus service menjadi `App\Aspects\Generated\Workflow_AopProxy`.

* **2. Pengujian Pembuatan Pesanan Offline (`bookOffline`)**
  * **Branch `main` (ORDER #6):** Menghasilkan 3 entri log standar (`ORDER_CREATED`, `PAYMENT_VERIFIED`, dan `ORDER_STATUS`) tanpa log tambahan AOP.
  * **Branch `rpl` (ORDER #5):** Menghasilkan 4 entri log; `AuditLogAspect` otomatis menyisipkan baris **`AOP_BOOK_OFFLINE`** (tersimpan pada `id = 25` di tabel `audit_logs` PostgreSQL) tanpa mengubah logika bisnis inti.

* **3. Pengujian Alur Online & Quality Control (`qc`)**
  * **Branch `main`:** Hanya mencatat transisi status standar (`ORDER_STATUS`).
  * **Branch `rpl` (ORDER #7):** Saat staf QC menyetujui hasil *treatment*, `AuditLogAspect` otomatis menyisipkan entri **`AOP_QC_REVIEW`** di halaman Audit Log Terpusat.

* **4. Pengujian Keamanan Akses (*Negative Case*)**
  * **Branch `main`:** Validasi akses bergantung pada pengecekan prosedural di dalam masing-masing method.
  * **Branch `rpl`:** Ketika akun `teknisi01` (role `tech`) mencoba memanggil `bookOffline()` atau `qc()`, `RoleGuardAspect` langsung memblokir di pintu proxy dengan pesan:
    `AOP Security Guard: Role [tech] tidak diizinkan menjalankan [...]`.

* **5. Pemantauan Performa Eksekusi Server**
  * **Branch `main`:** Tidak tersedia pencatatan latensi eksekusi pada level method.
  * **Branch `rpl`:** `PerformanceMonitorAspect` otomatis mendeteksi transaksi yang melewati ambang 500 ms dan mencatatnya ke `storage/logs/laravel.log`:
    `[AOP Performance] App\Services\Workflow::bookOffline selesai dalam 1545.07 ms`.

---

## 5. Panduan Instalasi & Verifikasi Lokal

### Menjalankan Proyek (Branch `rpl`)
```powershell
git clone -b rpl [https://github.com/ibnuls/PuroShoesCare.git](https://github.com/ibnuls/PuroShoesCare.git)
cd PuroShoesCare
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan optimize:clear
php artisan serve
```

### Verifikasi Proxy & Security Guard via Artisan Tinker
Jalankan perintah berikut di terminal PowerShell untuk memastikan `Workflow_AopProxy` aktif dan menguji penolakan *Before Advice* tanpa mengubah isi database:

```powershell
@'
$wf = app(\App\Services\Workflow::class);
echo "Active Service Class: " . get_class($wf) . PHP_EOL;

$tech = \App\Models\StaffUser::where('username', 'teknisi01')->first();
try {
    $wf->bookOffline($tech, []);
} catch (\Illuminate\Auth\Access\AuthorizationException $e) {
    echo "Security Guard Output: " . $e->getMessage() . PHP_EOL;
}
'@ | php artisan tinker
```

### Memeriksa Log Performa AOP
```powershell
Select-String -Path storage/logs/laravel.log -Pattern "[AOP Performance]" | Select-Object -Last 10
```
