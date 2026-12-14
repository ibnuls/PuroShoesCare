# PURO Shoes Care — Dokumentasi Rekayasa Perangkat Lunak (Branch `rpl`)

Sistem Informasi Manajemen Operasional dan Layanan Perawatan Sepatu berbasis web yang dibangun menggunakan **Laravel 12**, **Livewire**, **PHP 8.5**, dan **PostgreSQL**, dengan penerapan metodologi **Agile & Scrum** serta arsitektur **Aspect-Oriented Programming (AOP)** untuk memisahkan *cross-cutting concerns* dari logika bisnis inti.

---

## 1. Profil Proyek & Informasi Akademik

| Atribut | Keterangan |
| :--- | :--- |
| **Nama Aplikasi** | PURO Shoes Care Operations Center |
| **Mata Kuliah** | Rekayasa Perangkat Lunak (RPL) |
| **Pengembang / Kontributor** | Alvito Septiawan (NPM: `50423140` — Informatika, Universitas Gunadarma) |
| **Repository & Branch** | `ibnuls/PuroShoesCare` — Branch `rpl` (Arsitektur AOP) vs. Branch `main` (Baseline Non-AOP) |
| **Tech Stack** | Laravel 12, Livewire, PHP 8.5.13, PostgreSQL, Tailwind CSS, Vite |

---

## 2. Metodologi Pengembangan: Agile & Scrum

Pengembangan **PURO Shoes Care** menerapkan kerangka kerja **Agile (Scrum)** untuk mengakomodasi perubahan kebutuhan operasional toko secara iteratif dan inkremental.

### A. Peran & Artefak Scrum
1. **Product Backlog:** Daftar kebutuhan fungsional dan non-fungsional yang diprioritaskan berdasarkan nilai bisnis, mencakup pemesanan *online* & *offline* cabang, penawaran harga (*quotation*), verifikasi pembayaran tunai/QRIS, penugasan teknisi, *treatment*, *quality control* (QC), pengantaran kurir, hingga pencatatan *audit trail* permanen.
2. **Sprint Planning & Sprint Backlog:** Pemecahan *Product Backlog* menjadi iterasi sprint berdurasi pendek (*time-boxed*) dengan target *Definition of Done* (DoD) berupa fitur teruji pada basis data PostgreSQL dan terdokumentasi di GitHub.
3. **Daily Scrum & Incremental Delivery:** Sinkronisasi progres harian dan integrasi kode bertahap menggunakan strategi pencabangan Git:
   * `main` — *Baseline* aplikasi stabil berbasis arsitektur konvensional (Non-AOP).
   * `dev` — Cabang integrasi fitur operasional sebelum rilis.
   * `rpl` — Cabang implementasi, *refactoring*, dan pengujian arsitektur *Aspect-Oriented Programming* (AOP).
4. **Sprint Review & Retrospective:** Demonstrasi alur transaksi *end-to-end* lintas peran (*Customer*, *Admin Cabang*, *Teknisi*, *Quality Control*, *Kurir*, dan *Super Admin*), diikuti evaluasi kualitas kode (*code maintainability*) yang melahirkan keputusan *refactoring* menuju arsitektur AOP pada branch `rpl`.

---

## 3. Arsitektur Aspect-Oriented Programming (AOP)

### A. Latar Belakang Masalah (Branch `main`)
Pada arsitektur konvensional di branch `main`, setiap method transaksi di dalam `App\Services\Workflow` (`bookOffline`, `quote`, `confirmCashPayment`, `reviewPayment`, `treatment`, `qc`, `courier`) harus menangani validasi hak akses peran dan pencatatan *audit log* secara prosedural di dalam blok logika bisnis. Pola ini menimbulkan dua masalah rekayasa perangkat lunak:
* **Code Tangling:** Logika bisnis perawatan sepatu bercampur dengan kode infrastruktur (keamanan dan *logging*).
* **Code Scattering:** Kode pengecekan otorisasi dan pencatatan log tersebar berulang di banyak method transaksi.

### B. Solusi Arsitektur Hibrida AOP (Branch `rpl`)
Pada branch `rpl`, kebutuhan lintas-modul (*cross-cutting concerns*) dipisahkan ke direktori terisolasi **`app/Aspects/`** menggunakan **PHP 8 Attributes** dan pola **Dynamic Proxy Weaving**:

