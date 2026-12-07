<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Models\customer;
use App\Models\CustomerMembership;
use App\Notifications\MembershipEmailVerificationCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomerMembershipController extends Controller
{
    private const VERIFICATION_EXPIRY_MINUTES = 5;

    private const VERIFICATION_MAX_ATTEMPTS = 5;

    private const VERIFICATION_MAX_SENDS = 3;

    private const VERIFICATION_RESEND_DELAY_SECONDS = 60;

    /**
     * Email kode sering mendarat di Spam atau tab Promosi, jadi itu disebut setiap kali
     * kode dikirim — bukan hanya saat pelanggan mengeluh kodenya tidak datang.
     */
    private const CHECK_SPAM_MESSAGE = 'Kode 6 digit dikirim ke emailmu. Belum masuk dalam 1 menit? Cek folder Spam dan tab Promosi di Gmail.';

    /** Sengaja kabur: jawabannya sama saja apakah emailnya memang sedang mendaftar atau tidak. */
    private const RESEND_MESSAGE = 'Kalau pendaftaranmu masih menunggu verifikasi, kode baru sudah dikirim. Cek folder Spam dan tab Promosi di Gmail juga ya.';

    use PasswordValidationRules;

    public function register(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim($request->input('email'))),
            ]);
        }
        if (is_string($request->input('phone'))) {
            $request->merge([
                'phone' => preg_replace('/[^0-9+]/', '', $request->input('phone')),
            ]);
        }

        $validated = $request->validateWithBag('membershipRegistration', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('customer_memberships', 'email')],
            'phone' => [
                'required',
                'string',
                'regex:/^\+?[0-9]{7,20}$/',
                Rule::unique('customer_memberships', 'phone'),
            ],
            'password' => $this->passwordRules(),
        ]);

        $existing = DB::table('membership_registration_verifications')
            ->where('email', $validated['email'])
            ->first();

        if ($existing && now()->lt($existing->expires_at)) {
            return $this->home($request)
                ->with('membershipPendingEmail', $validated['email'])
                ->with('membershipVerificationStatus', self::CHECK_SPAM_MESSAGE);
        }

        DB::table('membership_registration_verifications')
            ->where('expires_at', '<=', now())
            ->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        DB::table('membership_registration_verifications')->updateOrInsert(
            ['email' => $validated['email']],
            [
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'code_hash' => $this->verificationCodeHash($code),
                'attempts' => 0,
                'send_count' => 1,
                'expires_at' => $now->copy()->addMinutes(self::VERIFICATION_EXPIRY_MINUTES),
                'last_sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        Notification::route('mail', [$validated['email'] => $validated['name']])
            ->notify(new MembershipEmailVerificationCode($code));

        return $this->home($request)
            ->with('membershipPendingEmail', $validated['email'])
            ->with('membershipVerificationStatus', self::CHECK_SPAM_MESSAGE);
    }

    public function verifyEmail(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim($request->input('email'))),
            ]);
        }

        $validated = $request->validateWithBag('membershipVerification', [
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
        ]);

        $result = DB::transaction(function () use ($validated): array {
            $verification = DB::table('membership_registration_verifications')
                ->where('email', $validated['email'])
                ->lockForUpdate()
                ->first();

            if (! $verification
                || now()->gte($verification->expires_at)
                || $verification->attempts >= self::VERIFICATION_MAX_ATTEMPTS) {
                return ['error' => 'invalid'];
            }

            if (! hash_equals($verification->code_hash, $this->verificationCodeHash($validated['code']))) {
                DB::table('membership_registration_verifications')
                    ->where('id', $verification->id)
                    ->increment('attempts');

                return ['error' => 'invalid'];
            }

            if (CustomerMembership::query()
                ->where('email', $verification->email)
                ->orWhere('phone', $verification->phone)
                ->exists()) {
                DB::table('membership_registration_verifications')
                    ->where('id', $verification->id)
                    ->delete();

                return ['error' => 'already_registered'];
            }

            $membership = $this->createMembershipFromVerification((array) $verification);

            DB::table('membership_registration_verifications')
                ->where('id', $verification->id)
                ->delete();

            return ['membership_id' => $membership->id];
        });

        if (isset($result['error'])) {
            $message = $result['error'] === 'already_registered'
                ? 'This email address or phone number is already registered.'
                : 'The code is invalid or expired. Request a new code and try again.';

            return back()->withErrors([
                'code' => $message,
            ], 'membershipVerification')
                ->with('membershipPendingEmail', $validated['email']);
        }

        $membership = CustomerMembership::query()->findOrFail($result['membership_id']);
        Auth::guard('member')->login($membership);
        $request->session()->regenerate();

        return $this->afterVerification($request)
            ->with('status', 'Email terverifikasi. Akun member kamu siap dipakai.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim($request->input('email'))),
            ]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $verification = DB::table('membership_registration_verifications')
            ->where('email', $validated['email'])
            ->first();

        if ($verification && now()->lt($verification->expires_at)) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $now = now();

            $sent = DB::table('membership_registration_verifications')
                ->where('id', $verification->id)
                ->where('send_count', '<', self::VERIFICATION_MAX_SENDS)
                ->where('last_sent_at', '<=', $now->copy()->subSeconds(self::VERIFICATION_RESEND_DELAY_SECONDS))
                ->where('expires_at', '>', $now)
                ->update([
                    'code_hash' => $this->verificationCodeHash($code),
                    'attempts' => 0,
                    'send_count' => $verification->send_count + 1,
                    'expires_at' => $now->copy()->addMinutes(self::VERIFICATION_EXPIRY_MINUTES),
                    'last_sent_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($sent === 1) {
                Notification::route('mail', [$validated['email'] => $verification->name])
                    ->notify(new MembershipEmailVerificationCode($code));
            }
        }

        return $this->home($request)
            ->with('membershipPendingEmail', $validated['email'])
            ->with('membershipVerificationStatus', self::RESEND_MESSAGE);
    }

    /**
     * Selesai mendaftar, member dibawa ke halaman profilnya sendiri, bukan beranda:
     * di sana ada riwayat belanja dan perjalanan membernya.
     *
     * Kecuali kalau dia mendaftar dari halaman soft file. Di sana dia kembali ke
     * sesinya, karena kembalinya itu yang membuat sesi tersebut tersimpan.
     */
    private function afterVerification(Request $request): RedirectResponse
    {
        $to = $request->input('return_to');

        return is_string($to) && preg_match('#^/s/'.SoftfileController::CODE_PATTERN.'$#', $to)
            ? redirect($to)
            : redirect()->route('members.index');
    }

    /**
     * Forms on the soft file page (/s/{code}) send return_to so the customer lands back
     * there; only that page is accepted, never an outside address.
     */
    private function home(Request $request): RedirectResponse
    {
        $to = $request->input('return_to');

        return is_string($to) && preg_match('#^/s/'.SoftfileController::CODE_PATTERN.'$#', $to)
            ? redirect($to)
            : redirect()->route('index');
    }

    private function verificationCodeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function createMembershipFromVerification(array $verification): CustomerMembership
    {
        $customerId = customer::query()
            ->where('telp', $verification['phone'])
            ->orderByDesc('id')
            ->value('id');

        if ($customerId === null) {
            $customerId = customer::query()->create([
                'name' => $verification['name'],
                'email' => $verification['email'],
                'telp' => $verification['phone'],
            ])->id;
        }

        return CustomerMembership::create([
            'name' => $verification['name'],
            'email' => $verification['email'],
            'phone' => $verification['phone'],
            'customer_id' => $customerId,
            'password' => $verification['password'],
            'email_verified_at' => now(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim($request->input('email'))),
            ]);
        }

        $credentials = $request->validateWithBag('membershipLogin', [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        // Email or phone number in the same box.
        $login = $credentials['email'];
        $field = str_contains($login, '@') ? 'email' : 'phone';
        if ($field === 'phone') {
            $login = (string) preg_replace('/[^0-9+]/', '', $login);
        }

        if ($login === '' || ! Auth::guard('member')->attempt([$field => $login, 'password' => $credentials['password']])) {
            return back()->withErrors([
                'email' => 'The email/phone number or password is incorrect.',
            ], 'membershipLogin')->onlyInput('email');
        }

        $request->session()->regenerate();

        return $this->home($request);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('member')->logout();
        $request->session()->regenerate();

        return redirect()->route('index');
    }
}
