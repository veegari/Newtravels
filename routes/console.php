<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\TourBooking;
use App\Models\CarBooking;
use App\Services\SupplierBookingReconciliationService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Artisan::command('legacy:schema-audit {--json : Output the metadata report as JSON}', function () {
    $connection = \Illuminate\Support\Facades\DB::connection();

    if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->error('This read-only schema audit requires a MySQL or MariaDB connection.');

        return 1;
    }

    $tables = \Illuminate\Support\Facades\DB::select(
        'SELECT TABLE_NAME AS table_name, TABLE_TYPE AS table_type
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
         ORDER BY TABLE_NAME'
    );

    $columns = \Illuminate\Support\Facades\DB::select(
        'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name,
                COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable,
                COLUMN_KEY AS column_key, EXTRA AS extra
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
         ORDER BY TABLE_NAME, ORDINAL_POSITION'
    );

    $foreignKeys = \Illuminate\Support\Facades\DB::select(
        'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name,
                REFERENCED_TABLE_NAME AS referenced_table,
                REFERENCED_COLUMN_NAME AS referenced_column
         FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME IS NOT NULL
         ORDER BY TABLE_NAME, COLUMN_NAME'
    );

    $expectedTables = [
        'blogs', 'blogs_translations', 'blog_categories', 'cars', 'cars_bookings',
        'cars_suggestions', 'cms', 'cms_menu', 'cms_translations', 'countries',
        'currencies', 'flights', 'flights_airlines', 'flights_airports',
        'flights_bookings', 'flights_featured', 'flights_routes', 'flights_suggestions',
        'hotels', 'hotels_amenities', 'hotels_amenties_fk', 'hotels_bookings',
        'hotels_images', 'hotels_rooms', 'hotels_rooms_options', 'hotels_settings',
        'hotel_rate_contracts', 'hotel_contract_rates', 'hotels_suggestions',
        'hotels_translations', 'languages', 'locations', 'logs', 'markups', 'modules',
        'properties', 'properties_images', 'vacation_rentals', 'vacation_rentals_images',
        'vacation_rentals_blocks', 'vacation_rental_bookings', 'newsletter',
        'notifications', 'payment_gateways', 'rooms_amenties_fk', 'settings', 'tours',
        'tours_bookings', 'tours_exclusions', 'tours_exclusions_rel', 'tours_images',
        'tours_inclusions', 'tours_inclusions_rel', 'tours_itinerary',
        'tours_suggestions', 'tours_translations', 'tours_types', 'transactions',
        'users', 'users_roles', 'visa_bookings',
    ];

    $expectedColumns = [
        'users' => ['id', 'user_id', 'email', 'password', 'status', 'user_type'],
        'users_roles' => ['id', 'type_name', 'permissions'],
        'hotels_bookings' => ['booking_id', 'booking_ref_no', 'booking_status', 'payment_status'],
        'flights_bookings' => ['booking_id', 'booking_ref_no', 'booking_status', 'payment_status'],
        'tours_bookings' => ['booking_id', 'booking_ref_no', 'booking_status', 'payment_status'],
        'cars_bookings' => ['booking_id', 'booking_ref_no', 'booking_status', 'payment_status'],
        'vacation_rental_bookings' => ['booking_id', 'booking_ref_no'],
        'visa_bookings' => ['booking_id'],
    ];

    $tableNames = array_map(fn ($table) => $table->table_name, $tables);
    $columnsByTable = [];

    foreach ($columns as $column) {
        $columnsByTable[$column->table_name][] = $column->column_name;
    }

    $missingColumns = [];

    foreach ($expectedColumns as $table => $requiredColumns) {
        foreach ($requiredColumns as $column) {
            if (! in_array($column, $columnsByTable[$table] ?? [], true)) {
                $missingColumns[] = $table.'.'.$column;
            }
        }
    }

    $report = [
        'read_only' => true,
        'driver' => $connection->getDriverName(),
        'table_count' => count($tables),
        'column_count' => count($columns),
        'foreign_key_count' => count($foreignKeys),
        'missing_install_schema_tables' => array_values(array_diff($expectedTables, $tableNames)),
        'unexpected_tables' => array_values(array_diff($tableNames, $expectedTables)),
        'missing_expected_columns' => $missingColumns,
        'users_roles_has_user_id' => in_array('user_id', $columnsByTable['users_roles'] ?? [], true),
        'tables' => $tables,
        'columns' => $columns,
        'foreign_keys' => $foreignKeys,
    ];

    if ($this->option('json')) {
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return 0;
    }

    $this->info('Read-only PHPTravel database schema report');
    $this->line('Tables: '.count($tables).' | Columns: '.count($columns).' | Foreign keys: '.count($foreignKeys));
    $this->line('Missing install-schema tables: '.(count($report['missing_install_schema_tables']) ? implode(', ', $report['missing_install_schema_tables']) : 'none'));
    $this->line('Missing expected columns: '.(count($missingColumns) ? implode(', ', $missingColumns) : 'none'));
    $this->line('users_roles.user_id column: '.($report['users_roles_has_user_id'] ? 'present' : 'absent'));
    $this->line('No application rows were read or modified.');

    return 0;
})->purpose('Inspect the legacy MySQL schema without reading or changing application records');


Artisan::command('storage:migrate-public-images {--run : Copy files instead of showing a dry-run report}', function () {
    $source = \Illuminate\Support\Facades\Storage::disk('public_local');
    $target = \Illuminate\Support\Facades\Storage::disk('public');

    if (config('filesystems.disks.public.driver') !== 's3') {
        $this->error('The public disk is not configured as a Laravel Cloud/S3 bucket. Attach the bucket using the disk name "public", then redeploy.');
        return 1;
    }

    $files = collect($source->allFiles())->filter(
        fn (string $path): bool => str_starts_with($path, 'inventory/') || str_starts_with($path, 'houses/')
    )->values();

    $this->info(($this->option('run') ? 'Copying' : 'Dry run: found').' '.$files->count().' existing inventory image file(s).');

    $copied = 0;
    $skipped = 0;
    $failed = 0;

    foreach ($files as $path) {
        if ($target->exists($path)) {
            $skipped++;
            continue;
        }

        if (! $this->option('run')) {
            $this->line('Would copy: '.$path);
            continue;
        }

        $stream = $source->readStream($path);
        if (! is_resource($stream)) {
            $this->error('Could not read: '.$path);
            $failed++;
            continue;
        }

        try {
            if ($target->put($path, $stream)) {
                $copied++;
                $this->line('Copied: '.$path);
            } else {
                $failed++;
                $this->error('Could not write: '.$path);
            }
        } catch (\Throwable $exception) {
            $failed++;
            $this->error('Failed: '.$path.' — '.$exception->getMessage());
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    if (! $this->option('run')) {
        $this->comment('No files were changed. Run with --run to copy these files to the bucket.');
        return 0;
    }

    $this->info("Copied: {$copied}; already present: {$skipped}; failed: {$failed}.");
    $this->comment('Source files were retained. Verify the public listings before removing any local copies.');

    return $failed === 0 ? 0 : 1;
})->purpose('Safely copy existing inventory and house images from local public storage to the public Cloud bucket');
