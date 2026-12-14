<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts created before the e-mail confirmation existed keep working: only new sign-ups confirm the address.
     */
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    /**
     * Nothing to undo: there is no way to tell which accounts were confirmed by this migration.
     */
    public function down(): void
    {
        //
    }
};
