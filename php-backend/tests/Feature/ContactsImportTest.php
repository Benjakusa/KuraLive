<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ContactsImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('name');
            $table->string('role')->default('manager');
            $table->string('status')->default('Active');
            $table->integer('station_id')->nullable();
            $table->string('permissions')->default('edit');
            $table->string('submission_status')->default('Pending');
            $table->integer('manager_id')->nullable();
            $table->boolean('force_password_reset')->default(false);
            $table->timestampTz('created_at')->useCurrent();
        });
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->string('token', 64)->primary();
            $table->integer('user_id');
            $table->timestampTz('expires_at');
        });
        Schema::create('sms_contacts', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->string('phone');
            $table->string('name')->nullable();
            $table->string('county')->nullable();
            $table->string('constituency')->nullable();
            $table->string('ward')->nullable();
            $table->string('polling_station')->nullable();
            $table->string('group_label');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['manager_id', 'phone']);
        });
    }

    public function test_imports_csv_and_xlsx_contacts_for_the_current_manager(): void
    {
        DB::table('users')->insert(['email' => 'contacts-manager@example.test', 'password_hash' => 'hash', 'name' => 'Manager']);
        $managerId = DB::table('users')->where('email', 'contacts-manager@example.test')->value('id');
        $csvToken = str_repeat('c', 64);
        $xlsxToken = str_repeat('x', 64);
        DB::table('user_sessions')->insert([
            ['token' => $csvToken, 'user_id' => $managerId, 'expires_at' => now()->addDay()],
            ['token' => $xlsxToken, 'user_id' => $managerId, 'expires_at' => now()->addDay()],
        ]);

        $this->post('/api/contacts/import', [
            'file' => UploadedFile::fake()->createWithContent('voters.csv', "phone,name\n0712345678,Ada\n"),
            'group_label' => 'CSV import',
        ], ['Authorization' => 'Bearer '.$csvToken, 'Origin' => 'http://localhost:5173'])
            ->assertCreated()
            ->assertJson(['saved' => 1, 'skipped_invalid' => 0, 'group_label' => 'CSV import']);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['phone', 'name'], ['0712345679', 'Grace']]);
        $tempPath = tempnam(sys_get_temp_dir(), 'kuralive-contact-');
        (new Xlsx($spreadsheet))->save($tempPath);
        $spreadsheet->disconnectWorksheets();
        $content = file_get_contents($tempPath);
        unlink($tempPath);

        $this->post('/api/contacts/import', [
            'file' => UploadedFile::fake()->createWithContent('voters.xlsx', $content),
            'group_label' => 'XLSX import',
        ], ['Authorization' => 'Bearer '.$xlsxToken, 'Origin' => 'http://localhost:5173'])
            ->assertCreated()
            ->assertJson(['saved' => 1, 'skipped_invalid' => 0, 'group_label' => 'XLSX import']);

        $this->assertDatabaseHas('sms_contacts', ['manager_id' => $managerId, 'phone' => '+254712345678', 'name' => 'Ada']);
        $this->assertDatabaseHas('sms_contacts', ['manager_id' => $managerId, 'phone' => '+254712345679', 'name' => 'Grace']);
    }
}
