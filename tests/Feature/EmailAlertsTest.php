<?php

namespace Tests\Feature;

use App\Mail\Alerts\BorrowRecorded;
use App\Mail\Alerts\ItemClosed;
use App\Mail\Alerts\ItemReplaced;
use App\Mail\Alerts\LowBalance;
use App\Mail\Alerts\RequestApproved;
use App\Mail\Alerts\RequestDeclined;
use App\Mail\Alerts\RequestSubmitted;
use App\Mail\Alerts\ReturnIncident;
use App\Mail\Alerts\ReturnRecorded;
use App\Mail\Alerts\ReturnReminder;
use App\Models\ActivityLog;
use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Prompt 40: automatic email alerts. Every mail is queued after the action commits and goes
 * through App\Support\Alerts::send(), so a mail problem never blocks or undoes the action.
 */
class EmailAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin', 'name' => 'Office Admin', 'email' => 'admin@nmsc.edu.ph']);
        $this->student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos', 'email' => 'mia@nmsc.edu.ph']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, int $quantity, string $loanType = Equipment::LOAN_RETURNABLE, array $extra = []): Equipment
    {
        return Equipment::create($extra + [
            'equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity,
            'status' => 'Available', 'loan_type' => $loanType,
        ]);
    }

    private function pending(Equipment $item, int $quantity = 1, ?string $batch = null): ItemRequest
    {
        return ItemRequest::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'quantity' => $quantity,
            'status' => 'Pending', 'requested_date' => today(), 'remarks' => 'Lab exercise', 'batch_code' => $batch,
        ]);
    }

    private function lend(Equipment $item, int $quantity): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->from('/admin/transaction')->post(route('admin.transaction.store'), [
            'user_id' => $this->student->id, 'equipment' => [$item->id], 'quantities' => [$item->id => $quantity],
            'borrow_date' => '2026-12-14', 'return_date' => '2026-12-15', 'purpose' => 'Class demo',
        ]);
    }

    /* ---- Requests --------------------------------------------------------- */

    public function test_a_new_request_emails_every_active_admin_after_commit(): void
    {
        Mail::fake();
        $second = User::factory()->create(['user_type' => 'Admin', 'email' => 'second@nmsc.edu.ph']);
        User::factory()->create(['user_type' => 'Admin', 'email' => 'gone@nmsc.edu.ph', 'deactivated_at' => now()]);
        $projector = $this->item('Projector', 3, extra: ['brand' => 'Epson', 'model' => 'EB-X06']);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['equipment_id' => $projector->id, 'quantity' => 2, 'remarks' => 'Thesis defense'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(RequestSubmitted::class, 2);
        Mail::assertQueued(RequestSubmitted::class, fn ($mail) => $mail->hasTo($this->admin->email)
            && $mail->afterCommit === true
            && $mail->subjectLine() === 'New request from Mia Santos'
            && $mail->data['lines'] === ['2 pc × Projector (Epson EB-X06) — CICT Office']
            && $mail->data['purpose'] === 'Thesis defense');
        Mail::assertQueued(RequestSubmitted::class, fn ($mail) => $mail->hasTo($second->email));
        Mail::assertNotQueued(RequestSubmitted::class, fn ($mail) => $mail->hasTo('gone@nmsc.edu.ph'));
    }

    public function test_office_alert_emails_replaces_the_admin_accounts_and_bad_addresses_are_skipped(): void
    {
        Mail::fake();
        config(['office.alerts.admin_emails' => ['custodian@nmsc.edu.ph', 'not-an-address', 'CUSTODIAN@nmsc.edu.ph']]);
        $a = $this->item('Projector', 3);
        $b = $this->item('Clicker', 3);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['items' => [$a->id => 1, $b->id => 1], 'remarks' => 'Two things'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(RequestSubmitted::class, 1);
        Mail::assertQueued(RequestSubmitted::class, fn ($mail) => $mail->hasTo('custodian@nmsc.edu.ph')
            && count($mail->data['lines']) === 2 && $mail->subjectLine() === 'New request from Mia Santos (2 items)'
            && str_starts_with($mail->data['batch'], 'B-20261214-'));
    }

    public function test_approval_emails_the_borrower_with_due_time_and_slip_link(): void
    {
        Mail::fake();
        $clicker = $this->item('Clicker', 5, Equipment::LOAN_TIME_LIMITED);
        $request = $this->pending($clicker, 1);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id, 'released_units' => 'CLK-01'])
            ->assertSessionHasNoErrors();

        $loan = BorrowTransaction::firstOrFail();
        Mail::assertQueued(RequestApproved::class, 1);
        Mail::assertQueued(RequestApproved::class, fn ($mail) => $mail->hasTo('mia@nmsc.edu.ph')
            && $mail->data['lines'] === ['1 pc × Clicker — CICT Office — due back Dec 14, 2026 at 11:00 AM — units: CLK-01']
            && $mail->data['url'] === route('borrower.transaction.receipt', $loan->id));
        Mail::assertNotQueued(BorrowRecorded::class);
    }

    public function test_approve_all_sends_one_email_listing_every_line(): void
    {
        Mail::fake();
        $a = $this->pending($this->item('Projector', 5), 1, 'B-20261214-0001');
        $b = $this->pending($this->item('Bond paper', 50, Equipment::LOAN_NON_RETURNABLE), 10, 'B-20261214-0001');

        $this->actingAs($this->admin)->post(route('admin.request.batch.approve'), ['batch_code' => 'B-20261214-0001'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(RequestApproved::class, 1);
        Mail::assertQueued(RequestApproved::class, fn ($mail) => $mail->data['lines'] === [
            '1 pc × Projector — CICT Office — due back Dec 15, 2026 (end of day)',
            '10 pc × Bond paper — CICT Office — issued to you, no return needed',
        ]);
    }

    public function test_a_refused_approval_sends_nothing(): void
    {
        Mail::fake();
        $request = $this->pending($this->item('Projector', 1), 3);

        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => $request->id])->assertSessionHasErrors();

        Mail::assertNothingQueued();
    }

    public function test_declines_email_the_reason_once_per_action(): void
    {
        Mail::fake();
        $single = $this->pending($this->item('Projector', 5));
        $this->pending($this->item('Laptop', 5), 1, 'B-20261214-0002');
        $this->pending($this->item('Mouse', 5), 1, 'B-20261214-0002');

        $this->actingAs($this->admin)->post(route('admin.request.decline'), ['id' => $single->id, 'reason' => 'Booked for exams'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.request.batch.decline'), ['batch_code' => 'B-20261214-0002', 'reason' => 'Lab closed today'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(RequestDeclined::class, 2);
        Mail::assertQueued(RequestDeclined::class, fn ($mail) => $mail->data['reason'] === 'Booked for exams' && count($mail->data['lines']) === 1);
        Mail::assertQueued(RequestDeclined::class, fn ($mail) => $mail->data['reason'] === 'Lab closed today' && count($mail->data['lines']) === 2);
    }

    /* ---- Borrows and returns ---------------------------------------------- */

    public function test_an_admin_recorded_borrow_or_issue_emails_the_borrower(): void
    {
        Mail::fake();
        $this->lend($this->item('Projector', 5), 1)->assertSessionHasNoErrors();
        $this->lend($this->item('Bond paper', 50, Equipment::LOAN_NON_RETURNABLE), 5)->assertSessionHasNoErrors();

        Mail::assertQueued(BorrowRecorded::class, 2);
        Mail::assertQueued(BorrowRecorded::class, fn ($mail) => $mail->subjectLine() === 'Borrow recorded'
            && $mail->data['lines'] === ['1 pc × Projector — CICT Office — due back Dec 15, 2026 (end of day)']);
        Mail::assertQueued(BorrowRecorded::class, fn ($mail) => $mail->subjectLine() === 'Items issued to you');
    }

    public function test_a_good_return_emails_the_borrower_and_a_damaged_one_the_admins_too(): void
    {
        $projector = $this->item('Projector', 5);
        $this->lend($projector, 1);
        $this->lend($projector, 1);
        [$first, $second] = BorrowTransaction::orderBy('id')->get()->all();
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin'), ['id' => $first->id, 'condition' => 'Good'])
            ->assertSessionHasNoErrors();
        Mail::assertQueued(ReturnRecorded::class, fn ($mail) => $mail->hasTo('mia@nmsc.edu.ph')
            && $mail->data['lines'] === ['1 pc × Projector — CICT Office — Good (returned on time)']);
        Mail::assertNotQueued(ReturnIncident::class);

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin'), ['id' => $second->id, 'condition' => 'Damaged', 'remarks' => 'Lens cracked'])
            ->assertSessionHasNoErrors();
        Mail::assertQueued(ReturnRecorded::class, 2);
        Mail::assertQueued(ReturnIncident::class, 1);
        Mail::assertQueued(ReturnIncident::class, fn ($mail) => $mail->hasTo('admin@nmsc.edu.ph')
            && $mail->data['lines'] === ['1 pc × Projector — CICT Office — Damaged: Lens cracked']);
    }

    public function test_minor_damage_does_not_alert_the_admins(): void
    {
        $this->lend($this->item('Projector', 5), 1);
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.transaction.checkin'), [
            'id' => BorrowTransaction::value('id'), 'condition' => 'Minor damage', 'remarks' => 'Scuffed',
        ])->assertSessionHasNoErrors();

        Mail::assertQueued(ReturnRecorded::class, 1);
        Mail::assertNotQueued(ReturnIncident::class);
    }

    /* ---- Stock alerts ----------------------------------------------------- */

    public function test_low_balance_alerts_once_and_rearms_above_the_threshold(): void
    {
        Mail::fake();
        $projector = $this->item('Projector', 5);

        $this->lend($projector, 2);
        Mail::assertNotQueued(LowBalance::class);

        $this->lend($projector, 1);
        Mail::assertQueued(LowBalance::class, 1);
        Mail::assertQueued(LowBalance::class, fn ($mail) => $mail->subjectLine() === 'Low balance: Projector (2 pc left)'
            && $mail->data['threshold'] === 2 && $mail->hasTo('admin@nmsc.edu.ph'));
        $this->assertNotNull($projector->fresh()->low_balance_alerted_at);

        $this->lend($projector, 1);
        Mail::assertQueued(LowBalance::class, 1);

        foreach (BorrowTransaction::orderBy('id')->take(2)->get() as $loan) {
            $this->actingAs($this->admin)->post(route('admin.transaction.checkin'), ['id' => $loan->id, 'condition' => 'Good']);
        }
        $this->assertSame(4, $projector->fresh()->available_quantity);
        $this->assertNull($projector->fresh()->low_balance_alerted_at, 'Above the threshold re-arms it');

        $this->lend($projector, 2);
        Mail::assertQueued(LowBalance::class, 2);
    }

    public function test_the_threshold_is_set_on_the_equipment_form_and_blank_means_default(): void
    {
        Mail::fake();
        $projector = $this->item('Projector', 10);
        $edit = fn (array $extra) => $this->actingAs($this->admin)->from('/admin/equipment')->post(route('admin.equipment.update'), $extra + [
            'id' => $projector->id, 'equipment_name' => 'Projector', 'quantity' => 10, 'loan_type' => 'returnable',
        ]);

        $edit(['low_balance_threshold' => '6'])->assertSessionHasNoErrors();
        $this->assertSame(6, $projector->fresh()->lowBalanceThreshold());
        $this->assertSame('Edited Projector: low-balance alert — → 6.', ActivityLog::where('type', 'equipment_updated')->latest('id')->value('details'));

        $this->lend($projector, 4);
        Mail::assertQueued(LowBalance::class, fn ($mail) => $mail->data['available'] === 6 && $mail->data['threshold'] === 6);

        $edit(['low_balance_threshold' => ''])->assertSessionHasNoErrors();
        $this->assertNull($projector->fresh()->low_balance_threshold);
        $this->assertSame(2, $projector->fresh()->lowBalanceThreshold());

        $edit(['low_balance_threshold' => '-1'])->assertSessionHasErrors('low_balance_threshold');

        $page = $this->actingAs($this->admin)->get('/admin/equipment')->assertOk()->getContent();
        $this->assertStringContainsString('name="low_balance_threshold"', $page);
    }

    public function test_issuing_the_last_units_sends_the_closed_alert_not_a_low_balance_one(): void
    {
        Mail::fake();
        $paper = $this->item('Bond paper', 3, Equipment::LOAN_NON_RETURNABLE);

        $this->lend($paper, 3)->assertSessionHasNoErrors();

        $this->assertTrue($paper->fresh()->isClosed());
        Mail::assertQueued(ItemClosed::class, fn ($mail) => $mail->subjectLine() === 'Closed at zero balance: Bond paper'
            && $mail->hasTo('admin@nmsc.edu.ph'));
        Mail::assertNotQueued(LowBalance::class);
    }

    public function test_replacing_an_item_alerts_the_admins(): void
    {
        Mail::fake();
        $old = $this->item('Projector', 2);

        $this->actingAs($this->admin)->from('/admin/equipment')->post(route('admin.equipment.replace', $old->id), [
            'equipment_name' => 'Projector', 'brand' => 'Epson', 'loan_type' => 'returnable', 'unit' => 'pc',
            'location_id' => $old->location_id, 'quantity' => 2, 'reason' => 'Old unit burned out',
        ])->assertSessionHasNoErrors();

        Mail::assertQueued(ItemReplaced::class, fn ($mail) => $mail->subjectLine() === 'Item replaced: Projector → Projector'
            && $mail->data['whole'] === true && $mail->data['reason'] === 'Old unit burned out');
    }

    /* ---- Daily reminder --------------------------------------------------- */

    public function test_the_daily_reminder_goes_through_the_same_helper(): void
    {
        Mail::fake();
        $projector = $this->item('Projector', 5);
        BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $projector->id, 'quantity' => 1, 'purpose' => 'x',
            'borrow_date' => '2026-12-13', 'return_date' => '2026-12-14', 'status' => 'Borrowed',
        ]);

        $this->artisan('notifications:return')->expectsOutputToContain('1 return notifications sent')->assertSuccessful();
        Mail::assertQueued(ReturnReminder::class, fn ($mail) => $mail->hasTo('mia@nmsc.edu.ph')
            && str_contains($mail->data['body'], 'due back on Dec 14'));

        config(['office.alerts.enabled.overdue' => false]);
        \App\Models\Notification::query()->delete();
        $this->artisan('notifications:return')->expectsOutputToContain('0 return notifications sent')->assertSuccessful();
        Mail::assertQueued(ReturnReminder::class, 1);
    }

    public function test_every_alert_renders_its_markdown_view(): void
    {
        Mail::fake();
        $projector = $this->item('Projector', 3);
        $paper = $this->item('Bond paper', 2, Equipment::LOAN_NON_RETURNABLE);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['equipment_id' => $projector->id, 'quantity' => 1, 'remarks' => 'Defense']);
        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => ItemRequest::value('id')]);
        $declined = $this->pending($projector);
        $this->actingAs($this->admin)->post(route('admin.request.decline'), ['id' => $declined->id, 'reason' => 'Booked for exams']);
        $this->lend($projector, 1);
        $this->actingAs($this->admin)->post(route('admin.transaction.checkin'), [
            'id' => BorrowTransaction::value('id'), 'condition' => 'Lost', 'remarks' => 'Left in jeepney',
        ]);
        $this->lend($paper, 2);
        $this->actingAs($this->admin)->post(route('admin.equipment.replace', $projector->id), [
            'equipment_name' => 'Projector', 'loan_type' => 'returnable', 'unit' => 'pc',
            'location_id' => $projector->location_id, 'quantity' => 1, 'replace_units' => 1, 'reason' => 'Lost unit replaced',
        ]);
        BorrowTransaction::where('status', 'Borrowed')->update(['return_date' => '2026-12-14 00:00:00']);
        $this->artisan('notifications:return')->assertSuccessful();

        $expect = [
            RequestSubmitted::class => 'Mia Santos',
            RequestApproved::class => 'View your slip',
            RequestDeclined::class => 'Booked for exams',
            BorrowRecorded::class => 'the CICT office recorded',
            ReturnRecorded::class => 'Lost: Left in jeepney',
            ReturnIncident::class => 'Open Return Logs',
            LowBalance::class => 'or fewer',
            ItemClosed::class => 'all 2 pc were issued',
            ItemReplaced::class => 'Lost unit replaced',
            ReturnReminder::class => 'Return Reminder',
        ];
        foreach ($expect as $class => $text) {
            $mail = Mail::queued($class)->first();
            $this->assertNotNull($mail, $class.' was queued');
            $this->assertStringContainsString($text, $mail->render(), $class);
        }
    }

    /* ---- Toggles, logging, failure ---------------------------------------- */

    public function test_a_toggle_switched_off_silences_only_that_event(): void
    {
        Mail::fake();
        config(['office.alerts.enabled.request_submitted' => false]);
        $projector = $this->item('Projector', 5);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['equipment_id' => $projector->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.request.approve'), ['id' => ItemRequest::value('id')])->assertSessionHasNoErrors();

        Mail::assertNotQueued(RequestSubmitted::class);
        Mail::assertQueued(RequestApproved::class, 1);
    }

    public function test_a_sent_email_is_logged_by_the_system_in_account_and_system(): void
    {
        $projector = $this->item('Projector', 5);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['equipment_id' => $projector->id, 'quantity' => 1])->assertSessionHasNoErrors();

        $log = ActivityLog::where('type', 'email_sent')->sole();
        $this->assertSame('Account & system', $log->group());
        $this->assertNull($log->actor_id);
        $this->assertSame('Emailed "New request from Mia Santos" to admin@nmsc.edu.ph.', $log->details);
        $this->assertSame(['event' => 'request_submitted', 'to' => 'admin@nmsc.edu.ph', 'subject' => 'New request from Mia Santos'], $log->meta);
    }

    public function test_a_broken_mail_server_never_blocks_the_action_and_logs_email_failed(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 2,
        ]);
        $projector = $this->item('Projector', 5);

        $this->actingAs($this->student)->from('/borrower/dashboard')
            ->post(route('borrower.request.store'), ['equipment_id' => $projector->id, 'quantity' => 1])
            ->assertRedirect('/borrower/dashboard')
            ->assertSessionHas('success');

        $this->assertSame(1, ItemRequest::count());
        $this->assertSame(1, ActivityLog::where('type', 'request_submitted')->count());
        $failed = ActivityLog::where('type', 'email_failed')->sole();
        $this->assertStringStartsWith('Could not email "New request from Mia Santos" to admin@nmsc.edu.ph — ', $failed->details);
        $this->assertSame('request_submitted', $failed->meta['event']);
        $this->assertArrayHasKey('error', $failed->meta);
        $this->assertSame(0, ActivityLog::where('type', 'email_sent')->count());
    }
}
