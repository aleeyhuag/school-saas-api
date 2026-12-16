<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Students log in with their admission number, and the login looks it up with
     * LOWER(admission_number) = ?, which an ordinary index cannot help with — the
     * database had to read the whole students table (every school) on each student login.
     * An index on the lower-cased value makes that lookup direct. PostgreSQL only.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS students_admission_number_lower_idx ON students (LOWER(admission_number))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS students_admission_number_lower_idx');
        }
    }
};
