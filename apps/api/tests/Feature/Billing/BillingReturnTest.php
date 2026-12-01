<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BillingReturnTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(): Workspace
    {
        $owner = User::factory()->create();
        $id = DB::table('workspaces')->insertGetId([
            'owner_id' => $owner->getKey(),
            'public_id' => (string) Str::ulid(),
            'name' => 'Return Workspace',
            'slug' => 'ret-'.strtolower(Str::random(9)),
            'timezone' => 'UTC',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Workspace::query()->findOrFail($id);
    }

    public function test_success_return_redirects_to_web_status_page(): void
    {
        config()->set('app.web_url', 'http://localhost:3000');

        $this->get('/billing/return?tran_id=SC123&result=success')
            ->assertRedirect('http://localhost:3000/app/billing/status?tran_id=SC123&result=success');
    }

    public function test_fail_and_cancel_results_are_preserved(): void
    {
        config()->set('app.web_url', 'https://app.example.test');

        $this->get('/billing/return?tran_id=SC123&result=fail')
            ->assertRedirect('https://app.example.test/app/billing/status?tran_id=SC123&result=fail');

        $this->get('/billing/return?tran_id=SC123&result=cancel')
            ->assertRedirect('https://app.example.test/app/billing/status?tran_id=SC123&result=cancel');
    }

    public function test_unknown_result_defaults_to_success_and_missing_tran_id_is_omitted(): void
    {
        config()->set('app.web_url', 'http://localhost:3000');

        $this->get('/billing/return?result=bogus')
            ->assertRedirect('http://localhost:3000/app/billing/status?result=success');
    }

    public function test_return_route_grants_no_access_and_changes_nothing(): void
    {
        $workspace = $this->createWorkspace();
        config()->set('app.web_url', 'http://localhost:3000');

        $this->get('/billing/return?tran_id=SC123&result=success')->assertRedirect();

        // No subscription, payment or fulfilment was created by the redirect.
        $this->assertSame(0, DB::table('workspace_subscriptions')->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('billing_sslcommerz_payments')->where('workspace_id', $workspace->getKey())->count());
    }
}
