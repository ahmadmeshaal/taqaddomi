<?php

namespace Tests\Feature\Admin\Auth;

class AdminTwoFactorVerificationTest extends AdminAuthTestCase
{

    public function test_leading_zero_codes_supported(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $totp = new \PragmaRX\Google2FA\Google2FA();
        do {
            $secret = $totp->generateSecretKey();
            $code = $this->otp($secret);
        } while ($code[0] !== '0');

        $admin->twoFactor()->firstOrFail()->forceFill(['encrypted_secret' => $secret])->save();
        $this->authenticate($admin, $code);
    }

    public function test_invalid_length_codes_rejected(): void
    {
        [$admin] = $this->createAdminWithTotp();
        $this->verifyCode($this->beginLogin($admin), '12345')->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_invalid_format_codes_rejected(): void
    {
        [$admin, $secret] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $this->verifyCode($pending, 'ABCDEF')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->verifyCode($pending, $this->otp($secret))->assertOk();
    }
}
