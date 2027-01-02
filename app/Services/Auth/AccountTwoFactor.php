<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class AccountTwoFactor
{
    public function __construct(private readonly Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey();
    }

    public function enrollmentUri(User $actor, #[\SensitiveParameter] string $secret): string
    {
        return $this->totp->getQRCodeUrl('MAXIMO WMS', $actor->username ?? $actor->email, $secret);
    }

    public function enrollmentStep(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): int|false
    {
        return $this->totp->verifyKeyNewer($secret, $code, 0, 1);
    }

    public function newRecoveryCodes(): array
    {
        return array_map(fn () => Str::random(24), range(1, 8));
    }

    public function consume(User $actor, #[\SensitiveParameter] string $code): bool
    {
        if (preg_match('/\A[0-9]{6}\z/', $code)) {
            $step = $this->totp->verifyKeyNewer($actor->two_factor_secret, $code, $actor->two_factor_last_step ?? 0, 1);
            if ($step === false) {
                return false;
            }
            $actor->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        $hashes = $actor->two_factor_recovery_hashes ?? [];
        $index = array_search(hash('sha256', $code), $hashes, true);
        if ($index === false) {
            return false;
        }
        unset($hashes[$index]);
        $actor->forceFill(['two_factor_recovery_hashes' => array_values($hashes)])->save();

        return true;
    }
}
