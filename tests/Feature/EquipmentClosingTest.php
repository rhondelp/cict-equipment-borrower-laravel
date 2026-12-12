<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\Location;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 33: an item closes when its balance (quantity − issued) reaches zero,
 * and adding stock matches an existing record instead of duplicating it.
 */
class EquipmentClosingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Location $office;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student']);
        $this->office = Location::sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, int $quantity, string $loanType = 'returnable', array $attrs = []): Equipment
    {
        return Equipment::create($attrs + [
            'equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity,
            'status' => 'Available', 'loan_type' => $loanType,
        ]);
    }

    private function adminBorrow(Equipment $item, int $quantity)
    {
        return $this->actingAs($this->admin)->from('/admin/transaction')->post('/admin/transaction', [
            'user_id' => $this->student->id,
            'equipment' => [$item->id],
            'quantities' => [$item->id => $quantity],
            'borrow_date' => today()->toDateString(),
            'return_date' => today()->addDay()->toDateString(),
            'purpose' => 'Lab work',
        ]);
    }

    private function approve(Equipment $item, int $quantity)
    {
        $request = ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => $quantity,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Lab work',
        ]);

        return $this->actingAs($this->admin)->from('/admin/request')->post(route('admin.request.approve'), ['id' => $request->id]);
    }

    private function add(array $fields)
    {
        return $this->actingAs($this->admin)->from('/admin/equipment')->post('/admin/equipment', $fields + [
            'location_id' => $this->office->id, 'quantity' => 3,
        ]);
    }

    public function test_balance_counts_borrowed_units_but_not_issued_ones(): void
    {
        $projector = $this->item('Projector', 3);
        $this->adminBorrow($projector, 3)->assertSessionHasNoErrors();
        $this->assertSame(3, $projector->fresh()->balance());

        $paper = $this->item('Bond paper', 10, 'non_returnable');
        $this->adminBorrow($paper, 4)->assertSessionHasNoErrors();
        $this->assertSame(6, $paper->fresh()->balance());
    }

    public function test_issuing_until_zero_closes_the_item_and_logs_it(): void
    {
        $paper = $this->item('Bond paper', 5, 'non_returnable');

        $this->approve($paper, 3)->assertSessionHas('success', fn ($m) => ! str_contains($m, 'closed'));
        $this->assertFalse($paper->fresh()->isRetired());

        $this->adminBorrow($paper, 2)->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Bond paper reached zero balance and was closed.'));

        $paper->refresh();
        $this->assertTrue($paper->isClosed());
        $this->assertSame([Equipment::RETIRE_BALANCE_ZERO, 'Unavailable', 0], [$paper->retire_reason, $paper->status, $paper->balance()]);
        $log = ActivityLog::where('type', 'equipment_closed')->sole();
        $this->assertSame(['Equipment', 'Closed', 5], [$log->group(), $log->status_to, $log->quantity]);
    }

    public function test_approving_the_last_units_closes_the_item(): void
    {
        $toner = $this->item('Toner', 2, 'non_returnable');

        $this->approve($toner, 2)->assertSessionHas('success', fn ($m) => str_contains($m, 'Toner reached zero balance and was closed.'));
        $this->assertTrue($toner->fresh()->isClosed());
    }

    public function test_lending_out_every_unit_of_a_returnable_item_does_not_close_it(): void
    {
        $projector = $this->item('Projector', 2);
        $this->adminBorrow($projector, 2)->assertSessionHasNoErrors();

        $projector->refresh();
        $this->assertFalse($projector->isRetired());
        $this->assertSame([0, 2], [$projector->available_quantity, $projector->balance()]);
        $this->assertSame(0, ActivityLog::where('type', 'equipment_closed')->count());
    }

    public function test_lowering_quantity_on_edit_to_the_issued_count_closes_it(): void
    {
        $paper = $this->item('Bond paper', 10, 'non_returnable');
        $this->adminBorrow($paper, 4);

        $this->actingAs($this->admin)->from('/admin/equipment')->post('/admin/equipment/update', [
            'id' => $paper->id, 'equipment_name' => 'Bond paper', 'quantity' => 4,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'reached zero balance and was closed'));

        $this->assertTrue($paper->fresh()->isClosed());
    }

    public function test_closed_items_are_hidden_from_pickers_and_labelled_in_the_list(): void
    {
        $paper = $this->item('Bond paper', 1, 'non_returnable');
        $this->adminBorrow($paper, 1);

        $list = $this->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('Closed — zero balance', $list);

        $this->assertDoesNotMatchRegularExpression('/name="equipment_id" value="'.$paper->id.'"/',
            $this->actingAs($this->student)->get('/borrower/dashboard')->getContent());
        $this->assertDoesNotMatchRegularExpression('/<option[^>]*value="'.$paper->id.'"[^>]*>\s*Bond paper/',
            $this->actingAs($this->admin)->get('/admin/transaction')->getContent());
    }

    public function test_the_inventory_report_hides_closed_items_unless_asked(): void
    {
        $paper = $this->item('Bond paper', 1, 'non_returnable');
        $this->adminBorrow($paper, 1);
        $this->item('Projector', 2);
        $csv = fn (array $query = []) => array_map('str_getcsv', array_slice(preg_split("/\r\n/", rtrim(substr(
            $this->actingAs($this->admin)->get(route('admin.reports.csv', ['report' => 'inventory'] + $query))->streamedContent(), 3), "\r\n")), 1));

        $this->assertSame(['Projector'], array_column($csv(), 2));
        $rows = $csv(['show_closed' => '1']);
        $this->assertSame(['Bond paper', 'Projector'], array_column($rows, 2));
        $this->assertSame('Closed — zero balance', $rows[0][3]);
        $this->assertStringContainsString('name="show_closed"', $this->actingAs($this->admin)->get(route('admin.reports', ['report' => 'inventory']))->getContent());
    }

    public function test_adding_a_duplicate_asks_first_ignoring_case_and_spaces(): void
    {
        $existing = $this->item('Projector', 5, 'returnable', ['brand' => 'Epson', 'model' => 'EB-X51']);

        $this->add(['equipment_name' => ' projector ', 'brand' => 'EPSON', 'model' => 'EB- X51'])
            ->assertRedirect('/admin/equipment')
            ->assertSessionHas('equipment_match', fn ($m) => $m['id'] === $existing->id && $m['balance'] === 5);
        $this->assertSame(1, Equipment::count());

        $html = $this->withSession(['equipment_match' => ['id' => $existing->id]])->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('This item already exists', $html);
        $this->assertStringContainsString('value="restock"', $html);

        $this->add(['equipment_name' => 'Projector', 'brand' => 'Epson', 'model' => 'EB-X52'])->assertSessionMissing('equipment_match');
        $this->assertSame(2, Equipment::count(), 'A different model is not a match');
    }

    public function test_add_to_existing_raises_the_quantity_and_logs_a_restock(): void
    {
        $existing = $this->item('Projector', 5, 'returnable', ['brand' => 'Epson', 'model' => 'EB-X51']);

        $this->add(['equipment_name' => 'Projector', 'brand' => 'Epson', 'model' => 'EB-X51', 'quantity' => 2,
            'match_action' => 'restock', 'match_id' => $existing->id])
            ->assertSessionHas('success', 'Added 2 pc to the existing Projector — balance now 7.');

        $this->assertSame([7, 7], [$existing->fresh()->quantity, $existing->fresh()->available_quantity]);
        $this->assertSame(1, Equipment::count());
        $log = ActivityLog::where('type', 'equipment_restocked')->sole();
        $this->assertSame([2, 5, 7, false], [$log->quantity, $log->meta['balance_before'], $log->meta['balance_after'], $log->meta['reopened']]);
    }

    public function test_create_separate_record_needs_a_reason(): void
    {
        $existing = $this->item('Projector', 5, 'returnable', ['brand' => 'Epson', 'model' => 'EB-X51']);
        $fields = ['equipment_name' => 'Projector', 'brand' => 'Epson', 'model' => 'EB-X51', 'match_action' => 'separate'];

        $this->add($fields + ['separate_reason' => ''])
            ->assertSessionHasErrors('separate_reason')->assertSessionHas('equipment_match');
        $this->assertSame(1, Equipment::count());

        $this->add($fields + ['separate_reason' => 'Separate property card for the capstone lab'])->assertSessionHasNoErrors();
        $this->assertSame(2, Equipment::count());
        $meta = ActivityLog::where('type', 'equipment_added')->latest('id')->first()->meta;
        $this->assertSame([$existing->id, 'Separate property card for the capstone lab'], [$meta['separate_from_equipment_id'], $meta['separate_reason']]);
    }

    public function test_restocking_a_closed_item_reopens_it(): void
    {
        $paper = $this->item('Bond paper', 2, 'non_returnable');
        $this->adminBorrow($paper, 2);
        $this->assertTrue($paper->fresh()->isClosed());

        $this->add(['equipment_name' => 'Bond paper', 'quantity' => 10])
            ->assertSessionHas('equipment_match', fn ($m) => $m['id'] === $paper->id && $m['closed'] === true && $m['balance'] === 0);

        $this->add(['equipment_name' => 'Bond paper', 'quantity' => 10, 'match_action' => 'restock', 'match_id' => $paper->id])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'It was closed and is open again.'));

        $paper->refresh();
        $this->assertFalse($paper->isRetired());
        $this->assertNull($paper->retire_reason);
        $this->assertSame([12, 10, 10, 'Available'], [$paper->quantity, $paper->available_quantity, $paper->balance(), $paper->status]);
        $this->assertTrue(ActivityLog::where('type', 'equipment_restocked')->sole()->meta['reopened']);
    }

    public function test_a_manually_retired_item_is_not_a_match_and_manual_retire_records_its_reason(): void
    {
        $old = $this->item('Projector', 1);
        $this->actingAs($this->admin)->post(route('admin.equipment.retire', $old->id))->assertSessionHas('success');
        $this->assertSame(Equipment::RETIRE_MANUAL, $old->fresh()->retire_reason);
        $this->assertStringContainsString('Retired', $old->fresh()->availabilityState()['label']);

        $this->add(['equipment_name' => 'Projector'])->assertSessionMissing('equipment_match');
        $this->assertSame(2, Equipment::count());

        $this->actingAs($this->admin)->post(route('admin.equipment.restore', $old->id));
        $this->assertNull($old->fresh()->retire_reason);
    }

    public function test_a_closed_item_with_nothing_left_cannot_be_restored(): void
    {
        $paper = $this->item('Bond paper', 1, 'non_returnable');
        $this->adminBorrow($paper, 1);

        $this->actingAs($this->admin)->post(route('admin.equipment.restore', $paper->id))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Add stock to it'));
        $this->assertTrue($paper->fresh()->isClosed());
    }

    public function test_the_migration_marks_existing_retired_rows_manual(): void
    {
        $migration = require database_path('migrations/2026_12_12_140000_add_retire_reason_to_equipment.php');
        $migration->down();
        $retired = $this->item('Old projector', 1, 'returnable', ['retired_at' => now()]);
        $active = $this->item('Projector', 1);

        $migration->up();

        $this->assertSame(['manual', null], [$retired->fresh()->retire_reason, $active->fresh()->retire_reason]);
    }

    public function test_transfer_uses_find_match_and_reopens_a_closed_target(): void
    {
        $lab = Location::create(['name' => 'Lab 1', 'type' => 'lab']);
        $source = $this->item('Bond paper', 10, 'non_returnable');
        $target = $this->item('bond  PAPER', 1, 'non_returnable', ['location_id' => $lab->id]);
        BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $target->id, 'borrow_date' => today(),
            'quantity' => 1, 'purpose' => 'Lab', 'status' => 'Issued',
        ]);
        $target->update(['available_quantity' => 0]);
        $target->closeIfDepleted();
        $this->assertTrue($target->fresh()->isClosed());

        $this->actingAs($this->admin)->from('/admin/equipment')->post(route('admin.equipment.transfer', $source->id), [
            'location_id' => $lab->id, 'quantity' => 4, 'reason' => 'Lab restock',
        ])->assertSessionHasNoErrors();

        $target->refresh();
        $this->assertFalse($target->isRetired());
        $this->assertSame([5, 4, 4], [$target->quantity, $target->available_quantity, $target->balance()]);
        $this->assertSame(2, Equipment::count());
    }
}
