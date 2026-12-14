<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 31: brand, model, serial and property numbers, specifications, date acquired,
 * cost and notes on equipment. All optional, none of them touch stock.
 */
class EquipmentDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-12 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function full(array $overrides = []): array
    {
        return $overrides + [
            'equipment_name' => 'Projector',
            'category' => 'Projectors',
            'loan_type' => 'returnable',
            'quantity' => 2,
            'unit' => 'pc',
            'brand' => 'Epson',
            'model' => 'EB-X51',
            'serial_numbers' => "  X51-001  \n\n X51-002\n   \n",
            'property_numbers' => "CICT-PRJ-01\r\nCICT-PRJ-02",
            'specifications' => "3,600 lumens\nHDMI + VGA",
            'date_acquired' => '2026-10-05',
            'acquisition_cost' => '12500',
            'notes' => 'Keep in cabinet B with the remote.',
        ];
    }

    private function item(array $attrs = []): Equipment
    {
        return Equipment::create($attrs + [
            'equipment_name' => 'Projector', 'quantity' => 2, 'available_quantity' => 2, 'status' => 'Available',
        ]);
    }

    public function test_adding_with_every_field_stores_them_cleaned(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', $this->full())
            ->assertRedirect()->assertSessionHas('success', fn ($message) => ! str_contains($message, 'Note:'));

        $item = Equipment::sole();
        $this->assertSame('Epson', $item->brand);
        $this->assertSame('EB-X51', $item->model);
        $this->assertSame("X51-001\nX51-002", $item->serial_numbers, 'Lines are trimmed and blank lines dropped');
        $this->assertSame("CICT-PRJ-01\nCICT-PRJ-02", $item->property_numbers);
        $this->assertSame('2026-10-05', $item->date_acquired->toDateString());
        $this->assertSame('12500.00', $item->acquisition_cost);
        $this->assertSame('Keep in cabinet B with the remote.', $item->notes);
        $this->assertSame('Epson EB-X51', $item->brandModel());
        $this->assertSame([2, 2], [$item->quantity, $item->available_quantity], 'Stock is unaffected');

        $meta = ActivityLog::where('type', 'equipment_added')->sole()->meta;
        $this->assertSame('Epson', $meta['brand']);
        $this->assertSame("X51-001\nX51-002", $meta['serial_numbers']);
        $this->assertSame('2026-10-05', $meta['date_acquired']);
        $this->assertSame('12500.00', $meta['acquisition_cost']);
    }

    public function test_adding_with_only_the_required_fields_leaves_every_detail_empty(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', ['equipment_name' => 'HDMI cable', 'quantity' => 3])
            ->assertRedirect()->assertSessionHasNoErrors();

        $item = Equipment::sole();
        foreach (Equipment::DETAIL_FIELDS as $field) {
            $this->assertNull($item->{$field}, $field.' should be empty');
        }
        $this->assertNull($item->brandModel());
        $this->assertSame([], $item->serialList());
    }

    public function test_editing_changes_details_and_logs_them(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', $this->full());
        $item = Equipment::sole();

        $this->actingAs($this->admin)->post('/admin/equipment/update', $this->full([
            'id' => $item->id, 'brand' => 'BenQ', 'model' => 'MX560', 'notes' => '', 'acquisition_cost' => '13000.50',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('BenQ MX560', $item->brandModel());
        $this->assertNull($item->notes);
        $this->assertSame('13000.50', $item->acquisition_cost);

        $log = ActivityLog::where('type', 'equipment_updated')->sole();
        $this->assertSame(['old' => 'Epson', 'new' => 'BenQ'], $log->meta['changes']['brand']);
        $this->assertSame(['old' => 'Keep in cabinet B with the remote.', 'new' => null], $log->meta['changes']['notes']);
        $this->assertArrayNotHasKey('serial_numbers', $log->meta['changes'], 'Unchanged fields are not logged');
        $this->assertStringContainsString('brand Epson → BenQ', $log->details);
        $this->assertStringContainsString('cost 12500.00 → 13000.50', $log->details);
    }

    public function test_an_edit_that_omits_the_detail_fields_keeps_them(): void
    {
        $item = $this->item(['brand' => 'Epson', 'serial_numbers' => 'X51-001']);

        $this->actingAs($this->admin)->post('/admin/equipment/update', [
            'id' => $item->id, 'equipment_name' => 'Projector', 'quantity' => 2,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Epson', 'X51-001'], [$item->fresh()->brand, $item->fresh()->serial_numbers]);
    }

    public function test_more_serials_than_units_warns_but_saves(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', $this->full(['quantity' => 1]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'Note: 2 serial numbers are listed for 1 unit'));

        $this->assertSame(2, count(Equipment::sole()->serialList()));
    }

    public function test_bad_details_are_refused_with_plain_messages(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', $this->full([
            'date_acquired' => '2027-01-01', 'acquisition_cost' => '-5', 'brand' => str_repeat('a', 101),
        ]))->assertSessionHasErrors([
            'date_acquired' => 'The date acquired cannot be in the future.',
            'acquisition_cost' => 'The cost cannot be negative.',
            'brand' => 'Keep the brand to 100 characters.',
        ]);

        $this->assertSame(0, Equipment::count());
    }

    public function test_the_list_shows_brand_model_and_a_details_view_with_every_field(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipment', $this->full());
        $this->item(['equipment_name' => 'Tripod']);

        $html = $this->actingAs($this->admin)->get('/admin/equipment')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span data-brand-model[^>]*>Epson EB-X51<\/span>/', $html);
        $this->assertSame(1, substr_count($html, 'data-brand-model'), 'An item with no brand or model shows no line');
        $this->assertStringContainsString('id="equipment-details-modal"', $html);
        $this->assertSame(2, substr_count($html, '<template data-equipment-details>'));

        preg_match('/<template data-equipment-details>(.*?)<\/template>/s', $html, $details);
        foreach (['Epson', 'EB-X51', '<li>X51-001</li>', '<li>X51-002</li>', '<li>CICT-PRJ-01</li>',
            '3,600 lumens', 'Oct 5, 2026', '₱12,500.00', 'Keep in cabinet B', 'Projectors', 'Returnable'] as $expected) {
            $this->assertStringContainsString($expected, $details[1]);
        }

        $this->assertStringContainsString('data-serials="X51-001&#10;X51-002"', str_replace("\n", '&#10;', $html));
        $this->assertStringContainsString('data-date-acquired="2026-10-05"', $html);
        $this->assertStringContainsString('name="serial_numbers"', $html);
        $this->assertStringContainsString('data-notes-panel', $html);
    }

    public function test_brand_model_shows_on_the_request_modal_request_card_and_slip(): void
    {
        $item = $this->item(['brand' => 'Epson', 'model' => 'EB-X51']);
        $student = User::factory()->create(['user_type' => 'Student']);

        $dashboard = $this->actingAs($student)->get('/borrower/dashboard')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-request-brand-model>Epson EB-X51</', $dashboard);

        ItemRequest::create([
            'user_id' => $student->id, 'equipment_id' => $item->id, 'quantity' => 1,
            'status' => 'Pending', 'requested_date' => today()->toDateString(), 'remarks' => 'Defense',
        ]);
        $queue = $this->actingAs($this->admin)->get('/admin/request')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-brand-model>Epson EB-X51</', $queue);

        $loan = BorrowTransaction::create([
            'user_id' => $student->id, 'equipment_id' => $item->id, 'borrow_date' => today(),
            'return_date' => today()->addDay(), 'quantity' => 1, 'purpose' => 'Defense', 'status' => 'Borrowed',
        ]);
        $this->actingAs($student)->get(route('borrower.transaction.receipt', $loan->id))
            ->assertOk()->assertSee('<span class="ref">Epson EB-X51</span>', false);
    }

    public function test_the_inventory_report_describes_items_by_name_and_brand_model(): void
    {
        $this->item(['brand' => 'Epson', 'model' => 'EB-X51']);
        $this->item(['equipment_name' => 'HDMI cable', 'description' => '3 m']);
        $this->item(['equipment_name' => 'Tripod']);

        $body = $this->actingAs($this->admin)->get(route('admin.reports.csv', ['report' => 'inventory']))
            ->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_slice(preg_split("/\r\n/", rtrim(substr($body, 3), "\r\n")), 1));

        $this->assertSame(['HDMI cable — 3 m', 'Projector — Epson EB-X51', 'Tripod'], array_column($rows, 2));
    }
}
