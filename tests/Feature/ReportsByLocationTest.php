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
 * Prompt 38: every report filters by laboratory / office, five can group by it,
 * and a new Inventory by Laboratory report. Borrows count where they were made;
 * inventory and defects count where the item is now.
 */
class ReportsByLocationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Location $lab1;

    private Location $lab2;

    private Equipment $projector;

    private Equipment $router;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin', 'name' => 'Office Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos']);
        $this->lab1 = Location::create(['name' => 'Lab 1', 'type' => 'lab', 'custodian_user_id' => $this->admin->id]);
        $this->lab2 = Location::create(['name' => 'Lab 2', 'type' => 'lab']);
        $this->projector = $this->item('Projector', $this->lab1, 4);
        $this->router = $this->item('Router', $this->lab2, 6);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, Location $location, int $quantity): Equipment
    {
        return Equipment::create(['equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity,
            'status' => 'Available', 'location_id' => $location->id]);
    }

    private function loan(Equipment $item, int $quantity, string $status = 'Borrowed', ?string $day = null): BorrowTransaction
    {
        return BorrowTransaction::create([
            'user_id' => $this->student->id, 'equipment_id' => $item->id, 'borrow_date' => $day ?? today()->subDay(),
            'return_date' => today()->addDay(), 'quantity' => $quantity, 'purpose' => 'Class', 'status' => $status,
        ]);
    }

    private function csv(string $report, array $query = []): array
    {
        $body = $this->actingAs($this->admin)->get(route('admin.reports.csv', ['report' => $report] + $query))->assertOk()->streamedContent();

        return array_map('str_getcsv', preg_split("/\r\n/", rtrim(substr($body, 3), "\r\n")));
    }

    private function screen(string $report, array $query = []): string
    {
        return $this->actingAs($this->admin)->get(route('admin.reports', ['report' => $report] + $query))->assertOk()->getContent();
    }

    public function test_every_report_has_the_location_select_and_five_can_group(): void
    {
        foreach (['borrowers', 'inventory', 'not-returned', 'most-borrowed', 'defective', 'inventory-lab'] as $report) {
            $html = $this->screen($report);
            $this->assertStringContainsString('name="location_id"', $html, $report);
            $this->assertStringContainsString('<option value="">All laboratories and offices</option>', $html, $report);
            $this->assertMatchesRegularExpression('/<option value="'.$this->lab1->id.'"\s*>\s*Lab 1/', $html, $report);
            $this->assertSame($report !== 'inventory-lab', str_contains($html, 'name="group"'), $report.' group checkbox');
        }
        $this->actingAs($this->admin);
        ActivityLog::record('login', ['details' => 'Front desk sign-in']);
        $this->assertStringContainsString('name="location_id"', $this->actingAs($this->admin)->get(route('admin.reports'))->getContent(), 'Activity Log');
    }

    public function test_a_transferred_items_past_borrows_stay_under_the_old_lab(): void
    {
        $this->loan($this->projector, 1, 'Returned');
        $this->actingAs($this->admin)->post(route('admin.equipment.transfer', $this->projector->id), [
            'location_id' => $this->lab2->id, 'quantity' => 4, 'reason' => 'Moved for exams',
        ])->assertSessionHasNoErrors();
        $this->loan($this->projector->fresh(), 1, 'Returned');

        $lab1 = $this->csv('borrowers', ['location_id' => $this->lab1->id]);
        $lab2 = $this->csv('borrowers', ['location_id' => $this->lab2->id]);
        $this->assertSame(['Lab 1'], array_column(array_slice($lab1, 1), 5));
        $this->assertSame(['Lab 2'], array_column(array_slice($lab2, 1), 5));

        $this->assertSame(['Projector', 'Router'], array_column(array_slice($this->csv('inventory', ['location_id' => $this->lab2->id]), 1), 2), 'Inventory follows the item');
        $this->assertCount(1, $this->csv('inventory', ['location_id' => $this->lab1->id]), 'Only the header is left in Lab 1');
    }

    public function test_csv_has_the_laboratory_column_and_inventory_by_lab_does_not_repeat_it(): void
    {
        $this->loan($this->router, 2);

        foreach (['borrowers', 'inventory', 'not-returned', 'most-borrowed'] as $report) {
            $rows = $this->csv($report);
            $this->assertSame('Laboratory/Office', end($rows[0]), $report);
        }
        $this->assertSame('Lab 2', end($this->csv('not-returned')[1]));
        $this->assertSame(['Laboratory / Office', 'Custodian', 'Item Types', 'Units', 'Serviceable', 'Non-serviceable', 'Out Now', 'Closed / Replaced'],
            $this->csv('inventory-lab')[0]);
    }

    public function test_one_lab_narrows_borrows_not_returned_and_most_borrowed(): void
    {
        $this->loan($this->projector, 1);
        $this->loan($this->router, 2);
        $this->loan($this->router, 1);

        $this->assertSame(['Projector, 1 pc'], array_column(array_slice($this->csv('not-returned', ['location_id' => $this->lab1->id]), 1), 2));
        $this->assertCount(3, array_slice($this->csv('borrowers'), 1), 'All shows every lab');
        $this->assertSame([['1', 'Router', '2', '3 pc', 'Lab 2']], array_slice($this->csv('most-borrowed', ['location_id' => $this->lab2->id]), 1));
    }

    public function test_grouping_adds_a_heading_and_subtotal_per_lab(): void
    {
        $this->loan($this->projector, 1);
        $this->loan($this->router, 2);
        $this->loan($this->router, 3);

        $html = $this->screen('not-returned', ['group' => '1']);
        preg_match_all('/data-report-section>\s*<th[^>]*>\s*<i[^>]*><\/i>([^<]+)</', $html, $sections);
        $this->assertSame(['Lab 1', 'Lab 2'], array_map('trim', $sections[1]));
        preg_match_all('/data-report-subtotal>\s*<td[^>]*>([^<]+)</', $html, $subtotals);
        $this->assertSame(['Subtotal: 1 borrow · 1 unit', 'Subtotal: 2 borrows · 5 units'], array_map('trim', $subtotals[1]));
        $this->assertStringContainsString('Grouped by laboratory / office', $html);

        $this->assertStringNotContainsString('data-report-section', $this->screen('not-returned'), 'Ungrouped has no sections');
        $this->assertCount(4, $this->csv('not-returned', ['group' => '1']), 'CSV stays one flat table');
    }

    public function test_grouped_most_borrowed_ranks_within_each_lab(): void
    {
        $tripod = $this->item('Tripod', $this->lab2, 3);
        $this->loan($this->projector, 1);
        $this->loan($this->router, 1);
        $this->loan($this->router, 1);
        $this->loan($tripod, 1);

        $html = $this->screen('most-borrowed', ['group' => '1']);
        $this->assertMatchesRegularExpression('/Lab 1.*?<td[^>]*>\s*1\s*<\/td>\s*<td[^>]*>\s*(<span[^>]*>)?Projector.*?Lab 2.*?<td[^>]*>\s*1\s*<\/td>\s*<td[^>]*>\s*(<span[^>]*>)?Router.*?<td[^>]*>\s*2\s*<\/td>\s*<td[^>]*>\s*(<span[^>]*>)?Tripod/s', $html);
        $this->assertSame([['1', 'Router', '2', '2 pc', 'Lab 2'], ['2', 'Projector', '1', '1 pc', 'Lab 1'], ['2', 'Tripod', '1', '1 pc', 'Lab 2']],
            array_slice($this->csv('most-borrowed'), 1), 'Ungrouped ranks across all labs');
    }

    public function test_defects_follow_the_items_current_lab(): void
    {
        $loan = $this->loan($this->router, 1, 'Returned');
        ReturnLog::create(['borrow_transaction_id' => $loan->id, 'return_date' => today(), 'condition' => 'Damaged', 'remarks' => 'Bent antenna']);

        $this->assertSame(['Bent antenna'], array_column(array_slice($this->csv('defective', ['location_id' => $this->lab2->id]), 1), 4));
        $this->assertCount(1, $this->csv('defective', ['location_id' => $this->lab1->id]));
        $this->assertStringContainsString('Subtotal: 1 defect · 1 unit', $this->screen('defective', ['group' => '1']));
    }

    public function test_inventory_by_laboratory_counts_each_lab(): void
    {
        $this->loan($this->router, 2);
        $this->item('Old switch', $this->lab2, 1)->update(['retired_at' => now(), 'retire_reason' => Equipment::RETIRE_REPLACED]);
        $loan = $this->loan($this->router, 1, 'Returned');
        ReturnLog::create(['borrow_transaction_id' => $loan->id, 'return_date' => today(), 'condition' => 'Damaged', 'remarks' => 'x']);
        Location::create(['name' => 'Closed Lab', 'type' => 'lab', 'deactivated_at' => now()]);

        $rows = array_slice($this->csv('inventory-lab'), 1);
        $this->assertSame([
            ['CICT Office', '—', '0', '0', '0', '0', '0', '0'],
            ['Lab 1', 'Office Admin', '1', '4', '1', '0', '0', '0'],
            ['Lab 2', '—', '1', '6', '0', '1', '2', '1'],
        ], $rows, 'An empty deactivated lab is left out');

        $this->assertSame([['Lab 1', 'Office Admin', '1', '4', '1', '0', '0', '0']],
            array_slice($this->csv('inventory-lab', ['location_id' => $this->lab1->id]), 1));
    }

    public function test_print_and_pdf_name_the_lab_once_with_one_signature_block(): void
    {
        $this->loan($this->projector, 1);
        $this->loan($this->router, 1);

        $print = $this->actingAs($this->admin)->get(route('admin.reports.print', ['report' => 'not-returned', 'location_id' => $this->lab1->id, 'group' => '1']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Laboratory \/ Office<\/th>\s*<td colspan="3" data-report-location>Lab 1<\/td>/', $print);
        $this->assertStringContainsString('<tr class="section"><th colspan="5">Lab 1</th></tr>', $print);
        $this->assertSame(1, substr_count($print, 'Prepared By:'), 'The signature block appears once, at the end');

        $all = $this->actingAs($this->admin)->get(route('admin.reports.print', ['report' => 'inventory']))->getContent();
        $this->assertMatchesRegularExpression('/data-report-location>All laboratories and offices<\/td>/', $all);

        $pdf = $this->actingAs($this->admin)->get(route('admin.reports.pdf', ['report' => 'inventory-lab', 'location_id' => $this->lab2->id]));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_activity_log_filters_by_lab_and_exports_it(): void
    {
        $this->actingAs($this->admin);
        $loan = $this->loan($this->projector, 1);
        ActivityLog::record('loan_created', ['loan' => $loan, 'details' => 'Lent projector']);
        ActivityLog::record('equipment_updated', ['equipment' => $this->router, 'details' => 'Edited router']);
        ActivityLog::record('login', ['details' => 'Front desk sign-in']);

        $html = $this->actingAs($this->admin)->get(route('admin.reports', ['location_id' => $this->lab1->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Lent projector', $html);
        $this->assertStringNotContainsString('Edited router', $html);
        $this->assertStringNotContainsString('Front desk sign-in', $html, 'Entries with no item are left out when a lab is chosen');

        $body = $this->actingAs($this->admin)->get(route('admin.reports.csv', ['location_id' => $this->lab2->id]))->streamedContent();
        $rows = array_map('str_getcsv', preg_split("/\r\n/", rtrim(substr($body, 3), "\r\n")));
        $this->assertSame('Laboratory/Office', end($rows[0]));
        $this->assertSame([['Edited router', 'Lab 2']], array_map(fn ($row) => [$row[11], $row[13]], array_slice($rows, 1)));

        $print = $this->actingAs($this->admin)->get(route('admin.reports.print', ['location_id' => $this->lab2->id]))->getContent();
        $this->assertMatchesRegularExpression('/data-report-location>Lab 2<\/td>/', $print);
    }
}
