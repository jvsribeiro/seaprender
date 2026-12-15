<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Posts published before this option keep counting exactly as they did: quizzes, forms, reflections and polls
     * already were part of the progress of the students, the other posts were not.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('counts_as_activity')->default(false);
        });

        DB::table('posts')->whereIn('type', ['quiz', 'form', 'reflection', 'poll'])->update(['counts_as_activity' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('counts_as_activity');
        });
    }
};
