<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\ReturnLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 34: replacing an item keeps the old record and its history (status
 * Replaced, linked to the new record) instead of editing it in place.
 */
class EquipmentReplaceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(int $quantity = 2, array $attrs = []): Equipment
    {
        return Equipment::create($attrs + [
            'equipment_name' => 'Projector', 'quantity' => $quantity, 'available_quantity' => $quantity, 'status' => 'Available',
            'category' => 'Projectors', 'brand' => 'Epson', 'model' => 'EB-X41', 'specifications' => '3,600 lumens',
        ]);
    }

    private function lend(Equipment $item, int $quantity, string $status = 'Borrowed'): BorrowTransaction
    {
        $loan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'borrow_date' => today()->subDay(),
            'return_date' => today()->addDay(), 'quantity' => $quantity, 'purpose' => 'Class', 'status' => $status,
        ]);
        if ($status === 'Borrowed') {
            $item->reserveStock($quantity);
        }

        return $loan;
    }

    private function replace(Equipment $old, array $fields = [])
    {
        return $this->actingAs($this->admin)->from('/admin/equipment')->post(route('admin.equipment.replace', $old->id), $fields + [
            'equipment_name' => 'Projector', 'category' => 'Projectors', 'loan_type' => 'returnable', 'unit' => 'pc',
            'location_id' => $old->location_id, 'brand' => 'Epson', 'model' => 'EB-X51', 'serial_numbers' => "N1\nN2",
            'specifications' => '4,000 lumens', 'quantity' => 2, 'reason' => 'Lamp housing cracked beyond repair',
        ]);
    }

    public function test_replacing_an_item_with_no_loans_keeps_both_records_linked(): void
    {
        $old = $this->item();

        $this->replace($old)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Projector replaced by Projector. The old record keeps its history.');

        $old->refresh();
        $new = Equipment::whereKeyNot($old->id)->sole();
        $this->assertTrue($old->isReplaced());
        $this->assertSame([$new->id, 'Lamp housing cracked beyond repair', Equipment::RETIRE_REPLACED, 'Unavailable'],
            [$old->replaced_by_id, $old->replacement_reason, $old->retire_reason, $old->status]);
        $this->assertNotNull($old->replaced_at);
        $this->assertSame('EB-X41', $old->model, 'The old record is not edited');
        $this->assertSame(['EB-X51', "N1\nN2", 2, 2, 'Available', null], [$new->model, $new->serial_numbers, $new->quantity, $new->available_quantity, $new->status, $new->retired_at]);
        $this->assertSame($old->id, $new->replaces->id);
        $this->assertSame('Replaced', $old->availabilityState()['label']);

        $log = ActivityLog::where('type', 'equipment_replaced')->sole();
        $this->assertSame([$old->id, $new->id, 'Lamp housing cracked beyond repair', 2, true],
            [$log->meta['old_equipment_id'], $log->meta['new_equipment_id'], $log->meta['reason'], $log->quantity, $log->meta['whole_record']]);
        $this->assertSame('Equipment', $log->group());
        $this->assertSame($old->id, ActivityLog::where('type', 'equipment_added')->sole()->meta['replaces_equipment_id']);
    }

    public function test_the_old_loan_history_stays_on_the_old_record(): void
    {
        $old = $this->item();
        $loan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $old->id, 'borrow_date' => today()->subWeek(),
            'return_date' => today()->subDays(6), 'quantity' => 1, 'purpose' => 'Class', 'status' => 'Returned',
        ]);

        $this->replace($old)->assertSessionHasNoErrors();

        $this->assertSame($old->id, $loan->fresh()->equipment_id);
    }

    public function test_units_out_block_a_whole_replacement_but_allow_a_partial_one(): void
    {
        $old = $this->item(5);
        $this->lend($old, 2);

        $this->replace($old)->assertSessionHasErrors(['quantity' => '2 units of Projector are out with borrowers. Check them in first, or replace only the 3 on the shelf.']);
        $this->replace($old, ['replace_units' => 4])->assertSessionHasErrors('replace_units');
        $this->assertSame(1, Equipment::count());

        $this->replace($old, ['replace_units' => 3, 'quantity' => 3])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, '3 pc of Projector replaced by Projector; 2 remain on the old record.'));

        $old->refresh();
        $this->assertFalse($old->isRetired(), 'A partial replacement does not retire the old record');
        $this->assertTrue($old->isPartlyReplaced());
        $this->assertSame([2, 0], [$old->quantity, $old->available_quantity]);
        $this->assertFalse(ActivityLog::where('type', 'equipment_replaced')->sole()->meta['whole_record']);
    }

    public function test_replacing_from_a_damaged_return_log_resolves_the_incident(): void
    {
        $old = $this->item();
        $loan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $old->id, 'borrow_date' => today()->subDays(2),
            'return_date' => today()->subDay(), 'quantity' => 1, 'purpose' => 'Class', 'status' => 'Returned',
        ]);
        $log = ReturnLog::create([
            'borrow_transaction_id' => $loan->id, 'user_id' => $this->admin->id, 'return_date' => today(),
            'condition' => 'Damaged', 'remarks' => 'Cracked lens',
        ]);

        $html = $this->actingAs($this->admin)->get('/admin/logs')->assertOk()->getContent();
        $this->assertStringContainsString('data-resolve-replace', $html);
        $this->assertStringContainsString('&quot;return_log_id&quot;:'.$log->id, $html);
        $this->assertStringContainsString('Damaged on return #'.$log->id.': Cracked lens', $html);
        $this->assertStringContainsString('id="replace-modal"', $html);

        $this->replace($old, ['return_log_id' => $log->id, 'reason' => 'Damaged on return #'.$log->id.': Cracked lens'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'The return incident is marked resolved.'));

        $log->refresh();
        $this->assertTrue($log->isResolved());
        $this->assertStringStartsWith('Replaced by Projector (#', $log->resolution);
        $this->assertSame(1, ActivityLog::where('type', 'return_incident_resolved')->count());
        $this->assertTrue($old->fresh()->isReplaced());
    }

    public function test_a_return_log_for_another_item_is_refused(): void
    {
        $old = $this->item();
        $other = $this->item(1, ['equipment_name' => 'Tripod', 'brand' => null, 'model' => null]);
        $loan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $other->id, 'borrow_date' => today()->subDay(),
            'return_date' => today(), 'quantity' => 1, 'purpose' => 'Class', 'status' => 'Returned',
        ]);
        $log = ReturnLog::create(['borrow_transaction_id' => $loan->id, 'return_date' => today(), 'condition' => 'Damaged']);

        $this->replace($old, ['return_log_id' => $log->id])->assertSessionHasErrors('quantity');
        $this->assertFalse($old->fresh()->isRetired());
    }

    public function test_replaced_items_are_linked_filtered_and_not_lendable(): void
    {
        $old = $this->item();
        $this->replace($old);
        $new = Equipment::whereKeyNot($old->id)->sole();

        $html = $this->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('data-list-chip="replaced"', $html);
        $this->assertMatchesRegularExpression('/data-replaced-link[^>]*>.*?Replaced\s*<a href="[^"]*#equipment-'.$new->id.'"[^>]*>→ Projector<\/a>/s', $html);
        $this->assertMatchesRegularExpression('/data-replaces-link[^>]*>\s*Replaces:\s*<a href="[^"]*#equipment-'.$old->id.'"/s', $html);
        $this->assertMatchesRegularExpression('/id="equipment-'.$old->id.'" data-list-row data-chip="[^"]*replaced/', $html);

        $this->assertFalse(Equipment::lendable()->whereKey($old->id)->exists());
        $this->replace($old)->assertSessionHasErrors('quantity');
        $this->actingAs($this->admin)->post(route('admin.equipment.restore', $old->id))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'was replaced'));
    }

    public function test_the_inventory_report_keeps_replaced_items(): void
    {
        $old = $this->item();
        $this->replace($old, ['equipment_name' => 'Projector (EB-X51)']);

        $body = $this->actingAs($this->admin)->get(route('admin.reports.csv', ['report' => 'inventory']))->streamedContent();
        $rows = array_map('str_getcsv', array_slice(preg_split("/\r\n/", rtrim(substr($body, 3), "\r\n")), 1));
        $statuses = array_column($rows, 3, 2);

        $this->assertSame('Replaced by Projector (EB-X51)', $statuses['Projector — Epson EB-X41']);
        $this->assertSame('Serviceable', $statuses['Projector (EB-X51) — Epson EB-X51']);
    }

    public function test_changing_identity_on_an_item_with_history_needs_confirmation(): void
    {
        $item = $this->item();
        BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'borrow_date' => today()->subWeek(),
            'return_date' => today()->subDays(6), 'quantity' => 1, 'purpose' => 'Class', 'status' => 'Returned',
        ]);
        $edit = fn (array $extra) => $this->actingAs($this->admin)->from('/admin/equipment')->post('/admin/equipment/update', $extra + [
            'id' => $item->id, 'equipment_name' => 'Projector', 'quantity' => 2, 'brand' => 'Epson', 'model' => 'EB-X41',
        ]);

        $edit(['model' => 'EB-X51'])->assertSessionHasErrors(['correction' => 'Changing the brand, model or serial numbers of Projector rewrites its borrow history. Use Replace if it is a different item, or confirm it is just a correction.']);
        $this->assertSame('EB-X41', $item->fresh()->model);

        $edit(['equipment_name' => 'Projector (Epson)'])->assertSessionHasNoErrors();
        $edit(['model' => 'EB-X41A', 'correction_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('EB-X41A', $item->fresh()->model);

        $html = $this->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('data-history="1"', $html);
        $this->assertStringContainsString('Changing these rewrites history. Is this a replacement?', $html);
        $this->assertStringContainsString('data-correction-replace', $html);
    }

    public function test_an_item_without_history_edits_freely(): void
    {
        $item = $this->item();

        $this->actingAs($this->admin)->post('/admin/equipment/update', [
            'id' => $item->id, 'equipment_name' => 'Projector', 'quantity' => 2, 'model' => 'EB-X99',
        ])->assertSessionHasNoErrors();
        $this->assertSame('EB-X99', $item->fresh()->model);
    }

    public function test_the_replace_modal_is_prefilled_from_the_old_item(): void
    {
        $lab = Location::create(['name' => 'Lab 1', 'type' => 'lab']);
        $old = $this->item(3, ['location_id' => $lab->id, 'unit' => 'set']);

        $data = $old->fresh()->replaceDialogData();
        $this->assertSame(['Projector', 'Projectors', 'returnable', 'set', $lab->id, 'Epson', 'EB-X41', '3,600 lumens', 3, 0, 3],
            [$data['name'], $data['category'], $data['loan_type'], $data['unit'], $data['location_id'], $data['brand'],
                $data['model'], $data['specifications'], $data['quantity'], $data['out'], $data['movable']]);
        $this->assertSame(route('admin.equipment.replace', $old->id), $data['url']);

        $html = $this->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('id="replace-modal"', $html);
        $this->assertMatchesRegularExpression('/data-replace-open data-item-id="'.$old->id.'"/', $html);
    }
}
