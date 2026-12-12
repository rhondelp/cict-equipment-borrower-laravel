<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\Location;
use App\Models\ReturnLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 32: every item belongs to exactly one laboratory or office and moves
 * only through a logged transfer. Borrows and requests snapshot the location.
 */
class LocationsTest extends TestCase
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

    private function lab(string $name): Location
    {
        return Location::create(['name' => $name, 'type' => 'lab']);
    }

    private function item(Location $location, string $name = 'Projector', int $quantity = 5, array $attrs = []): Equipment
    {
        return Equipment::create($attrs + [
            'equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity,
            'status' => 'Available', 'location_id' => $location->id,
        ]);
    }

    private function loan(Equipment $item, int $quantity = 1, string $status = 'Borrowed'): BorrowTransaction
    {
        $loan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'borrow_date' => today(),
            'return_date' => $status === 'Issued' ? null : today()->addDay(), 'quantity' => $quantity,
            'purpose' => 'Class', 'status' => $status,
        ]);
        $item->reserveStock($quantity);

        return $loan;
    }

    private function transfer(Equipment $item, Location $to, int $quantity, string $reason = 'Moved for networking classes')
    {
        return $this->actingAs($this->admin)->from('/admin/equipment')
            ->post(route('admin.equipment.transfer', $item->id), ['location_id' => $to->id, 'quantity' => $quantity, 'reason' => $reason]);
    }

    public function test_the_migration_seeds_the_cict_office_and_new_equipment_defaults_to_it(): void
    {
        $office = Location::sole();
        $this->assertSame(['CICT Office', 'office'], [$office->name, $office->type]);

        $item = Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 1, 'available_quantity' => 1, 'status' => 'Available']);
        $this->assertSame($office->id, $item->location_id);
    }

    public function test_admins_add_edit_deactivate_and_reactivate_locations(): void
    {
        $this->actingAs($this->admin)->post(route('admin.locations.store'), [
            'name' => 'Computer Laboratory 1', 'type' => 'lab', 'room' => '204', 'custodian_user_id' => $this->admin->id,
        ])->assertSessionHasNoErrors();
        $lab = Location::where('name', 'Computer Laboratory 1')->sole();

        $this->actingAs($this->admin)->post(route('admin.locations.store'), ['name' => 'Computer Laboratory 1', 'type' => 'lab'])
            ->assertSessionHasErrors(['name' => 'A laboratory or office with that name already exists.']);
        $this->actingAs($this->admin)->post(route('admin.locations.store'), ['name' => 'Lab X', 'type' => 'lab', 'custodian_user_id' => $this->student->id])
            ->assertSessionHasErrors('custodian_user_id');

        $this->actingAs($this->admin)->post(route('admin.locations.update', $lab->id), ['name' => 'ComLab 1', 'type' => 'lab', 'room' => '205', 'custodian_user_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(['ComLab 1', '205', null], [$lab->fresh()->name, $lab->fresh()->room, $lab->fresh()->custodian_user_id]);

        $this->actingAs($this->admin)->post(route('admin.locations.deactivate', $lab->id))->assertSessionHas('success');
        $this->assertFalse($lab->fresh()->isActive());
        $this->actingAs($this->admin)->post(route('admin.locations.reactivate', $lab->id))->assertSessionHas('success');
        $this->assertTrue($lab->fresh()->isActive());

        $this->assertSame(
            ['location_added', 'location_updated', 'location_deactivated', 'location_reactivated'],
            ActivityLog::whereIn('type', ['location_added', 'location_updated', 'location_deactivated', 'location_reactivated'])
                ->orderBy('id')->pluck('type')->all()
        );
    }

    public function test_deactivating_is_blocked_while_it_holds_active_equipment(): void
    {
        $lab = $this->lab('Lab 1');
        $item = $this->item($lab);

        $this->actingAs($this->admin)->post(route('admin.locations.deactivate', $lab->id))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'still holds 1 item'));
        $this->assertTrue($lab->fresh()->isActive());

        $item->update(['retired_at' => now()]);
        $this->actingAs($this->admin)->post(route('admin.locations.deactivate', $lab->id))->assertSessionHas('success');
    }

    public function test_the_locations_page_lists_counts_and_only_admins_see_it(): void
    {
        $lab = $this->lab('Lab 1');
        $this->item($lab, 'Projector', 5);
        $this->item($lab, 'Tripod', 2);

        $html = $this->actingAs($this->admin)->get(route('admin.locations'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-location-row="'.$lab->id.'".*?2 items · 7 units/s', $html);
        $this->assertStringContainsString('Laboratories &amp; Offices', $html);

        $this->actingAs($this->student)->get(route('admin.locations'))->assertForbidden();
    }

    public function test_adding_equipment_needs_an_active_location_and_editing_cannot_move_it(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $closed = Location::create(['name' => 'Old Lab', 'type' => 'lab', 'deactivated_at' => now()]);

        $this->actingAs($this->admin)->post('/admin/equipment', ['equipment_name' => 'Router', 'quantity' => 2, 'location_id' => ''])
            ->assertSessionHasErrors(['location_id' => 'Choose the laboratory or office this item belongs to.']);
        $this->actingAs($this->admin)->post('/admin/equipment', ['equipment_name' => 'Router', 'quantity' => 2, 'location_id' => $closed->id])
            ->assertSessionHasErrors(['location_id' => 'Choose an active laboratory or office.']);

        $this->actingAs($this->admin)->post('/admin/equipment', ['equipment_name' => 'Router', 'quantity' => 2, 'location_id' => $lab1->id])
            ->assertSessionHasNoErrors();
        $router = Equipment::where('equipment_name', 'Router')->sole();
        $this->assertSame($lab1->id, $router->location_id);
        $this->assertSame('Lab 1', ActivityLog::where('type', 'equipment_added')->sole()->meta['location']);

        $this->actingAs($this->admin)->post('/admin/equipment/update', [
            'id' => $router->id, 'equipment_name' => 'Router', 'quantity' => 2, 'location_id' => $lab2->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($lab1->id, $router->fresh()->location_id, 'A plain edit must not move the item');
    }

    public function test_transferring_all_units_moves_the_record_and_logs_it(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1, 'Projector', 3);
        $oldLoan = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'borrow_date' => today()->subWeek(),
            'return_date' => today()->subDays(6), 'quantity' => 1, 'purpose' => 'Class', 'status' => 'Returned',
        ]);

        $this->transfer($item, $lab2, 3)->assertSessionHasNoErrors()->assertSessionHas('success', 'Projector moved to Lab 2.');

        $this->assertSame([$lab2->id, 3, 3], [$item->fresh()->location_id, $item->fresh()->quantity, $item->fresh()->available_quantity]);
        $this->assertSame(1, Equipment::count());
        $this->assertSame($lab1->id, $oldLoan->fresh()->location_id, 'Past borrows keep the location they were made in');

        $log = ActivityLog::where('type', 'equipment_transferred')->sole();
        $this->assertSame([3, 'Lab 1', 'Lab 2', 'Moved for networking classes', true],
            [$log->quantity, $log->meta['from'], $log->meta['to'], $log->meta['reason'], $log->meta['whole_record']]);
        $this->assertSame('Equipment', $log->group());
        $this->assertStringContainsString('Moved 3 pc of Projector from Lab 1 to Lab 2', $log->details);
    }

    public function test_transferring_part_creates_a_copy_at_the_target_with_the_specs(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1, 'Projector', 5, [
            'brand' => 'Epson', 'model' => 'EB-X51', 'specifications' => '3,600 lumens', 'category' => 'Projectors',
            'serial_numbers' => "A1\nA2\nA3\nA4\nA5", 'acquisition_cost' => 60000,
        ]);

        $this->transfer($item, $lab2, 2)->assertSessionHasNoErrors();

        $this->assertSame([5 - 2, 3], [$item->fresh()->quantity, $item->fresh()->available_quantity]);
        $copy = Equipment::where('location_id', $lab2->id)->sole();
        $this->assertSame(['Projector', 'Epson', 'EB-X51', '3,600 lumens', 'Projectors', 2, 2, 'Available'],
            [$copy->equipment_name, $copy->brand, $copy->model, $copy->specifications, $copy->category,
                $copy->quantity, $copy->available_quantity, $copy->status]);
        $this->assertNull($copy->serial_numbers, 'Which serials moved is unknown, so none are copied');
        $this->assertNull($copy->acquisition_cost);
        $this->assertSame($copy->id, ActivityLog::where('type', 'equipment_transferred')->sole()->meta['target_equipment_id']);
    }

    public function test_transferring_part_adds_to_a_matching_record_at_the_target(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1, 'Projector', 5, ['brand' => 'Epson', 'model' => 'EB-X51']);
        $match = $this->item($lab2, 'projector', 1, ['brand' => 'EPSON', 'model' => 'eb-x51']);
        $this->item($lab2, 'Projector', 4, ['brand' => 'BenQ']);

        $this->transfer($item, $lab2, 2)->assertSessionHasNoErrors();

        $this->assertSame([3, 3], [$match->fresh()->quantity, $match->fresh()->available_quantity]);
        $this->assertSame(3, Equipment::count());
    }

    public function test_units_out_or_issued_cannot_move(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1, 'Projector', 5);
        $this->loan($item, 2);

        $this->transfer($item, $lab2, 5)->assertSessionHasErrors(['quantity' => 'Only 3 of 5 pc of Projector can move: 2 out with borrowers. Check them in first or move fewer.']);
        $this->transfer($item, $lab2, 4)->assertSessionHasErrors('quantity');
        $this->assertSame([$lab1->id, 5], [$item->fresh()->location_id, $item->fresh()->quantity]);
        $this->assertSame(0, ActivityLog::where('type', 'equipment_transferred')->count());

        $paper = $this->item($lab1, 'Bond paper', 10, ['loan_type' => 'non_returnable']);
        $this->loan($paper, 4, 'Issued');
        $this->transfer($paper, $lab2, 10)->assertSessionHasErrors(['quantity' => 'Only 6 of 10 pc of Bond paper can move: 4 issued. Check them in first or move fewer.']);

        $this->transfer($item, $lab2, 3)->assertSessionHasNoErrors();
        $this->assertSame([2, 0, 'Unavailable'], [$item->fresh()->quantity, $item->fresh()->available_quantity, $item->fresh()->status]);
    }

    public function test_a_transfer_needs_a_reason_a_new_place_and_an_active_item(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1);

        $this->transfer($item, $lab2, 1, '')->assertSessionHasErrors(['reason' => 'Say why the units are moving — it stays in the log.']);
        $this->transfer($item, $lab1, 1)->assertSessionHasErrors(['location_id' => 'Projector is already in Lab 1.']);

        $item->update(['retired_at' => now()]);
        $this->transfer($item, $lab2, 1)->assertSessionHasErrors('quantity');
        $this->assertSame($lab1->id, $item->fresh()->location_id);
    }

    public function test_borrows_and_requests_snapshot_the_location_when_created(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $item = $this->item($lab1);

        $loan = $this->loan($item);
        $request = ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => 1,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Class',
        ]);
        $this->assertSame([$lab1->id, $lab1->id], [$loan->location_id, $request->location_id]);

        $this->transfer($item, $lab2, 4)->assertSessionHasNoErrors();
        $this->assertSame([$lab1->id, $lab1->id], [$loan->fresh()->location_id, $request->fresh()->location_id]);
    }

    public function test_each_list_filters_by_location_and_remembers_it(): void
    {
        $lab1 = $this->lab('Lab 1');
        $lab2 = $this->lab('Lab 2');
        $router = $this->item($lab1, 'Router');
        $scope = $this->item($lab2, 'Oscilloscope');
        foreach ([$router, $scope] as $item) {
            $loan = $this->loan($item);
            ReturnLog::create([
                'borrow_transaction_id' => $loan->id, 'user_id' => $this->admin->id,
                'return_date' => today(), 'condition' => 'Good',
            ]);
            ItemRequest::create([
                'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => 1,
                'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Class',
            ]);
        }

        // Rows only: the New borrow form on Borrow Transactions still offers every item.
        $row = fn (string $name) => '/(data-search|data-sort-name)="[^"]*'.$name.'|<h3[^>]*>'.ucfirst($name).'/i';

        foreach (['/admin/equipment', '/admin/transaction', '/admin/request', '/admin/logs'] as $page) {
            $html = $this->actingAs($this->admin)->get($page.'?location='.$lab1->id)->assertOk()->getContent();
            $this->assertMatchesRegularExpression($row('router'), $html, $page);
            $this->assertDoesNotMatchRegularExpression($row('oscilloscope'), $html, $page.' should hide Lab 2');
            $this->assertMatchesRegularExpression('/<option value="'.$lab1->id.'"\s+selected/', $html, $page);
        }

        $this->assertDoesNotMatchRegularExpression($row('oscilloscope'), $this->actingAs($this->admin)->get('/admin/logs')->getContent(), 'The choice is remembered');

        $this->assertMatchesRegularExpression($row('oscilloscope'), $this->actingAs($this->admin)->get('/admin/transaction?location=0')->getContent(), 'location=0 clears the filter');
        $this->assertMatchesRegularExpression($row('oscilloscope'), $this->actingAs($this->admin)->get('/admin/equipment')->getContent());
    }

    public function test_the_location_shows_beside_the_item_in_the_lists_modal_card_and_slip(): void
    {
        $lab = $this->lab('Lab 1');
        $item = $this->item($lab, 'Router');
        $loan = $this->loan($item);
        ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => 1,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Class',
        ]);
        $tag = '/data-item-location[^>]*>\s*<i[^>]*><\/i>Lab 1/';

        foreach (['/admin/equipment', '/admin/transaction', '/admin/request'] as $page) {
            $this->assertMatchesRegularExpression($tag, $this->actingAs($this->admin)->get($page)->getContent(), $page);
        }
        $this->assertMatchesRegularExpression($tag, $this->actingAs($this->student)->get('/borrower/dashboard')->getContent());
        $this->actingAs($this->student)->get(route('borrower.transaction.receipt', $loan->id))
            ->assertSee('<dd data-slip-location>Lab 1</dd>', false);
    }

    public function test_the_edit_modal_shows_the_location_read_only_with_a_transfer_button(): void
    {
        $lab = $this->lab('Lab 1');
        $this->item($lab, 'Router');

        $html = $this->actingAs($this->admin)->get('/admin/equipment')->getContent();
        $this->assertStringContainsString('data-location-fixed hidden', $html);
        $this->assertStringContainsString('data-transfer-from-edit', $html);
        $this->assertStringContainsString('id="transfer-modal"', $html);
        $this->assertStringContainsString('data-location-name="Lab 1"', $html);
        $this->assertStringContainsString('data-movable="5"', $html);
        $this->assertMatchesRegularExpression('/<select id="equipment-location" name="location_id" required/', $html);
    }
}
