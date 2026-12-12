<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\ReturnLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 35: a borrower asks for several items at once; the batch stays together
 * from request to approval, borrow, return and slip. Single items keep batch_code null.
 */
class MultiItemBorrowingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Equipment $projector;

    private Equipment $clicker;

    private Equipment $paper;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin', 'name' => 'Office Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos']);
        $this->projector = $this->item('Projector', 3);
        $this->clicker = $this->item('Clicker', 2, Equipment::LOAN_TIME_LIMITED);
        $this->paper = $this->item('Bond paper', 50, Equipment::LOAN_NON_RETURNABLE);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, int $quantity, string $loanType = Equipment::LOAN_RETURNABLE): Equipment
    {
        return Equipment::create([
            'equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity,
            'status' => 'Available', 'loan_type' => $loanType,
        ]);
    }

    private function requestAll(?array $items = null)
    {
        return $this->actingAs($this->student)->from('/borrower/dashboard')->post(route('borrower.request.store'), [
            'items' => $items ?? [$this->projector->id => 2, $this->clicker->id => 1, $this->paper->id => 10],
            'remarks' => 'Capstone defense in AVR 2',
        ]);
    }

    public function test_a_borrower_requests_three_items_as_one_batch(): void
    {
        $this->requestAll()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Request sent — 3 items (2 × Projector, 1 × Clicker, 10 × Bond paper)'));

        $requests = ItemRequest::orderBy('id')->get();
        $this->assertCount(3, $requests);
        $this->assertSame(1, $requests->pluck('batch_code')->unique()->count());
        $this->assertMatchesRegularExpression('/^B-20261214-0001$/', $requests->first()->batch_code);
        $this->assertSame([2, 1, 10], $requests->pluck('quantity')->all());
        $this->assertSame(['Capstone defense in AVR 2'], $requests->pluck('remarks')->unique()->values()->all());
        $this->assertSame([50, 3, 2], [$this->paper->fresh()->available_quantity, $this->projector->fresh()->available_quantity, $this->clicker->fresh()->available_quantity], 'A request holds nothing');

        $logs = ActivityLog::where('type', 'request_submitted')->get();
        $this->assertCount(3, $logs);
        $this->assertSame([$requests->first()->batch_code], $logs->pluck('meta.batch_code')->unique()->values()->all());
    }

    public function test_the_next_batch_of_the_day_takes_the_next_number(): void
    {
        $this->requestAll();
        $this->actingAs($this->admin)->post('/admin/transaction', [
            'user_id' => $this->student->id,
            'equipment' => [$this->projector->id, $this->paper->id],
            'quantities' => [$this->projector->id => 1, $this->paper->id => 1],
            'borrow_date' => today()->toDateString(), 'return_date' => today()->addDay()->toDateString(),
            'purpose' => 'Seminar',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['B-20261214-0002'], BorrowTransaction::pluck('batch_code')->unique()->values()->all());

        $this->actingAs($this->admin)->post('/admin/transaction', [
            'user_id' => $this->student->id, 'equipment' => [$this->projector->id], 'quantities' => [$this->projector->id => 1],
            'borrow_date' => today()->toDateString(), 'return_date' => today()->addDay()->toDateString(), 'purpose' => 'Solo',
        ]);
        $this->assertNull(BorrowTransaction::latest('id')->first()->batch_code, 'One item is not a batch');
    }

    public function test_one_item_through_the_new_form_is_not_a_batch(): void
    {
        $this->requestAll([$this->projector->id => 1])->assertSessionHasNoErrors();
        $this->assertNull(ItemRequest::sole()->batch_code);
    }

    public function test_too_little_stock_on_one_line_names_it_and_saves_nothing(): void
    {
        $this->requestAll([$this->projector->id => 2, $this->clicker->id => 5])
            ->assertSessionHasErrors(['items.'.$this->clicker->id => 'Only 2 of Clicker are available — please lower the quantity.'])
            ->assertSessionDoesntHaveErrors('items.'.$this->projector->id);
        $this->assertSame(0, ItemRequest::count());

        $html = $this->withSession(['errors' => session('errors')])->actingAs($this->student)
            ->withSession(['_old_input' => ['items' => [$this->clicker->id => 5], 'remarks' => 'x']])
            ->get('/borrower/dashboard')->getContent();
        $this->assertStringContainsString('data-request-item-error', $html);
    }

    public function test_more_than_ten_items_are_refused(): void
    {
        $items = collect(range(1, 11))->mapWithKeys(fn ($i) => [$this->item('Thing '.$i, 1)->id => 1])->all();

        $this->requestAll($items)->assertSessionHasErrors(['items' => 'Ask for at most 10 items in one request.']);
        $this->assertSame(0, ItemRequest::count());
    }

    public function test_approve_all_creates_one_borrow_per_line_with_the_batch_code(): void
    {
        $this->requestAll();
        $code = ItemRequest::first()->batch_code;

        $this->actingAs($this->admin)->from('/admin/request')->post(route('admin.request.batch.approve'), ['batch_code' => $code])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Approved all 3 items for Mia Santos.');

        $loans = BorrowTransaction::orderBy('id')->get();
        $this->assertSame([$code], $loans->pluck('batch_code')->unique()->values()->all());
        $this->assertSame(['Borrowed', 'Borrowed', 'Issued'], $loans->pluck('status')->all());
        $this->assertSame([false, true, false], $loans->pluck('timed')->map(fn ($t) => (bool) $t)->all());
        $this->assertSame([1, 1, 40], [$this->projector->fresh()->available_quantity, $this->clicker->fresh()->available_quantity, $this->paper->fresh()->available_quantity]);
        $this->assertSame(['Approved'], ItemRequest::pluck('status')->unique()->values()->all());
        $this->assertSame([$code], ActivityLog::where('type', 'request_approved')->get()->pluck('meta.batch_code')->unique()->values()->all());
    }

    public function test_approve_all_is_all_or_nothing(): void
    {
        $this->requestAll();
        $code = ItemRequest::first()->batch_code;
        $this->clicker->update(['available_quantity' => 0]);

        $this->actingAs($this->admin)->from('/admin/request')->post(route('admin.request.batch.approve'), ['batch_code' => $code])
            ->assertSessionHasErrors(['batch' => 'Nothing was approved — Clicker ×1: Cannot approve — only 0 of Clicker available and this request needs 1.']);

        $this->assertSame(0, BorrowTransaction::count());
        $this->assertSame(['Pending'], ItemRequest::pluck('status')->unique()->values()->all());
        $this->assertSame([3, 50], [$this->projector->fresh()->available_quantity, $this->paper->fresh()->available_quantity]);
    }

    public function test_lines_can_be_approved_and_declined_one_by_one(): void
    {
        $this->requestAll();
        [$projector, $clicker, $paper] = ItemRequest::orderBy('id')->get()->all();

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $projector->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.request.decline'), ['id' => $clicker->id, 'reason' => 'Clicker is booked for exams'])->assertSessionHasNoErrors();

        $this->assertSame(['Approved', 'Declined', 'Pending'], ItemRequest::orderBy('id')->pluck('status')->all());
        $this->assertSame($projector->batch_code, BorrowTransaction::sole()->batch_code);
        $this->assertSame($clicker->batch_code, ActivityLog::where('type', 'request_declined')->sole()->meta['batch_code']);

        $html = $this->actingAs($this->admin)->get('/admin/request')->getContent();
        $this->assertStringNotContainsString('data-request-batch=', $html, 'One line left is shown as a single card');
        $this->assertStringContainsString('Bond paper', $html);
    }

    public function test_decline_all_needs_a_reason_and_declines_every_line(): void
    {
        $this->requestAll();
        $code = ItemRequest::first()->batch_code;

        $this->actingAs($this->admin)->post(route('admin.request.batch.decline'), ['batch_code' => $code, 'reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post(route('admin.request.batch.decline'), ['batch_code' => $code, 'reason' => 'The AVR is closed that day'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Declined all 3 items.'));

        $this->assertSame(['Declined'], ItemRequest::pluck('status')->unique()->values()->all());
        $this->assertSame(['The AVR is closed that day'], ItemRequest::pluck('decision_reason')->unique()->values()->all());
    }

    public function test_the_admin_queue_shows_one_card_per_batch(): void
    {
        $this->requestAll();
        $code = ItemRequest::first()->batch_code;

        $html = $this->actingAs($this->admin)->get('/admin/request')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-request-batch="'.$code.'"'));
        $this->assertSame(3, substr_count($html, 'data-batch-line='));
        $this->assertStringContainsString('3 items requested together', $html);
        $this->assertStringContainsString('1 of 3 left after approval', $html);
        $this->assertStringContainsString('Approve all', $html);
        $this->assertStringContainsString('data-batch="'.$code.'"', $html);
    }

    public function test_the_borrower_sees_one_waiting_card_and_can_withdraw_one_or_all(): void
    {
        $this->requestAll();
        $code = ItemRequest::first()->batch_code;

        $html = $this->actingAs($this->student)->get('/borrower/dashboard')->getContent();
        $this->assertStringContainsString('3 items requested together', $html);
        $this->assertSame(3, substr_count($html, 'data-request-line'));
        $this->assertStringContainsString(route('borrower.request.batch.destroy', $code), $html);

        $one = ItemRequest::orderBy('id')->first();
        $this->actingAs($this->student)->put(route('borrower.request.update'), ['id' => $one->id, 'quantity' => 3, 'remarks' => 'Capstone'])->assertSessionHasNoErrors();
        $this->assertSame(3, $one->fresh()->quantity);
        $this->actingAs($this->student)->delete(route('borrower.request.destroy', $one->id))->assertSessionHasNoErrors();
        $this->assertSame(2, ItemRequest::count());

        $other = User::factory()->create(['user_type' => 'Student']);
        $this->actingAs($other)->delete(route('borrower.request.batch.destroy', $code))->assertSessionHas('error');
        $this->assertSame(2, ItemRequest::count(), 'Another borrower cannot withdraw it');

        $this->actingAs($this->student)->delete(route('borrower.request.batch.destroy', $code))
            ->assertSessionHas('success', 'Withdrew your request for 2 items.');
        $this->assertSame(0, ItemRequest::count());
        $this->assertSame([$code], ActivityLog::where('type', 'request_cancelled')->get()->pluck('meta.batch_code')->unique()->values()->all());
    }

    public function test_return_all_checks_in_each_row_with_its_own_condition(): void
    {
        $this->requestAll([$this->projector->id => 2, $this->clicker->id => 1]);
        $code = ItemRequest::first()->batch_code;
        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), ['batch_code' => $code]);
        [$projectorLoan, $clickerLoan] = BorrowTransaction::orderBy('id')->get()->all();

        $html = $this->actingAs($this->admin)->get('/admin/transaction')->getContent();
        $this->assertSame(1, substr_count($html, 'data-list-row data-batch="'.$code.'"'), 'One group header');
        $this->assertStringContainsString('Mia Santos · 2 items', $html);
        $this->assertStringContainsString('data-return-all', $html);
        $this->assertStringContainsString('id="loan-'.$projectorLoan->id.'"', $html);

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin.batch'), [
            'batch_code' => $code,
            'items' => [$projectorLoan->id => ['condition' => 'Good'], $clickerLoan->id => ['condition' => 'Damaged', 'remarks' => '']],
        ])->assertSessionHasErrors('items.'.$clickerLoan->id.'.remarks');
        $this->assertSame(0, ReturnLog::count());

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin.batch'), [
            'batch_code' => $code,
            'items' => [$projectorLoan->id => ['condition' => 'Good'], $clickerLoan->id => ['condition' => 'Damaged', 'remarks' => 'Button stuck']],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Checked in all 2 items') && str_contains($m, '1 item logged for follow-up'));

        $this->assertSame(['Returned'], BorrowTransaction::pluck('status')->unique()->values()->all());
        $this->assertSame(['Good', 'Damaged'], ReturnLog::orderBy('id')->pluck('condition')->all());
        $this->assertSame([3, 2], [$this->projector->fresh()->available_quantity, $this->clicker->fresh()->available_quantity]);
        $this->assertSame([$code], ActivityLog::where('type', 'loan_checked_in')->get()->pluck('meta.batch_code')->unique()->values()->all());
    }

    public function test_return_all_refuses_a_stale_list(): void
    {
        $this->requestAll([$this->projector->id => 1, $this->clicker->id => 1]);
        $code = ItemRequest::first()->batch_code;
        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), ['batch_code' => $code]);
        $first = BorrowTransaction::orderBy('id')->first();

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin.batch'), [
            'batch_code' => $code, 'items' => [$first->id => ['condition' => 'Good']],
        ])->assertSessionHasErrors('items');
        $this->assertSame(0, ReturnLog::count());
    }

    public function test_the_slip_lists_every_item_in_the_batch(): void
    {
        $this->requestAll();
        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), ['batch_code' => ItemRequest::first()->batch_code]);
        $loan = BorrowTransaction::orderBy('id')->first();

        $slip = $this->actingAs($this->student)->get(route('borrower.transaction.receipt', $loan->id))->assertOk()->getContent();
        foreach (['Projector × 2', 'Clicker × 1', 'Bond paper × 10'] as $line) {
            $this->assertStringContainsString($line, $slip);
        }
    }

    public function test_old_single_item_rows_still_show_as_before(): void
    {
        $single = BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $this->projector->id, 'borrow_date' => today(),
            'return_date' => today()->addDay(), 'quantity' => 1, 'purpose' => 'Old style', 'status' => 'Borrowed',
        ]);
        ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $this->clicker->id, 'quantity' => 1,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Old request',
        ]);

        $transactions = $this->actingAs($this->admin)->get('/admin/transaction')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div id="loan-'.$single->id.'"\s+data-list-row/', $transactions);
        $this->assertStringNotContainsString('data-batch="', $transactions);

        $queue = $this->actingAs($this->admin)->get('/admin/request')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-request-batch=', $queue);
        $this->assertStringContainsString('Old request', $queue);

        $this->actingAs($this->student)->post(route('borrower.request.store'), [
            'equipment_id' => $this->projector->id, 'quantity' => 1, 'remarks' => 'Legacy form',
        ])->assertSessionHasNoErrors();
        $this->assertNull(ItemRequest::latest('id')->first()->batch_code);
    }
}
