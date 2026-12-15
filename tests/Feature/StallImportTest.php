<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StallImportTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$values): string => implode('', $values));
        }
    }

    public function test_imports_valid_stalls_and_reports_invalid_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "Market Section,Location/Building,Stall Type,Length,Width,Rate per square meter,Initial Status\nProduce,Building A,Food,2,3,10,Available\nProduce,Building B,Food,bad,3,10,Available\nDry Goods,Building C,General,4,5,12,Occupied\n";

        $this->actingAs($admin)->post(route('stalls.import'), [
            'stall_file' => UploadedFile::fake()->createWithContent('stalls.csv', $csv),
        ])->assertRedirect(route('stalls'))
            ->assertSessionHas('success', '2 stalls imported successfully. 1 row(s) skipped.')
            ->assertSessionHas('import_errors', [['row' => 3, 'reason' => 'The length m field must be a number.']]);

        $this->assertDatabaseCount('stalls', 2);
    }

    public function test_all_invalid_stalls_are_not_imported(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "Market Section,Location/Building,Stall Type,Length,Width,Rate per square meter,Initial Status\nProduce,A,Food,0,3,10,Available\n";

        $this->actingAs($admin)->post(route('stalls.import'), [
            'stall_file' => UploadedFile::fake()->createWithContent('stalls.csv', $csv),
        ])->assertRedirect(route('stalls'))->assertSessionHas('error', 'No rows could be imported.');

        $this->assertDatabaseCount('stalls', 0);
    }

    public function test_wrong_stall_header_rejects_the_whole_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "wrong,header\nProduce,A,Food,2,3,10,Available\n";

        $this->actingAs($admin)->post(route('stalls.import'), [
            'stall_file' => UploadedFile::fake()->createWithContent('stalls.csv', $csv),
        ])->assertSessionHasErrors('stall_file');

        $this->assertDatabaseCount('stalls', 0);
    }

    public function test_stall_row_with_extra_columns_is_skipped(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "Market Section,Location/Building,Stall Type,Length,Width,Rate per square meter,Initial Status\nProduce,A,Food,2,3,10,Available,unexpected\nDry Goods,B,General,4,5,12,Occupied\n";

        $this->actingAs($admin)->post(route('stalls.import'), [
            'stall_file' => UploadedFile::fake()->createWithContent('stalls.csv', $csv),
        ])->assertRedirect(route('stalls'))
            ->assertSessionHas('success', '1 stalls imported successfully. 1 row(s) skipped.')
            ->assertSessionHas('import_errors', [['row' => 2, 'reason' => 'more columns than the header']]);

        $this->assertDatabaseCount('stalls', 1);
    }
}
