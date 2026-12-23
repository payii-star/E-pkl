<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateFaceException;
use App\Models\FaceProfile;
use App\Models\User;
use App\Traits\DetectsDuplicateFace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    use DetectsDuplicateFace;

    private const MIN_FACE_SAMPLES = 3;
    private const MAX_FACE_SAMPLES = 10;

    public function me()
    {
        return response()->json([
            'user' => auth()->user()
        ]);
    }

    /**
     * @deprecated Sign-up publik sekarang wajib lewat registerWithFace() supaya
     * akun tidak pernah tercipta tanpa wajah terdaftar. Method ini dibiarkan
     * untuk kompatibilitas internal (mis. dipanggil dari seeder/tinker/testing),
     * TAPI jangan diarahkan ke route publik sign-up lagi.
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'nim_nis' => 'required|string|min:5|max:18|unique:users,nim_nis',
            'asal_instansi' => 'required|string|max:255',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|same:password',
        ], [
            'nim_nis.unique' => 'NIS sudah digunakan oleh akun lain.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'nim_nis' => $request->nim_nis,
            'asal_instansi' => $request->asal_instansi,
            'password' => Hash::make($request->password),
            'status' => 'aktif',
        ]);

        $user->assignRole('karyawan');

        $token = auth('api')->login($user);
        if (!$token) {
            return response()->json(['status' => false, 'message' => 'Akun dibuat, tapi gagal login otomatis. Silakan login manual.'], 500);
        }

        return response()->json([
            'status' => true,
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    /**
     * Sign-up publik (satu-satunya jalur yang boleh dipakai frontend).
     * Membuat akun + face profile dalam satu transaksi atomik:
     * - Kalau descriptor wajah duplikat/tidak valid → SELURUH proses rollback,
     *   user TIDAK PERNAH tercipta di database.
     * - Token baru diterbitkan setelah semua langkah sukses, jadi tidak ada
     *   state "akun ada tapi wajah belum terdaftar" yang bisa diakses via refresh.
     *
     * Body: { name, email, phone?, password, password_confirmation,
     *         descriptors: number[][], photo?: base64 }
     */
    public function registerWithFace(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'nim_nis' => 'required|string|min:5|max:18|unique:users,nim_nis',
            'asal_instansi' => 'required|string|max:255',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|same:password',
            'descriptors' => 'required|array|min:' . self::MIN_FACE_SAMPLES . '|max:' . self::MAX_FACE_SAMPLES,
            'descriptors.*' => 'array|size:128',
            'descriptors.*.*' => 'numeric',
            'photo' => 'nullable|string',
        ], [
            'nim_nis.unique' => 'NIS sudah digunakan oleh akun lain.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        try {
            $user = DB::transaction(function () use ($request) {
                // 1. Hitung descriptor rata-rata & pastikan belum dipakai akun lain.
                //    Dicek SEBELUM user dibuat supaya tidak ada jejak user "gagal" di DB.
                $avgDescriptor = $this->averageDescriptors($request->descriptors);
                $this->assertFaceNotDuplicate($avgDescriptor);

                // 2. Baru buat user setelah wajah dipastikan aman.
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'nim_nis' => $request->nim_nis,
                    'asal_instansi' => $request->asal_instansi,
                    'password' => Hash::make($request->password),
                    'status' => 'aktif',
                ]);

                $user->assignRole('karyawan');

                // 3. Simpan foto (kalau ada) & face profile.
                $photoPath = $request->filled('photo')
                    ? $this->saveBase64Photo($request->photo, $user->id)
                    : null;

                FaceProfile::create([
                    'user_id' => $user->id,
                    'descriptor' => $avgDescriptor,
                    'photo' => $photoPath,
                ]);

                return $user;
            });
        } catch (DuplicateFaceException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $token = auth('api')->login($user);
        if (!$token) {
            // Kondisi langka: user & face profile sudah tersimpan tapi login gagal.
            // Tetap balikan sukses supaya user tidak bingung, arahkan untuk login manual.
            return response()->json([
                'status' => true,
                'user' => $user,
                'token' => null,
                'message' => 'Akun & wajah berhasil didaftarkan, tapi gagal login otomatis. Silakan login manual.',
            ], 201);
        }

        return response()->json([
            'status' => true,
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->post(), [
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ]);
        }

        // 1. Coba login sebagai akun E-pkl dulu (jalur normal, paling sering kejadian).
        if ($token = auth()->attempt($validator->validated())) {
            return response()->json([
                'status' => true,
                'source' => 'epkl',
                'user' => auth()->user(),
                'token' => $token,
            ]);
        }

        // 2. Bukan akun E-pkl → coba cek apakah ini akun admin di project Landing.
        //    Email & password diteruskan langsung server-ke-server, TIDAK disimpan
        //    di E-pkl sama sekali.
        $landing = $this->tryLandingLogin($request->email, $request->password);
        if ($landing) {
            return response()->json([
                'status'        => true,
                'source'        => 'landing',
                'user'          => $landing['user'],
                'landing_token' => $landing['token'],
                'landing_url'   => $this->landingBaseUrl(),
            ]);
        }

        return response()->json([
            'status' => false,
            'message' => 'Email / Password salah!'
        ], 401);
    }

    /**
     * Coba login ke project Landing lewat API login publik mereka
     * (bukan lewat internal API key — ini beneran verifikasi akun user Landing).
     */
    private function tryLandingLogin(string $email, string $password): ?array
    {
        try {
            $res = \Illuminate\Support\Facades\Http::timeout(5)->post(
                rtrim(config('services.landing_api.url'), '/') . '/auth/login',
                ['email' => $email, 'password' => $password]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($res->failed() || !$res->json('status') || !$res->json('token')) {
            return null;
        }

        return [
            'user'  => $res->json('user'),
            'token' => $res->json('token'),
        ];
    }

    private function landingBaseUrl(): string
    {
        // services.landing_api.url biasanya "http://127.0.0.1:8001/api",
        // kita butuh base URL frontend-nya aja: "http://127.0.0.1:8001"
        return preg_replace('#/api/?$#', '', config('services.landing_api.url'));
    }

    public function logout()
    {
        auth()->logout();
        return response()->json(['success' => true]);
    }

    private function saveBase64Photo(string $base64, int $userId): ?string
    {
        try {
            $data = preg_replace('/^data:image\/\w+;base64,/', '', $base64);
            $decoded = base64_decode($data);
            if (!$decoded) return null;

            $path = "face-profiles/{$userId}_" . time() . '.jpg';
            Storage::disk('public')->put($path, $decoded);
            return $path;
        } catch (\Throwable) {
            return null;
        }
    }
}