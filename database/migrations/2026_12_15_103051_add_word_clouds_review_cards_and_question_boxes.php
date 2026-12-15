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
        Schema::table('posts', function (Blueprint $table) {
            $table->json('cards')->nullable();
        });

        Schema::table('post_responses', function (Blueprint $table) {
            $table->json('words')->nullable();
            $table->json('missed_cards')->nullable();
        });

        Schema::create('post_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body', 300);
            $table->string('answer', 1000)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['post_id', 'answered_at']);
        });

        Schema::create('post_question_votes', function (Blueprint $table) {
            $table->foreignId('post_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['post_question_id', 'user_id']);
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_question_votes');
        Schema::dropIfExists('post_questions');

        Schema::table('post_responses', function (Blueprint $table) {
            $table->dropColumn(['words', 'missed_cards']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('cards');
        });
    }
};
