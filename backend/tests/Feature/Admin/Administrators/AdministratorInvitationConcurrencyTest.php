<?php

namespace Tests\Feature\Admin\Administrators;

use App\Models\Admin\Admin;
use App\Services\Admin\AdminInvitationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdministratorInvitationConcurrencyTest extends TestCase
{
    public function test_innodb_serializes_invitation_issuance_on_target_account(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections contending on the administrator account row.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['database.connections.admin_invite_contender' => array_replace($primary->getConfig(), ['name' => 'admin_invite_contender'])]);
        $contender = DB::connection('admin_invite_contender');
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->assertNotSame($primary->getPdo(), $contender->getPdo());

        $issuer = Admin::factory()->create(['role' => 'super_admin'])->refresh();
        $target = Admin::factory()->create()->refresh();
        $target->twoFactor()->delete();
        $service = app(AdminInvitationService::class);

        try {
            $primary->transaction(function () use ($target, $issuer, $service) {
                $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
                [$first] = $service->issueLocked($locked, $issuer, 'initial_enrollment');
                $this->assertSame($locked->auth_version, $first->auth_version);
                try {
                    DB::setDefaultConnection('admin_invite_contender');
                    DB::transaction(function () use ($target, $issuer, $service) {
                        $other = Admin::query()->lockForUpdate()->findOrFail($target->id);
                        $service->issueLocked($other, $issuer, 'initial_enrollment');
                    });
                    $this->fail('Competing issuance bypassed the administrator row lock.');
                } catch (QueryException $exception) {
                    $this->assertSame(1205, $exception->errorInfo[1]);
                } finally {
                    DB::setDefaultConnection('tests');
                }
            });

            DB::setDefaultConnection('admin_invite_contender');
            DB::transaction(function () use ($target, $issuer, $service) {
                $locked = Admin::query()->lockForUpdate()->findOrFail($target->id);
                $service->issueLocked($locked, $issuer, 'initial_enrollment');
            });
            DB::setDefaultConnection('tests');
            $this->assertSame(1, DB::table('admin_invitations')->where('admin_id', $target->id)
                ->whereNull('revoked_at')->whereNull('consumed_at')->count());
        } finally {
            DB::setDefaultConnection('tests');
            DB::table('admin_invitations')->where('admin_id', $target->id)->delete();
            $target->delete();
            DB::table('admins')->where('id', $issuer->id)->delete();
            DB::purge('admin_invite_contender');
        }
    }
}
