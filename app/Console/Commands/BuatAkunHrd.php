<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Bikin atau ubah akun HRD dari terminal. Perannya disimpan di kolom outlet,
 * sama seperti admin dan marketing, jadi tidak ada migration yang perlu jalan.
 *
 * Dipakai lewat `php artisan akun:hrd` dan semua isiannya ditanya satu per
 * satu, supaya tidak perlu mengetik perintah panjang di terminal Plesk.
 */
class BuatAkunHrd extends Command
{
    protected $signature = 'akun:hrd
                            {--nama= : Nama yang dipakai buat login}
                            {--email= : Email akun}
                            {--password= : Password baru, minimal 8 huruf}';

    protected $description = 'Bikin atau ubah akun HRD (pemantau absensi)';

    public function handle(): int
    {
        $nama = $this->option('nama') ?: $this->ask('Nama');
        $email = $this->option('email') ?: $this->ask('Email');
        $password = $this->option('password') ?: $this->secret('Password (min 8 huruf)');

        $validator = Validator::make(
            ['nama' => $nama, 'email' => $email, 'password' => $password],
            [
                'nama' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $baru = ! $user->exists;

        $user->forceFill([
            'name' => $nama,
            'password' => $password,
            'outlet' => User::OUTLET_HRD,
            'role' => null,
            'is_active' => true,
        ])->save();

        $this->info($baru ? "Akun HRD dibuat: {$email}" : "Akun HRD diperbarui: {$email}");
        $this->line('Login di /login pakai nama "'.$nama.'", nanti langsung masuk ke halaman absensi.');

        return self::SUCCESS;
    }
}
