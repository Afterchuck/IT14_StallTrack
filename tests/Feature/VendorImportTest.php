<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VendorImportTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$values): string => implode('', $values));
        }
    }

    public function test_imports_valid_vendors_and_skips_existing_and_duplicate_emails(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['email' => 'taken@example.com']);
        $csv = "first_name,last_name,email,mobile_number\nExisting,Account,taken@example.com,9123456789\nFirst,Vendor,first@example.com,9123456790\nDuplicate,Vendor,FIRST@example.com,9123456791\nSecond,Vendor,second@example.com,9123456792\n";

        $this->actingAs($admin)->post(route('vendors.import'), [
            'vendor_file' => UploadedFile::fake()->createWithContent('vendors.csv', $csv),
        ])->assertRedirect(route('vendors.index'))
            ->assertSessionHas('success', '2 vendors imported successfully. 2 row(s) skipped.')
            ->assertSessionHas('import_errors', [
                ['row' => 2, 'reason' => 'email is already assigned to an account or vendor'],
                ['row' => 4, 'reason' => 'duplicate email in this file'],
            ]);

        $this->assertDatabaseCount('vendors', 2);
        $this->assertDatabaseCount('users', 4);
    }

    public function test_all_invalid_vendors_are_not_imported(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "first_name,last_name,email,mobile_number\nBad,Row,invalid,123\n";

        $this->actingAs($admin)->post(route('vendors.import'), [
            'vendor_file' => UploadedFile::fake()->createWithContent('vendors.csv', $csv),
        ])->assertRedirect(route('vendors.index'))->assertSessionHas('error', 'No rows could be imported.');

        $this->assertDatabaseCount('vendors', 0);
    }

    public function test_wrong_vendor_header_rejects_the_whole_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "first,last,email,mobile\nFirst,Vendor,first@example.com,9123456789\n";

        $this->actingAs($admin)->post(route('vendors.import'), [
            'vendor_file' => UploadedFile::fake()->createWithContent('vendors.csv', $csv),
        ])->assertSessionHasErrors('vendor_file');

        $this->assertDatabaseCount('vendors', 0);
    }

    public function test_vendor_row_with_extra_columns_is_skipped(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "first_name,last_name,email,mobile_number\nExtra,Columns,extra@example.com,9123456789,ignored\nValid,Vendor,valid@example.com,9123456790\n";

        $this->actingAs($admin)->post(route('vendors.import'), [
            'vendor_file' => UploadedFile::fake()->createWithContent('vendors.csv', $csv),
        ])->assertRedirect(route('vendors.index'))
            ->assertSessionHas('success', '1 vendors imported successfully. 1 row(s) skipped.')
            ->assertSessionHas('import_errors', [['row' => 2, 'reason' => 'more columns than the header']]);

        $this->assertDatabaseCount('vendors', 1);
    }
}
