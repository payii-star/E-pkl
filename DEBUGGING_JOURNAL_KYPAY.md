# Jurnal Debugging KyPay

**Periode:** Debugging aplikasi Flutter (`kypay`) dan backend Laravel/Vue (`backend`) (15 Oktober – 27 November 2026)  
**Tanggal penyusunan:** 1 Desember 2026

Catatan ini merangkum kendala debugging dan solusinya berdasarkan riwayat pengerjaan KyPay mobile dan backend.

## Daftar Kendala dan Solusi
16. **Waktu kedaluwarsa QR pembayaran di aplikasi Flutter stuck di 5 menit (300 detik).**
    Solusi: Menambahkan event `QrCountdownTick` pada `QrBloc` agar timer countdown memperbarui state setiap detik untuk seluruh jenis QR dan mengembalikan `expires_in` riil dari `QrPaymentController::status`.

17. **Avatar dan nomor HP penerima pembayaran QR tidak tampil di halaman konfirmasi input PIN.**
    Solusi: Memperbaiki URL avatar di `qr_screen.dart` agar mengarah ke `/uploads/avatars/` (bukan `/storage/`) dan menyertakan field `merchant_phone` pada response `QrPaymentController::detail`.

18. **QR pembayaran yang sudah dibuat otomatis dibatalkan dan hilang ketika pengguna keluar dari halaman QR.**
    Solusi: Menghapus pemanggilan `CancelQr` otomatis pada tombol kembali di `payment_confirm_screen.dart`, mencegah `ResetQr` di `main_screen.dart` saat state masih `QrGenerated`, serta memulihkan tampilan QR aktif beserta tombol eksplisit *Batalkan QR*.

19. **Editor menampilkan error pada `tsconfig.json` karena opsi `moduleResolution: "Node"`, `baseUrl: "."`, dan properti usang `suppressExcessPropertyErrors` pada TypeScript `~4.7.4`.**
    Solusi: Memperbarui `typescript` di `package.json` ke `^5.3.3`, mengganti `moduleResolution` menjadi `"bundler"`, serta menghapus `baseUrl` dan `suppressExcessPropertyErrors` dari `tsconfig.json`.

20. **Aplikasi Flutter di HP fisik sulit mengakses backend saat alamat IP Wi-Fi laptop berubah.**
    Solusi: Menjalankan aplikasi via kabel USB dengan `adb reverse tcp:8000 tcp:8000` dan `--dart-define=API_HOST=127.0.0.1` menggunakan script `run_usb.ps1` atau `run_usb.bat`.

21. **Endpoint `/api/daily-login/status` gagal dengan error 500 (`Table 'crud.daily_checkins' doesn't exist`) saat tombol Check-in Harian ditekan.**
    Solusi: Menjalankan `php artisan migrate` di folder `backend` agar tabel `merchant_vouchers`, `user_vouchers`, `daily_checkins`, dan kolom voucher pada `merchant_transactions` terbentuk di MySQL.

22. **Peringatan analyzer Flutter `deprecated_member_use` untuk `.withOpacity()` dan `use_build_context_synchronously` saat mengakses `BuildContext` setelah `await` di `qr_screen.dart`.**
    Solusi: Mengganti `if (context.mounted)` menjadi `if (mounted)` pada `State` di `qr_screen.dart` dan menambahkan komentar `//ignore: deprecated_member_use` pada pemanggilan `.withOpacity()` hingga `dart analyze` bersih tanpa issue.

23. **Filter riwayat transaksi berdasarkan jenis (`type`) pada `WalletController::transactions` tidak menyaring data transaksi.**
    Solusi: Menambahkan query scope `scopeTransferIn`, `scopeTransferOut`, dan `scopePayments` pada model `Transaction` serta menerapkan filter parameter `type` (`top_up`, `transfer_in`, `transfer_out`, `transfer`, `payment`) sebelum `paginate(15)` di `WalletController.php`.

24. **Fungsi `login` di `resources/js/stores/auth.ts` hanya menerima `{ email, password }`, padahal form `UserSignIn.vue` mengirim nomor HP (`phone`).**
    Solusi: Mengubah tipe parameter `login` di `resources/js/stores/auth.ts` menjadi `{ phone: string; password: string }` agar autentikasi user via nomor HP ke endpoint `/api/login` berjalan sesuai form login.

25. **Gambar avatar di panel web Vue menampilkan error 404 karena URL masih mengarah ke `/storage/` atau `/uploads/{filename}` tanpa subdirektori `/avatars/`.**
    Solusi: Memindahkan disk penyimpanan media ke `/public/uploads` pada `config/filesystems.php` serta `AuthController.php`, lalu memperbarui URL avatar di komponen Vue (`UserProfile.vue`, `UserDashboard.vue`, `AdminUsers.vue`, `Navbar.vue`, dan komponen terkait) menjadi `/uploads/avatars/{filename}`.

26. **Endpoint `AuthController::verifyToken` hanya mengembalikan object user mentah tanpa `avatar_url`, sehingga foto profil tidak tampil konsisten saat verifikasi token.**
    Solusi: Memperbarui `verifyToken` di `AuthController.php` untuk menyertakan `avatar_url` (`/uploads/avatars/{avatar}` atau `null`) dalam respons `{ success: true, user: $userData }`.

27. **Request endpoint `/api/...` tertangkap oleh route catch-all SPA di `routes/web.php` dan Axios di frontend gagal ketika `VITE_APP_API_URL` tidak terdefinisi.**
    Solusi: Mengubah constraint catch-all di `routes/web.php` menjadi `->where('any', '^(?!api).*$')` serta menambahkan fallback `'/api'` pada inisialisasi `baseURL` Axios di `resources/js/core/services/ApiService.ts`.

28. **Aplikasi Laravel di balik reverse proxy (Railway) gagal mendeteksi skema HTTPS dari header `X-Forwarded-Proto`.**
    Solusi: Menambahkan middleware `App\Http\Middleware\TrustProxies` dengan `$proxies = '*'` beserta header `HEADER_X_FORWARDED_*`, lalu mendaftarkannya pada konfigurasi middleware di `bootstrap/app.php`.