```text
Livewire UI / Controller
         │
         ▼
┌───────────────────────────────────────────────────────────┐
│   App\Aspects\Generated\Workflow_AopProxy (Dynamic Proxy) │
│                                                           │
│  1. [Before Advice]         RoleGuardAspect               │
│     └─ Validasi atribut #[AuthorizeRole]                  │
│  2. [Around Advice]         PerformanceMonitorAspect      │
│     └─ Ukur durasi eksekusi #[MonitorPerformance]         │
│  3. [Target Method]         App\Services\Workflow         │
│     └─ Eksekusi logika bisnis inti (bookOffline, qc, dll) │
│  4. [After-Returning Advice] AuditLogAspect               │
│     └─ Simpan jejak otomatis #[AopAuditLog] ke PostgreSQL │
└───────────────────────────────────────────────────────────┘
```

### C. Struktur Direktori `app/Aspects/`

| File / Komponen | Jenis Advice / Peran | Tanggung Jawab |
| :--- | :--- | :--- |
| `AspectProxyFactory.php` | *Proxy Generator & Weaver* | Membaca metadata PHP 8 Attributes pada `App\Services\Workflow` dan menghasilkan kelas pembungkus `Workflow_AopProxy` yang di-bind ke Laravel Service Container. |
| `RoleGuardAspect.php` | *Before Advice* (`#[AuthorizeRole]`) | Memeriksa kode peran aktor (`admin`, `tech`, `qc`, `courier`, `superadmin`) sebelum method dieksekusi; melempar `AuthorizationException` (`AOP Security Guard`) jika tidak berwenang. |
| `AuditLogAspect.php` | *After-Returning Advice* (`#[AopAuditLog]`) | Menyisipkan entri audit log tambahan ke tabel PostgreSQL `audit_logs` secara otomatis hanya jika method transaksi berhasil dijalankan tanpa error. |
| `PerformanceMonitorAspect.php` | *Around Advice* (`#[MonitorPerformance]`) | Menghitung latensi eksekusi method (dalam milidetik) dan mencatat peringatan `local.WARNING` ke `storage/logs/laravel.log` apabila durasi melebihi ambang batas (`slowThresholdMs: 500`). |

---

## 4. Evaluasi & Pengujian Komparatif (`main` vs. `rpl`)

Pengujian dilakukan secara berdampingan (*side-by-side*) antara branch `main` (port `8001`) dan branch `rpl` (port `8000`) pada basis data PostgreSQL `Puro`.

### A. Tabel Perbandingan Hasil Pengujian

| Skenario / Aspek Uji | Branch `main` (Tanpa AOP) | Branch `rpl` (Dengan AOP) |
| :--- | :--- | :--- |
| **Kelas Service Aktif** | `App\Services\Workflow` (polos tanpa proxy) | `App\Aspects\Generated\Workflow_AopProxy` |
| **Uji Pembuatan Pesanan Offline** | **ORDER #6:** Menghasilkan 3 entri log (`ORDER_CREATED`, `PAYMENT_VERIFIED`, `ORDER_STATUS`) tanpa log tambahan AOP. | **ORDER #5:** Menghasilkan 4 entri log; `AuditLogAspect` otomatis menyisipkan baris **`AOP_BOOK_OFFLINE`** (`id = 25` di PostgreSQL). |
| **Uji Alur Online & Quality Control** | Hanya mencatat transisi status standar (`ORDER_STATUS`). | **ORDER #7:** Saat QC menyetujui hasil *treatment*, `AuditLogAspect` otomatis menyisipkan baris **`AOP_QC_REVIEW`**. |
| **Uji Keamanan (*Negative Case*)** | Bergantung pada pengecekan manual di dalam masing-masing fungsi. | Akun `teknisi01` (role `tech`) yang memanggil `bookOffline()` atau `qc()` langsung ditolak di pintu proxy: `AOP Security Guard: Role [tech] tidak diizinkan menjalankan [...]`. |
| **Pemantauan Performa Server** | Tidak tersedia pencatatan waktu eksekusi method. | `PerformanceMonitorAspect` otomatis mencatat peringatan ke `storage/logs/laravel.log`: `[AOP Performance] App\Services\Workflow::bookOffline selesai dalam 1545.07 ms`. |

---

## 5. Panduan Instalasi & Verifikasi Lokal

### A. Menjalankan Aplikasi (Branch `rpl`)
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

### B. Skrip Verifikasi Cepat AOP via Artisan Tinker
Jalankan perintah berikut di terminal PowerShell untuk memverifikasi *proxy binding* serta simulasi penolakan *Before Advice* (`RoleGuardAspect`) tanpa mengubah data basis data:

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

### C. Memeriksa Log Performa AOP
```powershell
Select-String -Path storage/logs/laravel.log -Pattern "[AOP Performance]" | Select-Object -Last 10
```
