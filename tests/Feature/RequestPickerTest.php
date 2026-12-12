<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prompt 36: the borrower request modal gets a search box and drop-down filters.
 * Filtering runs in ui.js (checked in a browser); this pins the markup it reads.
 */
class RequestPickerTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        $lab = Location::create(['name' => 'Lab 1', 'type' => 'lab']);
        Equipment::create(['equipment_name' => 'Projector', 'brand' => 'Epson', 'model' => 'EB-X51', 'category' => 'Projectors',
            'quantity' => 3, 'available_quantity' => 3, 'status' => 'Available', 'location_id' => $lab->id]);
        Equipment::create(['equipment_name' => 'HDMI cable', 'category' => 'Cables',
            'quantity' => 2, 'available_quantity' => 0, 'status' => 'Unavailable']);
        Equipment::create(['equipment_name' => 'Old scanner', 'category' => 'Retired stuff', 'quantity' => 1,
            'available_quantity' => 1, 'status' => 'Unavailable', 'retired_at' => now()]);

        return $this->actingAs(User::factory()->create(['user_type' => 'Student']))->get('/borrower/dashboard')->assertOk()->getContent();
    }

    public function test_the_modal_has_a_search_box_and_three_drop_downs(): void
    {
        $html = $this->html();

        $this->assertMatchesRegularExpression('/<input type="search" size="1" id="request-picker-search" data-picker-search data-autofocus/', $html);
        $this->assertStringContainsString('placeholder="Search by name, brand, model or category"', $html);
        $this->assertStringContainsString('data-picker-search-clear', $html);
        $this->assertStringContainsString('<option value="Cables">Cables</option>', $html);
        $this->assertStringContainsString('<option value="Projectors">Projectors</option>', $html);
        $this->assertStringNotContainsString('<option value="Retired stuff">', $html, 'Categories come from the items on offer');
        $this->assertMatchesRegularExpression('/<option value="\d+">Lab 1<\/option>/', $html);
        $this->assertStringContainsString('<option value="available">Show: Available only</option>', $html);
        $this->assertStringContainsString('<option value="all">Show: All</option>', $html);
        $this->assertStringContainsString('data-picker-count', $html);
        $this->assertMatchesRegularExpression('/data-picker-empty hidden[^>]*>\s*<p[^>]*>No items match/', $html);
        $this->assertStringContainsString('data-picker-reset', $html);
    }

    public function test_each_row_carries_what_the_filter_reads(): void
    {
        $html = $this->html();

        $this->assertMatchesRegularExpression(
            '/data-picker-row\s+data-name="Projector" data-brand="Epson" data-model="EB-X51"\s+data-category="Projectors" data-location="\d+" data-available="3"/',
            $html
        );
        $this->assertMatchesRegularExpression('/data-name="HDMI cable"[^>]*data-available="0"/s', $html);
        $this->assertMatchesRegularExpression('/<span data-picker-label class="[^"]*">Projector<\/span>/', $html);
        $this->assertSame(2, substr_count($html, 'data-picker-group'));
    }

    public function test_the_submitted_fields_are_unchanged(): void
    {
        $html = $this->html();

        $this->assertMatchesRegularExpression('/<input type="number" name="items\[\d+\]"/', $html);
        $this->assertStringNotContainsString('name="search"', $html, 'The filters post nothing');
        $this->assertDoesNotMatchRegularExpression('/<select id="request-picker-(category|location|show)" name=/', $html);
    }
}
