<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['quizzes', 'forms'] as $activities) {
            Schema::table($activities, function (Blueprint $table) {
                $table->unsignedSmallInteger('points')->nullable();
                $table->string('points_timing', 10)->default('instant');
            });
        }

        Schema::table('question_games', function (Blueprint $table) {
            $table->json('point_settings')->nullable();
        });

        Schema::table('live_quizzes', function (Blueprint $table) {
            $table->json('point_settings')->nullable();
            $table->timestamp('points_granted_at')->nullable();
            $table->timestamp('answers_published_at')->nullable();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedSmallInteger('interaction_points')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('interaction_points');
        });

        Schema::table('live_quizzes', function (Blueprint $table) {
            $table->dropColumn(['point_settings', 'points_granted_at', 'answers_published_at']);
        });

        Schema::table('question_games', function (Blueprint $table) {
            $table->dropColumn('point_settings');
        });

        foreach (['forms', 'quizzes'] as $activities) {
            Schema::table($activities, function (Blueprint $table) {
                $table->dropColumn(['points', 'points_timing']);
            });
        }
    }
};
