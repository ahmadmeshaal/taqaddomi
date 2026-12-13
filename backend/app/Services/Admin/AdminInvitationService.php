<?php

namespace App\Services\Admin;

use App\Mail\AdminInvitationMail;
use App\Models\Admin\Admin;
use App\Models\Admin\AdminInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminInvitationService
{
    public function assertDeliveryConfigured(): void
    {
        $origin = rtrim((string) config('admin_enrollment.frontend_origin'), '/');
        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? null, app()->isProduction() ? ['https'] : ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array(config('mail.default'), app()->environment('testing') ? ['array', 'smtp', 'sendmail'] : ['smtp', 'sendmail', 'ses', 'postmark', 'resend'], true)) {
            abort(503, 'Secure invitation delivery is not configured.');
        }
    }

    /** The caller holds the administrator row lock. Never persist the returned token. */
    public function issueLocked(Admin $admin, Admin $issuer, string $purpose): array
    {
        abort_unless($admin->isAdmin() && $admin->isActive(), 409);
        abort_unless(in_array($purpose, ['initial_enrollment', 'security_recovery'], true), 409);
        DB::table('admin_invitations')->where('admin_id', $admin->id)->whereNull('consumed_at')
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        $token = bin2hex(random_bytes(32));
        $invitation = AdminInvitation::forceCreate([
            'admin_id' => $admin->id,
            'issued_by_admin_id' => $issuer->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $token),
            'auth_version' => $admin->auth_version,
            'recipient_email' => $admin->email,
            'expires_at' => now()->addHours(config('admin_enrollment.invitation_hours')),
        ]);

        return [$invitation, $token];
    }

    public function deliver(AdminInvitation $invitation, string $token): string
    {
        $this->assertDeliveryConfigured();
        $origin = rtrim(config('admin_enrollment.frontend_origin'), '/');
        $url = $origin.'/admin/enrollment#token='.$token;
        try {
            Mail::to($invitation->recipient_email)->send(new AdminInvitationMail($url));

            return app()->environment('testing') ? 'captured' : 'submitted_to_transport';
        } catch (\Throwable) {
            // Transport failures must not put an enrollment URL into application logs.
            Log::warning('Administrative invitation delivery failed.');

            return 'failed';
        }
    }

    public function eligibleFromToken(string $token): ?AdminInvitation
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $invitation = AdminInvitation::query()->with(['admin.twoFactor'])->where('token_hash', hash('sha256', $token))->first();

        return $invitation && $invitation->isUsableFor($invitation->admin) ? $invitation : null;
    }
}
