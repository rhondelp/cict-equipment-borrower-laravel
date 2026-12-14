<?php

namespace Tests\Feature;

use App\Models\BorrowTransaction;
use App\Models\Equipment;
use App\Models\ItemRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 41: compact lists. Density lives in shared classes (.list-row, .list-meta, .list-clip,
 * .row-btn, .report-table in app.css; x-ui.pager and x-ui.clamp), so these tests pin that the lists
 * use them, not the exact markup of any one row.
 */
class CompactListsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin', 'name' => 'Office Admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $name, int $quantity = 5, array $extra = []): Equipment
    {
        return Equipment::create($extra + [
            'equipment_name' => $name, 'quantity' => $quantity, 'available_quantity' => $quantity, 'status' => 'Available',
        ]);
    }

    private function page(string $url): string
    {
        return $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
    }

    public function test_every_admin_list_uses_the_shared_row_classes(): void
    {
        $student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos']);
        $item = $this->item('Projector', 5, ['description' => str_repeat('A long description that should be cut to one line. ', 4)]);
        BorrowTransaction::create(['user_id' => $student->id, 'equipment_id' => $item->id, 'quantity' => 1, 'purpose' => 'Demo',
            'borrow_date' => '2026-12-14', 'return_date' => '2026-12-15', 'status' => 'Borrowed']);
        ItemRequest::create(['user_id' => $student->id, 'equipment_id' => $item->id, 'quantity' => 1, 'status' => 'Declined',
            'requested_date' => '2026-12-13', 'decision_reason' => 'Booked', 'decided_at' => now(), 'decided_by' => $this->admin->id]);

        foreach (['/admin/equipment', '/admin/transaction', '/admin/users', '/admin/request'] as $url) {
            $html = $this->page($url);
            $this->assertStringContainsString('data-list-row', $html, $url);
            $this->assertMatchesRegularExpression('/class="[^"]*\\blist-row\\b/', $html, $url.' rows do not use .list-row');
            $this->assertStringContainsString('list-meta', $html, $url);
            $this->assertStringNotContainsString('px-4 py-4', $html, $url.' still has the old tall row padding');
        }

        $equipment = $this->page('/admin/equipment');
        $this->assertStringContainsString('class="row-btn"', $equipment);
        $this->assertMatchesRegularExpression('/class="list-clip" title="A long description/', $equipment, 'Long text is cut with the full value in title=');
        $this->assertStringNotContainsString('No description yet', $equipment, 'An empty second line was printed');
    }

    public function test_official_reports_page_25_by_default_with_a_50_and_100_choice(): void
    {
        foreach (range(1, 30) as $i) {
            $this->item('Item '.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }

        $first = $this->actingAs($this->admin)->get(route('admin.reports', ['report' => 'inventory']))->assertOk();
        $this->assertCount(25, $first->viewData('rowsPage'));
        $html = $first->getContent();
        $this->assertStringContainsString('report-table', $html);
        $this->assertStringContainsString('data-per-page', $html);
        foreach ([25, 50, 100] as $option) {
            $this->assertStringContainsString('<option value="'.$option.'"', $html);
        }
        $this->assertMatchesRegularExpression('/<input type="hidden" name="report" value="inventory">/', $html, 'The selector drops the other filters');

        $this->assertCount(30, $this->actingAs($this->admin)->get(route('admin.reports', ['report' => 'inventory', 'per_page' => 50]))->viewData('rowsPage'));
    }

    public function test_a_short_list_shows_no_pager(): void
    {
        $this->item('Projector');

        $this->assertStringNotContainsString('data-pager', $this->page(route('admin.reports', ['report' => 'inventory'])));
    }

    public function test_a_pending_request_is_one_header_line_with_its_purpose_clamped(): void
    {
        $student = User::factory()->create(['user_type' => 'Student', 'name' => 'Mia Santos']);
        ItemRequest::create(['user_id' => $student->id, 'equipment_id' => $this->item('Projector')->id, 'quantity' => 1,
            'status' => 'Pending', 'requested_date' => '2026-12-12', 'remarks' => 'Capstone defense rehearsal in the AVR']);

        $html = $this->page('/admin/request');

        $this->assertMatchesRegularExpression('/list-title" title="Projector">Projector<.*?Mia Santos.*?Student.*?asked 2 days ago/s', $html);
        $this->assertStringContainsString('data-clamp', $html);
        $this->assertStringContainsString('Purpose:</span> Capstone defense rehearsal in the AVR', $html);
        $this->assertMatchesRegularExpression('/<details[^>]*>\s*<summary[^>]*>.*?Item facts and units to release/s', $html, 'Item facts are not behind a toggle');
        $this->assertStringContainsString('data-line-facts', $html, 'The facts are still on the page');
    }
}
