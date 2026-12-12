<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseSixFinanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$cash, $expense] = $this->baseAccounts();

        $this->postJson('/api/v1/journal-entries', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Bad entry',
            'lines' => [
                ['account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 90],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_posted_journal_is_balanced_and_immutable(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$cash, $expense] = $this->baseAccounts();

        $response = $this->postJson('/api/v1/journal-entries', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Office supplies',
            'lines' => [
                ['account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 100],
            ],
        ])->assertCreated();

        $entryId = $response->json('data.id');
        $entry = JournalEntry::query()->with('lines')->findOrFail($entryId);
        $this->assertEquals('posted', $entry->status);
        $this->assertEquals(100.0, (float) $entry->lines->sum('debit'));
        $this->assertEquals(100.0, (float) $entry->lines->sum('credit'));

        $this->expectException(\LogicException::class);
        $entry->update(['memo' => 'tampered']);
    }

    public function test_reversal_creates_linked_mirrored_entry_and_locks_original(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$cash, $expense] = $this->baseAccounts();

        $entry = $this->postJson('/api/v1/journal-entries', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Original',
            'lines' => [
                ['account_id' => $expense->id, 'debit' => 50, 'credit' => 0],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 50],
            ],
        ])->assertCreated()->json('data');

        $reversal = $this->postJson("/api/v1/journal-entries/{$entry['id']}/reverse", [
            'memo' => 'Undo',
        ])->assertCreated()->json('data');

        $this->assertEquals($entry['id'], $reversal['reversal_of_id']);
        $this->assertEquals('posted', $reversal['status']);

        $original = JournalEntry::query()->with('lines')->findOrFail($entry['id']);
        $this->assertEquals('reversed', $original->status);

        $reversalEntry = JournalEntry::query()->with('lines')->findOrFail($reversal['id']);
        $this->assertEquals(50.0, (float) $reversalEntry->lines->sum('debit'));
        $this->assertEquals(50.0, (float) $reversalEntry->lines->sum('credit'));
        $expenseLine = $reversalEntry->lines->firstWhere('account_id', $expense->id);
        $this->assertEquals(0.0, (float) $expenseLine->debit);
        $this->assertEquals(50.0, (float) $expenseLine->credit);
    }

    public function test_expense_pay_posts_balanced_journal_and_transfer_posts_journal(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$cash, $expenseAccount] = $this->baseAccounts();
        $bank = Account::query()->create(['code' => '1002', 'name' => 'Bank', 'type' => 'asset', 'is_active' => true]);

        $expense = $this->postJson('/api/v1/expenses', [
            'account_id' => $expenseAccount->id,
            'paid_from_account_id' => $cash->id,
            'amount' => 75,
            'expense_date' => now()->toDateString(),
            'description' => 'Fuel',
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/expenses/{$expense['id']}/approve")->assertOk();
        $this->postJson("/api/v1/expenses/{$expense['id']}/pay")->assertOk()->assertJsonPath('data.status', 'paid');

        $expenseEntry = JournalEntry::query()->where('reference_type', Expense::class)->where('reference_id', $expense['id'])->with('lines')->first();
        $this->assertNotNull($expenseEntry);
        $this->assertEquals(75.0, (float) $expenseEntry->lines->sum('debit'));
        $this->assertEquals(75.0, (float) $expenseEntry->lines->sum('credit'));

        $transfer = $this->postJson('/api/v1/account-transfers', [
            'from_account_id' => $cash->id,
            'to_account_id' => $bank->id,
            'amount' => 25,
            'transferred_at' => now()->toISOString(),
        ])->assertCreated()->json('data');

        $transferEntry = JournalEntry::query()->where('reference_type', AccountTransfer::class)->where('reference_id', $transfer['id'])->with('lines')->first();
        $this->assertNotNull($transferEntry);
        $this->assertEquals(25.0, (float) $transferEntry->lines->sum('debit'));
        $this->assertEquals(25.0, (float) $transferEntry->lines->sum('credit'));
    }

    /**
     * @return array{0: Account, 1: Account}
     */
    private function baseAccounts(): array
    {
        $cash = Account::query()->create(['code' => '1001', 'name' => 'Cash', 'type' => 'asset', 'is_active' => true]);
        $expense = Account::query()->create(['code' => '5001', 'name' => 'General Expense', 'type' => 'expense', 'is_active' => true]);

        return [$cash, $expense];
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
