<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeAdvanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function makeUser(string $suffix, array $permissions): User
    {
        $user = User::factory()->create(['email' => "adv-{$suffix}@example.com"]);
        $role = Role::query()->create(['name' => "ADV {$suffix}", 'slug' => "adv-{$suffix}"]);
        foreach ($permissions as $name) {
            $perm = Permission::query()->firstOrCreate(['name' => $name], ['group' => 'test']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeEmployee(string $name = 'Ali Khan'): Employee
    {
        return Employee::query()->create([
            'employee_no' => 'EMP-'.uniqid(),
            'name' => $name,
            'is_active' => true,
        ]);
    }

    public function test_advance_is_recorded_as_employee_receivable_and_recovery_settles_balance(): void
    {
        $user = $this->makeUser('manager', ['employees.manage', 'reports.view']);
        $employee = $this->makeEmployee();

        $create = $this->actingAs($user)->postJson('/api/v1/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => now()->toDateString(),
            'amount' => 5000,
            'reference' => 'Cash advance',
            'notes' => 'Travel advance',
        ]);
        $create->assertCreated()->assertJsonPath('data.status', 'open');
        $id = $create->json('data.id');

        $this->assertDatabaseHas('employee_advances', [
            'id' => $id,
            'employee_id' => $employee->id,
            'amount' => 5000,
            'recovered_amount' => 0,
            'balance' => 5000,
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee_advance.created']);

        $partial = $this->actingAs($user)->postJson("/api/v1/employee-advances/{$id}/recoveries", [
            'recovery_date' => now()->toDateString(),
            'amount' => 2000,
            'type' => 'deduction',
            'reference' => 'Salary deduction',
        ]);
        $partial->assertCreated()
            ->assertJsonPath('data.status', 'partially_settled')
            ->assertJsonPath('data.balance', '3000.00')
            ->assertJsonPath('data.recovered_amount', '2000.00');
        $this->assertDatabaseHas('employee_advance_deductions', [
            'employee_advance_id' => $id,
            'amount' => 2000,
            'type' => 'deduction',
        ]);

        $over = $this->actingAs($user)->postJson("/api/v1/employee-advances/{$id}/recoveries", [
            'recovery_date' => now()->toDateString(),
            'amount' => 3500,
            'type' => 'repayment',
        ]);
        $over->assertStatus(422);

        $final = $this->actingAs($user)->postJson("/api/v1/employee-advances/{$id}/recoveries", [
            'recovery_date' => now()->toDateString(),
            'amount' => 3000,
            'type' => 'repayment',
        ]);
        $final->assertCreated()
            ->assertJsonPath('data.status', 'settled')
            ->assertJsonPath('data.balance', '0.00');

        $advance = EmployeeAdvance::query()->findOrFail($id);
        $this->assertSame(2, $advance->deductions()->count());
        $this->assertEquals(5000.0, (float) $advance->recovered_amount);
        $this->assertEquals(0.0, (float) $advance->balance);
    }

    public function test_advance_with_recoveries_cannot_be_cancelled_and_authorization_is_enforced(): void
    {
        $manager = $this->makeUser('manager2', ['employees.manage']);
        $viewer = $this->makeUser('viewer', ['reports.view']);
        $employee = $this->makeEmployee('Sara');

        $this->actingAs($viewer)->postJson('/api/v1/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => now()->toDateString(),
            'amount' => 1000,
        ])->assertForbidden();

        $create = $this->actingAs($manager)->postJson('/api/v1/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => now()->toDateString(),
            'amount' => 1000,
        ])->assertCreated();
        $id = $create->json('data.id');

        $this->actingAs($manager)->postJson("/api/v1/employee-advances/{$id}/recoveries", [
            'recovery_date' => now()->toDateString(),
            'amount' => 100,
            'type' => 'deduction',
        ])->assertCreated();

        $this->actingAs($manager)->postJson("/api/v1/employee-advances/{$id}/cancel", [
            'reason' => 'No longer needed',
        ])->assertStatus(422);

        $this->assertDatabaseHas('employee_advances', ['id' => $id, 'status' => 'partially_settled']);
    }

    public function test_unrecovered_advance_can_be_cancelled_and_summary_reports_outstanding(): void
    {
        $manager = $this->makeUser('manager3', ['employees.manage', 'reports.view']);
        $employee = $this->makeEmployee('Bilal');

        $keep = $this->actingAs($manager)->postJson('/api/v1/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => now()->toDateString(),
            'amount' => 1500,
        ])->assertCreated()->json('data.id');

        $drop = $this->actingAs($manager)->postJson('/api/v1/employee-advances', [
            'employee_id' => $employee->id,
            'advance_date' => now()->toDateString(),
            'amount' => 800,
        ])->assertCreated()->json('data.id');

        $this->actingAs($manager)->postJson("/api/v1/employee-advances/{$drop}/cancel", [
            'reason' => 'Duplicate entry',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');

        $summary = $this->actingAs($manager)->getJson('/api/v1/employee-advances/summary')->assertOk();
        $this->assertSame(1, $summary->json('data.0.advance_count'));
        $this->assertEquals(1500, (float) $summary->json('data.0.outstanding_balance'));
        $this->assertEquals(1500, (float) $summary->json('total_outstanding'));

        $report = $this->actingAs($manager)->getJson('/api/v1/reports/employee-advances?status=open')->assertOk();
        $this->assertEquals(1500, (float) $report->json('data.total_outstanding'));
        $this->assertSame(1, count($report->json('data.rows')));

        $this->assertDatabaseHas('employee_advances', ['id' => $keep, 'status' => 'open']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee_advance.cancelled']);
    }
}
