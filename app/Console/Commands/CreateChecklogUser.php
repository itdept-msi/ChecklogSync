<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateChecklogUser extends Command
{
    protected $signature = 'checklog:user-create';
    protected $description = 'Buat akun login lokal ChecklogSync';

    public function handle(): int
    {
        $name = $this->ask('Nama pengguna');
        $username = Str::lower(trim((string) $this->ask('Username')));

        if ($name === '' || $username === '') {
            $this->error('Nama dan username wajib diisi.');
            return self::FAILURE;
        }

        if (User::query()->where('username', $username)->exists()) {
            $this->error('Username tersebut sudah digunakan.');
            return self::FAILURE;
        }

        $password = $this->secret('Password');
        $confirmation = $this->secret('Ulangi password');

        if (! is_string($password) || strlen($password) < 8 || $password !== $confirmation) {
            $this->error('Password minimal 8 karakter dan kedua input harus sama.');
            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'username' => $username,
            'email' => $username . '@checklog.local',
            'password' => Hash::make($password),
        ]);

        $this->info('Akun ChecklogSync berhasil dibuat.');
        return self::SUCCESS;
    }
}
