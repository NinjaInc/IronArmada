<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\AdminAuditLog;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for the Admin Health Dashboard, automatic admin audit logging, and production gating of
 * developer shortcuts and player impersonation.
 */
class AdminDashboardTest extends IsolatedAccountTestCase
{
    private function makeCurrentUserAdmin(): void
    {
        $authUser = auth()->user();
        if ($authUser === null) {
            $this->fail('Not authenticated.');
        }

        $this->artisan('ogamex:admin:assign-role', ['username' => $authUser->username]);
    }

    public function testNormalUserCannotAccessDashboard(): void
    {
        $authUser = auth()->user();
        if ($authUser === null) {
            $this->fail('Not authenticated.');
        }
        $this->artisan('ogamex:admin:remove-role', ['username' => $authUser->username]);

        $this->get('/admin/dashboard')->assertRedirect('/overview');
    }

    public function testAdminDashboardDisplaysHealthAndSchedulerStatus(): void
    {
        $this->makeCurrentUserAdmin();

        $settings = resolve(SettingsService::class);
        $settings->set('scheduler_last_heartbeat_at', (int)Date::now()->timestamp - 15);

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Admin Dashboard')
            ->assertSee('Healthy');

        // Stale heartbeat (> 180s ago) switches the badge to Stale.
        $settings->set('scheduler_last_heartbeat_at', (int)Date::now()->timestamp - 600);
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Stale');
    }

    public function testAdminWriteActionsAreAuditedAndRedactSecrets(): void
    {
        $this->makeCurrentUserAdmin();
        AdminAuditLog::query()->delete();

        $this->post('/admin/bots/global', [
            'bots_enabled' => 1,
            'bots_colonise_enabled' => 1,
            'bots_raid_enabled' => 1,
            'discord_webhook_url' => 'https://discord.com/api/webhooks/111/super-secret',
        ])->assertRedirect('/admin/bots');

        $entry = AdminAuditLog::orderByDesc('id')->first();
        $this->assertNotNull($entry);
        $this->assertSame('admin.bots.global', $entry->action);
        $this->assertSame('POST', $entry->method);
        $this->assertStringContainsString('bots_enabled=1', (string)$entry->summary);
        $this->assertStringContainsString('discord_webhook_url=[redacted]', (string)$entry->summary);
        $this->assertStringNotContainsString('super-secret', (string)$entry->summary);

        // The recorded entry is visible on the dashboard.
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('admin.bots.global');
    }

    public function testFailedJobsCanBeFlushedFromDashboard(): void
    {
        $this->makeCurrentUserAdmin();

        DB::table('failed_jobs')->insert([
            'uuid' => '00000000-0000-0000-0000-000000000001',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => "RuntimeException: Boom\n#0 /var/www/app/Test.php(1)",
            'failed_at' => Date::now(),
        ]);

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('RuntimeException: Boom');

        $this->post('/admin/dashboard/flush-failed-jobs')
            ->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function testDeveloperShortcutsAndImpersonationAreBlockedWhenDisabled(): void
    {
        $this->makeCurrentUserAdmin();

        // Enabled in testing by default.
        $this->get('/admin/developer-shortcuts')->assertOk();

        // Disabled (as in production unless ADMIN_DEV_SHORTCUTS=true): blocked with 403 and hidden in menu.
        config(['app.admin_dev_shortcuts' => false]);

        $this->get('/admin/developer-shortcuts')->assertForbidden();
        $this->post('/admin/developer-shortcuts/impersonate', ['username' => 'anyone'])->assertForbidden();
        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertDontSee('Developer shortcuts');
    }
}
