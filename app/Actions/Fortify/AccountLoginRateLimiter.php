<?php

namespace App\Actions\Fortify;

use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Modules\Core\Application\Identity\AuthenticateUser;
use Modules\Core\Domain\Identity\User;

/**
 * Fortify ≥ 1.45 menghitung percobaan masuk per akun dengan mencari pengguna di kolom `login`, yang tidak ada di
 * Educore (isian itu email ATAU username). Pencariannya diganti dengan aturan login kita sendiri.
 */
final class AccountLoginRateLimiter extends LoginRateLimiter
{
    /**
     * @param  Request  $request
     */
    protected function resolveUser($request): ?User
    {
        $login = $request->input(Fortify::username());

        return is_string($login) ? app(AuthenticateUser::class)->find($login) : null;
    }
}
