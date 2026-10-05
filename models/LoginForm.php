<?php

namespace app\models;

use Yii;
use app\services\RateLimiter;
use yii\base\Model;
use yii\base\Security;

/**
 * LoginForm menangani validasi form login dan proses autentikasi
 * terhadap tabel `users` lewat User::findByUsername().
 */
class LoginForm extends Model
{
    /** Jumlah kegagalan pada satu akun (IP + username) sebelum captcha wajib. */
    private const CAPTCHA_AFTER = 3;

    /**
     * Jaring pengaman: setelah sekian kegagalan dari satu IP (walau
     * username-nya diganti-ganti), captcha tetap diwajibkan.
     *
     * Angkanya lebih besar dari CAPTCHA_AFTER supaya pengguna sah di belakang
     * NAT bersama tidak langsung terganggu hanya karena beberapa kali salah
     * ketik, tetapi serangan yang mengganti-ganti username tetap tertahan.
     */
    private const CAPTCHA_AFTER_PER_IP = 10;

    /** Maksimum percobaan gagal per IP dalam jendela waktu. */
    private const MAX_ATTEMPTS_PER_IP = 50;

    /** Maksimum percobaan gagal per IP + akun dalam jendela waktu. */
    private const MAX_ATTEMPTS_PER_USER = 10;

    /** Durasi jendela rate limit (detik). */
    private const WINDOW = 300;

    public $username;
    public $password;
    public $rememberMe = true;

    /** Kode captcha (wajib setelah beberapa kali gagal). */
    public $verifyCode;

    private ?User $_user = null;

    /**
     * Yii2 versi terbaru meng-inject Security lewat constructor SiteController
     * (new LoginForm($this->security)), bukan lewat Yii::$app->security.
     * $config tetap diteruskan ke Model::__construct() supaya load()/populate() tetap jalan normal.
     */
    public function __construct(private readonly Security $security, $config = [])
    {
        parent::__construct($config);
    }

    public function rules()
    {
        return [
            [['username', 'password'], 'required'],
            ['rememberMe', 'boolean'],
            // validatePassword dijalankan SEBELUM aturan captcha dengan sengaja:
            // kalau captcha divalidasi lebih dulu, validatePassword akan
            // berhenti di `hasErrors()` dan hitungan percobaan gagal tidak
            // pernah bertambah -- akibatnya blokir setelah N kali gagal
            // menjadi tidak pernah aktif. Dengan urutan ini setiap percobaan
            // gagal tetap tercatat.
            ['password', 'validatePassword'],
            // Captcha hanya diwajibkan setelah beberapa kali gagal, supaya
            // pengguna normal tidak terganggu tapi brute-force tetap dibatasi.
            ['verifyCode', 'required', 'when' => static fn (self $model): bool => $model->captchaRequired()],
            ['verifyCode', 'captcha', 'skipOnEmpty' => true, 'captchaAction' => 'site/captcha'],
        ];
    }

    /**
     * Rate limiter untuk percobaan login.
     *
     * PENTING: kunci TIDAK memuat username. Kalau username ikut masuk kunci,
     * penyerang cukup mengganti-ganti username (mis. admin, admin1, ...) untuk
     * mereset hitungan dan melewati captcha/lockout. Dengan kunci berbasis IP,
     * seluruh percobaan gagal dari satu IP dihitung menuju batas yang sama.
     */
    private function limiter(): RateLimiter
    {
        $ip = Yii::$app->request->userIP ?? 'unknown';

        return new RateLimiter(
            'login:' . $ip,
            self::MAX_ATTEMPTS_PER_IP,
            self::WINDOW
        );
    }

    /**
     * Limiter sekunder per IP + username.
     *
     * Selain batas per IP, kombinasi IP+username juga dibatasi supaya satu
     * akun tidak di-brute-force dari banyak IP (distributed attack) tanpa
     * memengaruhi pengguna lain di belakang NAT yang sama.
     */
    private function userLimiter(): RateLimiter
    {
        $ip = Yii::$app->request->userIP ?? 'unknown';
        $username = mb_strtolower(trim((string) $this->username));

        return new RateLimiter(
            'login-user:' . $ip . ':' . $username,
            self::MAX_ATTEMPTS_PER_USER,
            self::WINDOW
        );
    }

    /**
     * Apakah captcha sudah harus ditampilkan pada form.
     *
     * Dua ambang dipakai:
     *  - per akun (IP + username): cepat (3 gagal) -- melindungi akun spesifik.
     *  - per IP: jaring pengaman (10 gagal) -- menahan serangan yang
     *    mengganti-ganti username dari satu IP.
     */
    public function captchaRequired(): bool
    {
        if ($this->userLimiter()->count() >= self::CAPTCHA_AFTER) {
            return true;
        }

        return $this->limiter()->count() >= self::CAPTCHA_AFTER_PER_IP;
    }

    /**
     * Validator kustom: cek username ada dan password cocok.
     * Dipanggil otomatis oleh Yii saat $model->validate() dijalankan.
     */
    public function validatePassword($attribute, $params)
    {
        if ($this->hasErrors()) {
            return;
        }

        $limiter = $this->limiter();
        $userLimiter = $this->userLimiter();

        // Tolak lebih awal kalau kuota percobaan sudah habis.
        if ($limiter->tooManyAttempts() || $userLimiter->tooManyAttempts()) {
            $this->addError(
                $attribute,
                'Terlalu banyak percobaan login yang gagal. Silakan coba lagi beberapa saat lagi.'
            );

            return;
        }

        $user = $this->getUser();

        if (!$user || !$user->validatePassword($this->password)) {
            $limiter->hit();
            $userLimiter->hit();
            $this->addError($attribute, 'Username atau password salah.');

            return;
        }
    }

    /**
     * Login user lewat Yii::$app->user. rememberMe = true -> cookie bertahan 30 hari.
     */
    public function login(): bool
    {
        if ($this->validate()) {
            // Login berhasil: bersihkan hitungan kegagalan untuk IP & akun ini.
            $this->limiter()->reset();
            $this->userLimiter()->reset();

            return Yii::$app->user->login($this->getUser(), $this->rememberMe ? 3600 * 24 * 30 : 0);
        }
        return false;
    }

    public function getUser(): ?User
    {
        if ($this->_user === null) {
            $this->_user = User::findByUsername($this->username);
        }
        return $this->_user;
    }
}
