<?php

namespace Tests\Feature;

use App\Http\Controllers\EquipmentImportController;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Prompt 39: equipment import (admin) and request sheets (borrower), CSV and XLSX via openspout.
 */
class SpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Name*,Category,Loan type*,Quantity*,Unit*,Laboratory/Office*,Brand,Model,Serial numbers,Property numbers,Specifications,Date acquired,Cost,Notes';

    private User $admin;

    private User $student;

    private Location $lab;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->admin = User::factory()->create(['user_type' => 'Admin']);
        $this->student = User::factory()->create(['user_type' => 'Student']);
        $this->lab = Location::create(['name' => 'Lab 1', 'type' => 'lab']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function csv(string ...$lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('equipment.csv', implode("\n", array_merge([self::HEADER], $lines)));
    }

    private function xlsx(array $rows, string $name = 'list.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function readXlsx(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'dl').'.xlsx';
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->admin)->from('/admin/equipment')->post(route('admin.equipment.import'), ['file' => $file]);
    }

    private function token($response): string
    {
        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    public function test_the_template_has_the_columns_and_a_lists_sheet(): void
    {
        Location::create(['name' => 'Old Lab', 'type' => 'lab', 'deactivated_at' => now()]);
        $response = $this->actingAs($this->admin)->get(route('admin.equipment.import.template'))->assertOk();
        $this->assertStringContainsString('cict-equipment-import-template.xlsx', $response->headers->get('Content-Disposition'));

        $sheets = $this->readXlsx(file_get_contents($response->getFile()->getPathname()));
        $this->assertSame(array_keys(EquipmentImportController::COLUMNS), $sheets['Equipment'][0]);
        $this->assertSame(['Loan type', 'Laboratory/Office'], $sheets['Lists'][0]);
        $this->assertSame(['Returnable', 'Time-Limited', 'Non-Returnable'], array_values(array_filter(array_column(array_slice($sheets['Lists'], 1), 0))));
        $this->assertSame(['CICT Office', 'Lab 1'], array_values(array_filter(array_column(array_slice($sheets['Lists'], 1), 1))), 'Only active locations');
    }

    public function test_a_clean_file_previews_and_imports_in_one_go(): void
    {
        $response = $this->upload($this->csv(
            'Projector,Projectors,Returnable,2,pc,Lab 1,Epson,EB-X51,"SN-1, SN-2",CICT-1,3600 lumens,2026-10-05,"25,000",Cabinet B',
            'Bond paper,Supplies,non-returnable,10,ream,lab 1,,,,,,,,',
        ));
        $response->assertRedirect();
        $token = $this->token($response);

        $preview = $this->actingAs($this->admin)->get(route('admin.equipment.import.preview', $token))->assertOk()->getContent();
        $this->assertSame(2, substr_count($preview, 'OK — new record'));
        $this->assertSame(0, Equipment::count() - 0 - Equipment::whereNotNull('id')->count(), 'Nothing is saved before Import');
        $this->assertSame(0, Equipment::count());

        $this->actingAs($this->admin)->post(route('admin.equipment.import.commit', $token))
            ->assertRedirect(route('admin.equipment'))->assertSessionHas('success', 'Import finished — 2 added, 0 restocked, 0 skipped.');

        $projector = Equipment::where('equipment_name', 'Projector')->sole();
        $this->assertSame(['Projectors', 'returnable', 2, 2, $this->lab->id, 'Epson', "SN-1\nSN-2", '2026-10-05', '25000.00'],
            [$projector->category, $projector->loan_type, $projector->quantity, $projector->available_quantity, $projector->location_id,
                $projector->brand, $projector->serial_numbers, $projector->date_acquired->toDateString(), $projector->acquisition_cost]);
        $this->assertSame(Equipment::LOAN_NON_RETURNABLE, Equipment::where('equipment_name', 'Bond paper')->sole()->loan_type);
        $this->assertSame(['import'], ActivityLog::where('type', 'equipment_added')->get()->pluck('meta.source')->unique()->values()->all());
        $this->assertNull(session('equipment_import.'.$token), 'The parsed rows are dropped after import');
    }

    public function test_errors_are_listed_by_row_and_column_and_those_rows_are_skipped(): void
    {
        $token = $this->token($this->upload($this->csv(
            ',Cat,Returnable,1,pc,Lab 1,,,,,,,,',
            'Tripod,,Borrowable,0,pc,Lab 9,,,,,,2027-01-01,-5,',
            'Router,,Returnable,3,pc,Lab 1,,,,,,,,',
        )));

        $preview = $this->actingAs($this->admin)->get(route('admin.equipment.import.preview', $token))->getContent();
        foreach (['Row 2, Name: Required.', 'Row 3, Loan type: Use Returnable, Time-Limited or Non-Returnable.', 'Row 3, Quantity: Enter at least 1.',
            'Row 3, Laboratory/Office: No active laboratory or office is called “Lab 9”.', 'Row 3, Date acquired: Cannot be in the future.',
            'Row 3, Cost: Cannot be negative.'] as $message) {
            $this->assertStringContainsString(e($message), $preview);
        }

        $this->actingAs($this->admin)->post(route('admin.equipment.import.commit', $token))
            ->assertSessionHas('success', 'Import finished — 1 added, 0 restocked, 2 skipped.');
        $this->assertSame(['Router'], Equipment::pluck('equipment_name')->all());
    }

    public function test_duplicates_of_existing_items_offer_add_create_or_skip(): void
    {
        $existing = Equipment::create(['equipment_name' => 'Projector', 'brand' => 'Epson', 'model' => 'EB-X51', 'quantity' => 2,
            'available_quantity' => 2, 'status' => 'Available', 'location_id' => $this->lab->id]);
        Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 1, 'available_quantity' => 1, 'status' => 'Available', 'location_id' => $this->lab->id]);
        Equipment::create(['equipment_name' => 'Cable', 'quantity' => 1, 'available_quantity' => 1, 'status' => 'Available', 'location_id' => $this->lab->id]);

        $token = $this->token($this->upload($this->csv(
            'projector,,Returnable,3,pc,Lab 1,EPSON,eb-x51,,,,,,',
            'Tripod,,Returnable,2,pc,Lab 1,,,,,,,,',
            'Cable,,Returnable,5,pc,Lab 1,,,,,,,,',
        )));
        $preview = $this->actingAs($this->admin)->get(route('admin.equipment.import.preview', $token))->getContent();
        $this->assertSame(3, substr_count($preview, 'data-import-choice'));
        $this->assertStringContainsString('Projector — balance 2 of 2 pc', $preview);

        $this->actingAs($this->admin)->post(route('admin.equipment.import.commit', $token), ['choices' => [2 => 'restock', 3 => 'new', 4 => 'skip']])
            ->assertSessionHas('success', 'Import finished — 1 added, 1 restocked, 1 skipped.');

        $this->assertSame([5, 5], [$existing->fresh()->quantity, $existing->fresh()->available_quantity]);
        $this->assertSame(2, Equipment::where('equipment_name', 'Tripod')->count());
        $this->assertSame(1, Equipment::where('equipment_name', 'Cable')->count());
        $this->assertSame('import', ActivityLog::where('type', 'equipment_restocked')->sole()->meta['source']);
    }

    public function test_an_import_is_all_or_nothing(): void
    {
        $token = $this->token($this->upload($this->csv(
            'Router,,Returnable,3,pc,Lab 1,,,,,,,,',
            'Switch,,Returnable,1,pc,Lab 1,,,,,,,,',
        )));
        $this->lab->update(['deactivated_at' => now()]);

        $this->actingAs($this->admin)->from(route('admin.equipment.import.preview', $token))->post(route('admin.equipment.import.commit', $token))
            ->assertSessionHasErrors('import');
        $this->assertSame(0, Equipment::count());
    }

    public function test_formula_prefixes_are_stripped_and_extra_columns_ignored(): void
    {
        $file = UploadedFile::fake()->createWithContent('e.csv', self::HEADER.",Secret column\n"
            .'=HYPERLINK("http://x"),,Returnable,1,pc,Lab 1,@Brand,+Model,,,,,,,ignored');
        $this->actingAs($this->admin)->post(route('admin.equipment.import.commit', $this->token($this->upload($file))));

        $item = Equipment::sole();
        $this->assertSame(['HYPERLINK("http://x")', 'Brand', 'Model'], [$item->equipment_name, $item->brand, $item->model]);
    }

    public function test_xlsx_files_are_read_too(): void
    {
        $file = $this->xlsx([array_keys(EquipmentImportController::COLUMNS), ['Microphone', 'Audio', 'Time-Limited', 4, 'pc', 'Lab 1']]);
        $this->actingAs($this->admin)->post(route('admin.equipment.import.commit', $this->token($this->upload($file))))
            ->assertSessionHas('success', 'Import finished — 1 added, 0 restocked, 0 skipped.');
        $this->assertSame(Equipment::LOAN_TIME_LIMITED, Equipment::sole()->loan_type);
    }

    public function test_limits_and_file_types_are_enforced(): void
    {
        $this->upload(UploadedFile::fake()->create('photo.png', 10, 'image/png'))->assertSessionHasErrors(['file' => 'Upload a .csv or .xlsx file.']);
        $this->upload(UploadedFile::fake()->create('big.csv', 2049, 'text/csv'))->assertSessionHasErrors(['file' => 'The file is larger than 2 MB.']);
        $this->upload($this->csv(...array_fill(0, 1001, 'Thing,,Returnable,1,pc,Lab 1,,,,,,,,')))
            ->assertSessionHasErrors(['file' => 'The sheet has more than 1,000 rows. Split it into smaller files.']);

        $this->actingAs($this->admin)->get(route('admin.equipment.import.preview', 'nope'))
            ->assertRedirect(route('admin.equipment'))->assertSessionHas('error', 'That import has expired. Upload the file again.');
        $this->actingAs($this->student)->post(route('admin.equipment.import'), ['file' => $this->csv()])->assertForbidden();
        $this->assertStringContainsString('data-modal-open="import-modal"', $this->actingAs($this->admin)->get('/admin/equipment')->getContent());
    }

    public function test_a_borrower_downloads_fills_and_uploads_a_request_sheet(): void
    {
        $projector = Equipment::create(['equipment_name' => 'Projector', 'brand' => 'Epson', 'quantity' => 3, 'available_quantity' => 3, 'status' => 'Available', 'location_id' => $this->lab->id]);
        $tripod = Equipment::create(['equipment_name' => 'Tripod', 'quantity' => 2, 'available_quantity' => 1, 'status' => 'Available']);
        $gone = Equipment::create(['equipment_name' => 'Clicker', 'quantity' => 1, 'available_quantity' => 0, 'status' => 'Unavailable']);

        $download = $this->actingAs($this->student)->get(route('borrower.request.sheet'))->assertOk();
        $sheet = $this->readXlsx(file_get_contents($download->getFile()->getPathname()))['Request'];
        $this->assertSame(['ID', 'Name', 'Brand/Model', 'Laboratory/Office', 'Available', 'Quantity'], $sheet[0]);
        $this->assertContains([$projector->id, 'Projector', 'Epson', 'Lab 1', 3, ''], $sheet);

        $filled = $this->xlsx([
            $sheet[0],
            [$projector->id, 'Projector', '', '', 3, 2],
            ['', 'tripod', '', '', 1, 5],
            [$gone->id, 'Clicker', '', '', 0, 1],
            [9999, 'Mystery', '', '', 0, 1],
            [$projector->id, 'Projector', '', '', 3, 1],
            [$tripod->id, 'Tripod', '', '', 1, ''],
        ], 'my-list.xlsx');

        $json = $this->actingAs($this->student)->post(route('borrower.request.sheet.upload'), ['file' => $filled])->assertOk()->json();
        $this->assertSame([['id' => $projector->id, 'quantity' => 2], ['id' => $tripod->id, 'quantity' => 1]], $json['items']);
        $this->assertSame([
            'Row 3: only 1 of Tripod available, so 1 was filled in.',
            'Row 4: Clicker has none available right now.',
            'Row 5: no item “Mystery” on the shelf list.',
            'Row 6: Projector is listed twice; the first row was used.',
        ], $json['warnings']);
        $this->assertSame(0, \App\Models\ItemRequest::count(), 'Uploading never sends a request');

        $html = $this->actingAs($this->student)->get('/borrower/dashboard')->getContent();
        $this->assertStringContainsString(route('borrower.request.sheet'), $html);
        $this->assertStringContainsString('data-sheet-file', $html);
    }

    public function test_the_request_sheet_caps_at_ten_items_and_rejects_bad_files(): void
    {
        $rows = [['ID', 'Name', 'Brand/Model', 'Laboratory/Office', 'Available', 'Quantity']];
        foreach (range(1, 11) as $i) {
            $item = Equipment::create(['equipment_name' => 'Thing '.$i, 'quantity' => 1, 'available_quantity' => 1, 'status' => 'Available']);
            $rows[] = [$item->id, $item->equipment_name, '', '', 1, 1];
        }
        $json = $this->actingAs($this->student)->post(route('borrower.request.sheet.upload'), ['file' => $this->xlsx($rows)])->json();
        $this->assertCount(10, $json['items']);
        $this->assertStringContainsString('one request holds at most 10 items', $json['warnings'][0]);

        $this->actingAs($this->student)->post(route('borrower.request.sheet.upload'), ['file' => UploadedFile::fake()->create('x.png', 5, 'image/png')])
            ->assertStatus(422)->assertJson(['message' => 'Upload a .csv or .xlsx file.']);
    }
}
