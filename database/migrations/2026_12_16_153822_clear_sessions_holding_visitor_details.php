<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sessions saved before this version hold visitors' internet addresses and,
     * for some, a tracking token. Remove them all. Everyone is signed out once.
     */
    public function up(): void
    {
        $connection = config('session.connection');
        $table = config('session.table', 'sessions');

        if (Schema::connection($connection)->hasTable($table)) {
            DB::connection($connection)->table($table)->delete();
        }
    }

    /**
     * Deleted sessions cannot be restored; people simply sign in again.
     */
    public function down(): void
    {
        //
    }
};
