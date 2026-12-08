<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use JWTAuth;
use App\Http\Resources\UserResource;
use App\Http\Requests\UserRegisterRequest;
use App\Models\User;
use App\Models\ForgotPassword;
use App\Models\Employe;
use App\Mail\ForgotPasswordMail;
use Carbon\Carbon;
use App\Services\CryptoService;
use Mail;

class AuthController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api', ['except' => ['login', 'loginSso', 'register', 'welcome', 'refresh', 'forgotPassword', 'checkToken', 'newPassword']]);
    }

    public function register(userRegisterRequest $request): userResource
    {
        $data = $request->validated();

        if(User::where('email', $data['email'])->count() == 1){
            // user already exist
            throw new HttpResponseException(response([
                "errors" => [
                    "email" => [
                        "Email already registered."
                    ]
                ]
            ], 409));
        }

        $defaultRole = ["Employee"];

        $user = new User($data);
        $user->roles = $defaultRole;
        $user->password = Hash::make($data['password']);

        $user->save();

        return new UserResource($user);

        // $validator = Validator::make($request->all(), [
        //     'email' => ['required' , 'email' , 'unique:users'],
        //     'password' => ['required' , 'min:8' , 'confirmed']
        // ]);

        // if($validator->fails()){
        //     return response()->json([
        //         "status" => false,
        //         "message" => $validator->errors()
        //     ], 400);
        // }

        // $defaultRole = array("Employee");

        // $user = User::create([
        //     'email' => $request->email,
        //     'password' => Hash::make($request->password),
        //     'roles' => $defaultRole
        // ]);

        // return response()->json([
        //     "message" => "User has been registered.",
        //     "data" => $user
        // ], 201);
    }

    public function login(Request $request) 
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email:filter'],
            'password' => ['required']
        ]);

        if($validator->fails()){
            throw new HttpResponseException(response([
                "message" => $validator->errors()
            ], 400));
        }

        // checking & generate token
        \App\Services\SesiToken::terapkanTtl($request);
        $token = Auth::attempt(['email' => $request->email, 'password' => $request->password]);

        if(!$token){
            // email yang dicoba ikut dicatat (password tidak pernah); bila email dikenal, dikaitkan ke akunnya
            \App\Models\LogAktivitas::catat('login_gagal', $request, ['user_id' => User::where('email', $request->email)->value('id'), 'deskripsi' => 'Login gagal (email atau password salah): ' . mb_substr((string) $request->email, 0, 120)]);
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Email or password is invalid."
            ], 400));
        }

        $user = Auth::user();
        $userData = Employe::select('employe_id', 'first_name', 'employe_active', 'public_key')
                    ->where("user_id", $user->id)->first();

        if(!$userData || $userData->employe_active == 0){
            \App\Models\LogAktivitas::catat('login_gagal', $request, ['user_id' => $user->id, 'deskripsi' => 'Login ditolak: akun nonaktif (' . mb_substr((string) $request->email, 0, 120) . ')']);
            Auth::logout();
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Your account has been deactivated."
            ], 400));
        }


        // if(is_null(CryptoService::getPublicKey($userData->employe_id))){
        //     CryptoService::generateKeys($userData->employe_id);
        // }

        // catat perangkat ini di daftar akses, lalu terbitkan ulang token yang membawa id sesinya
        $sesi = \App\Models\UserSession::mulai((int) $user->id, $request);
        $token = Auth::claims(['sid' => $sesi->id])->login($user);
        \App\Models\LogAktivitas::catat('login', $request, ['user_id' => $user->id, 'sesi_id' => $sesi->id, 'deskripsi' => 'Login berhasil']);

        $user->employe_id = $userData->employe_id;
        $user->first_name = $userData->first_name;
        $user->public_key = CryptoService::getPublicKey($userData->employe_id);
        $user->roles = $user->roles;
        $user = $user->makeHidden(["id", "email_verified_at", "created_at", "updated_at"]);

        // get payload data
        // $payload = Auth::payload();

        return response()->json([
            "status" => true,
            "message" => "Login success.",
            "auth" => [
                "user" => $user,
                "token" => $token,
            ]
        ], 200);
    }

    public function loginSso(Request $request)
    {
        // Only trust an email that comes inside a token signed by the SSO issuer (HS256, SSO_SHARED_SECRET).
        // A bare email used to be enough to get a session for any account.
        $secret = config('services.sso.secret');
        if (!$secret) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Login SSO tidak aktif."
            ], 403));
        }

        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string', 'max:4096'],
        ]);

        if ($validator->fails()) {
            throw new HttpResponseException(response([
                "message" => $validator->errors()
            ], 400));
        }

        try {
            $claims = \Firebase\JWT\JWT::decode($request->token, new \Firebase\JWT\Key($secret, 'HS256'));
        } catch (\Throwable $e) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Token SSO tidak valid."
            ], 401));
        }

        $email = $claims->email ?? null;
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset($claims->exp)) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Token SSO tidak valid."
            ], 401));
        }

        $user = User::where('email', $email)->first();
        
        if (!$user) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "User not found or inactive."
            ], 400));
        }
        
        $userData = Employe::select('employe_id', 'first_name', 'employe_active')
            ->where("user_id", $user->id)->first();
        
        if (!$userData || $userData->employe_active == 0) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Your account has been deactivated."
            ], 400));
        }
        
        \App\Services\SesiToken::terapkanTtl($request);
        $sesi = \App\Models\UserSession::mulai((int) $user->id, $request);
        $token = Auth::claims(['sid' => $sesi->id])->login($user);
        \App\Models\LogAktivitas::catat('login', $request, ['user_id' => $user->id, 'sesi_id' => $sesi->id, 'deskripsi' => 'Login berhasil (SSO)']);

        $user->employe_id = $userData->employe_id ?? null;
        $user->first_name = $userData->first_name ?? null;
        $user->public_key = $userData->public_key ?? null;
        $user->roles = $user->roles;
        $user = $user->makeHidden(["id", "email_verified_at", "created_at", "updated_at"]);
        
        return response()->json([
            "status" => true,
            "message" => "Login success.",
            "auth" => [
                "user" => $user,
                "token" => $token,
            ]
        ], 200);        
    }

    public function logout()
    {
        \App\Models\LogAktivitas::catat('logout', request(), ['deskripsi' => 'Logout']);
        // sesi perangkat ini ditandai selesai di daftar akses
        try {
            $sid = (int) Auth::payload()->get('sid');
            $sesi = $sid ? \App\Models\UserSession::where('id', $sid)->where('user_id', Auth::id())->first() : null;
            if ($sesi) {
                $sesi->cabut();
            }
        } catch (\Throwable $e) {
            // tetap lanjut logout
        }
        Auth::logout();

        return response()->json([
            "status" => true,
            "message" => "Logout success."
        ], 200);
    }

    public function refresh()
    {
        // token lama (sebelum password diganti) tidak boleh diperpanjang
        $user = \App\Services\SesiToken::pemilik(request(), User::class);
        if (!$user) {
            return response()->json(["status" => false, "message" => "Sesi berakhir, silakan login kembali."], 401);
        }
        if (!User::masihAktif((int) $user->id)) {
            return response()->json(["status" => false, "message" => "Your account has been deactivated."], 401);
        }
        // klaim dibuat ulang agar peran dan versi password terbaru ikut masuk token baru
        // sesi (perangkat) ini harus masih terdaftar dan belum dikeluarkan
        $sid = (int) (\App\Services\SesiToken::$klaim['sid'] ?? 0);
        if (!$sid || !\App\Models\UserSession::aktif($sid, (int) $user->id)) {
            return response()->json(["status" => false, "message" => "Sesi telah diakhiri, silakan login kembali."], 401);
        }
        \App\Models\UserSession::catatAktivitas($sid, request());
        \App\Services\SesiToken::terapkanTtl(request());
        $token = Auth::claims($user->getJWTCustomClaims() + ['sid' => $sid])->refresh();

        return response()->json([
            "status" => true,
            "message" => "Refresh token success.",
            "auth" => [
                'user' => $user,
                'token' => $token
            ]
        ], 200);
    }

    public function welcome()
    {
        return response()->json([
            "messsage" => "Hello world!"
        ], 200);
    }

    public function changePas(Request $request){
        $request->validate([
            'oldpas' => ['required', 'string'],
            'newpas' => ['required', 'string', 'min:8', 'max:100', 'different:oldpas'],
        ]);
        $u=User::find(Auth::user()->id);
        // password lama wajib benar: token yang tercuri saja tidak cukup untuk mengambil alih akun
        if (!Hash::check($request->oldpas, $u->getRawOriginal('password'))) {
            return response()->json(["status" => false, "message" => "Password lama salah."], 422);
        }
        $u->password = Hash::make($request->newpas);
        if($u->save()){
            return response()->json([
                "messsage" => "Password updated succesfully"
            ], 200);
        }
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email:filter',
        ]);

        $emailIsExist = User::where('email', $request->email)->count();

        if ($emailIsExist == 0) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Email tidak terdaftar"
            ], 404));
        }
        
        $requestIsExist = ForgotPassword::where('email', $request->email)->count();
        
        if ($requestIsExist > 0) {
            ForgotPassword::where('email', $request->email)->delete();
        }

        $hashedKey = Hash::make($request->email);

        $key = str_replace('/', '', $hashedKey);;

        $newForgotPassword = new ForgotPassword();
        $newForgotPassword->email = $request->email;
        $newForgotPassword->token = $key;
        $newForgotPassword->save();

        $mailData = [
            'site_name' => 'Pema Information System',
            'link' => rtrim(env('FRONTEND_URL', 'https://sys.pema.co.id'), '/') . '/auth/new-password?&key=' . $key,
            'email' => $request->email
        ];

        $emailSent = Mail::to($request->email)->send(new ForgotPasswordMail($mailData));

        if (!$emailSent) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Gagal mengirim email"
            ], 500));
        }
        
        return response()->json([
            "messsage" => "Email sent succesfully",
        ], 200);
    }

    public function checkToken($token)
    {
        $reqData = ForgotPassword::where('token', $token)->first();

        if ($reqData == null) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Invalid token"
            ], 404));
        }

        $createdAt = $reqData->created_at;
        $expirationTime = $createdAt->copy()->addHour();
        $currentTimestamp = Carbon::now();

        if ($currentTimestamp->greaterThan($expirationTime)) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Invalid token",
                "isExpired" => true,
            ], 404));
        } 

        return response()->json([
            "status" => true,
        ], 200);
    }

    public function newPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|min:8',
            'confirmPassword' => 'required',
            'token' => 'required'
        ]);

        $email = ForgotPassword::where('token', $request->token)->first()->email;

        $user = User::where('email', $email)->first();
        $user->password = Hash::make($request->password);
        $isSaved = $user->save();

        if (!$isSaved) {
            throw new HttpResponseException(response([
                "status" => false,
                "message" => "Gagal merubah password"
            ], 500));
        }

        ForgotPassword::where('token', $request->token)->delete();

        return response()->json([
            "message" => "Password changed successfully"
        ], 200);
    }
}
