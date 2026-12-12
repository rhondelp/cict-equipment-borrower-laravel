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
 * Prompt 37: the admin sees exactly which item a request is for, and records which
 * units (serial/property numbers) were handed over.
 */
class ReleasedUnitsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Location $lab;

    private Equipment $camera;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        config(['office.loan_days' => 1]);
        $this->admin = User::factory()->create(['user_type' => 'Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos']);
        $this->lab = Location::create(['name' => 'Lab 2', 'type' => 'lab']);
        $this->camera = Equipment::create([
            'equipment_name' => 'Camera', 'brand' => 'Canon', 'model' => 'EOS 1500D', 'category' => 'Cameras',
            'quantity' => 3, 'available_quantity' => 3, 'status' => 'Available', 'location_id' => $this->lab->id,
            'serial_numbers' => "SN-1234\nSN-1235\nSN-1236", 'property_numbers' => 'CICT-CAM-01',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(Equipment $item, int $quantity = 2, ?string $batch = null): ItemRequest
    {
        return ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => $quantity,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Photo walk for the capstone', 'batch_code' => $batch,
        ]);
    }

    public function test_the_request_card_identifies_the_exact_item(): void
    {
        $this->request($this->camera);

        $html = $this->actingAs($this->admin)->get('/admin/request')->assertOk()->getContent();
        $facts = preg_replace('/\s+/', ' ', strip_tags(substr($html, strpos($html, 'data-line-facts'))));

        foreach (['Brand / model: Canon EOS 1500D', 'Category: Cameras', 'Laboratory / office: Lab 2', 'Borrow type: Returnable',
            'Quantity: 2 pc', 'Stock now: 3 of 3 on the shelf', 'After approval: 1 of 3 on the shelf',
            'Serial no(s). on record: SN-1234, SN-1235, SN-1236', 'Property no(s). on record: CICT-CAM-01'] as $fact) {
            $this->assertStringContainsString($fact, $facts);
        }
        $this->assertStringContainsString('Purpose:</span> Photo walk for the capstone', $html);
        $this->assertStringContainsString('data-released-chip="SN-1235"', $html);
        $this->assertStringContainsString('data-released-chip="CICT-CAM-01"', $html);
        $this->assertMatchesRegularExpression('/name="released_units"[^>]*form="approve-\d+"/s', $html);
        preg_match('/data-confirm-lines="([^"]+)"/', $html, $confirm);
        $this->assertSame('2 pc × Camera (Canon EOS 1500D) — Lab 2 — due Dec 15', json_decode(html_entity_decode($confirm[1]), true)[0]['text']);
    }

    public function test_the_dialog_line_follows_the_borrow_type(): void
    {
        $clicker = Equipment::create(['equipment_name' => 'Clicker', 'quantity' => 1, 'available_quantity' => 1,
            'status' => 'Available', 'loan_type' => Equipment::LOAN_TIME_LIMITED, 'location_id' => $this->lab->id]);
        $paper = Equipment::create(['equipment_name' => 'Bond paper', 'unit' => 'ream', 'quantity' => 5, 'available_quantity' => 5,
            'status' => 'Available', 'loan_type' => Equipment::LOAN_NON_RETURNABLE]);

        $this->assertSame('1 pc × Clicker — Lab 2 — due Dec 14, 11:00 AM', $this->request($clicker, 1)->approvalLine());
        $this->assertSame('2 ream × Bond paper — CICT Office — issued, not due back', $this->request($paper)->approvalLine());
    }

    public function test_approving_one_request_records_the_units_released(): void
    {
        $request = $this->request($this->camera);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id, 'released_units' => " SN-1234, SN-1235 \nSN-1234"])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => ! str_contains($m, 'Note:'));

        $loan = BorrowTransaction::sole();
        $this->assertSame("SN-1234\nSN-1235", $loan->released_units);
        $this->assertSame(['SN-1234', 'SN-1235'], $loan->releasedList());
        $this->assertSame("SN-1234\nSN-1235", ActivityLog::where('type', 'loan_created')->sole()->meta['released_units']);
        $this->assertSame(1, $this->camera->fresh()->available_quantity, 'Stock logic is unchanged');
    }

    public function test_released_units_are_optional(): void
    {
        $request = $this->request($this->camera);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => ! str_contains($m, 'Note:'));
        $this->assertNull(BorrowTransaction::sole()->released_units);
    }

    public function test_a_count_that_differs_from_the_quantity_warns_but_approves(): void
    {
        $request = $this->request($this->camera);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id, 'released_units' => 'SN-1234'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Note: 1 unit noted for 2 pc of Camera — check the list.'));
        $this->assertSame('Approved', $request->fresh()->status);
    }

    public function test_no_warning_for_an_item_without_serials_on_record(): void
    {
        $tripod = Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 2, 'available_quantity' => 2, 'status' => 'Available']);
        $request = $this->request($tripod);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id, 'released_units' => 'T-1'])
            ->assertSessionHas('success', fn ($m) => ! str_contains($m, 'Note:'));
        $this->assertSame('T-1', BorrowTransaction::sole()->released_units);
    }

    public function test_approve_all_records_units_per_line(): void
    {
        $tripod = Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 2, 'available_quantity' => 2, 'status' => 'Available']);
        $cameraLine = $this->request($this->camera, 2, 'B-20261214-0001');
        $tripodLine = $this->request($tripod, 1, 'B-20261214-0001');

        $html = $this->actingAs($this->admin)->get('/admin/request')->getContent();
        $this->assertMatchesRegularExpression('/name="released\['.$cameraLine->id.'\]"[^>]*form="approve-all-B-20261214-0001"/s', $html);
        $this->assertStringContainsString('data-copy-released="'.$tripodLine->id.'"', $html);

        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), [
            'batch_code' => 'B-20261214-0001',
            'released' => [$cameraLine->id => 'SN-1235, SN-1236', $tripodLine->id => ''],
        ])->assertSessionHasNoErrors();

        $this->assertSame(["SN-1235\nSN-1236", null], BorrowTransaction::orderBy('id')->pluck('released_units')->all());
    }

    public function test_admin_add_transaction_records_units(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/transaction')->getContent();
        $this->assertMatchesRegularExpression('/name="released\['.$this->camera->id.'\]"[^>]*disabled/s', $html);

        $this->actingAs($this->admin)->post('/admin/transaction', [
            'user_id' => $this->student->id,
            'equipment' => [$this->camera->id], 'quantities' => [$this->camera->id => 2],
            'released' => [$this->camera->id => 'SN-1234'],
            'borrow_date' => today()->toDateString(), 'return_date' => today()->addDay()->toDateString(), 'purpose' => 'Event',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Note: 1 unit noted for 2 pc of Camera'));

        $this->assertSame('SN-1234', BorrowTransaction::sole()->released_units);
    }

    public function test_released_units_show_on_the_row_the_check_in_form_and_the_slip(): void
    {
        $request = $this->request($this->camera);
        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id, 'released_units' => 'SN-1234, SN-1235']);
        $loan = BorrowTransaction::sole();

        $html = $this->actingAs($this->admin)->get('/admin/transaction')->getContent();
        $this->assertMatchesRegularExpression('/data-released-units>\s*Units released: <span class="font-mono">SN-1234, SN-1235<\/span>/', $html);
        $this->assertStringContainsString('data-expected="Expected back: SN-1234, SN-1235"', $html);
        $this->assertStringContainsString('data-checkin-expected', $html);

        $this->actingAs($this->student)->get(route('borrower.transaction.receipt', $loan->id))
            ->assertOk()->assertSee('<dd data-slip-units>SN-1234, SN-1235</dd>', false);
    }

    public function test_return_all_lists_what_is_expected_back(): void
    {
        $tripod = Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 2, 'available_quantity' => 2, 'status' => 'Available']);
        $this->request($this->camera, 1, 'B-20261214-0001');
        $this->request($tripod, 1, 'B-20261214-0001');
        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), [
            'batch_code' => 'B-20261214-0001', 'released' => [ItemRequest::first()->id => 'SN-1236'],
        ]);

        $html = $this->actingAs($this->admin)->get('/admin/transaction')->getContent();
        $this->assertStringContainsString('&quot;expected&quot;:&quot;Expected back: SN-1236&quot;', $html);
        $this->assertStringContainsString('data-line-expected', $html);
    }
}
