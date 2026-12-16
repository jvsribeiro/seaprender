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
        Schema::create('aptitudes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['classroom_id', 'position']);
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->date('assessed_on');
            $table->text('comment')->nullable();
            $table->text('next_step')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['classroom_id', 'user_id', 'assessed_on']);
            $table->index('user_id');
        });

        Schema::create('aptitude_assessment', function (Blueprint $table) {
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('aptitude_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');

            $table->primary(['assessment_id', 'aptitude_id']);
            $table->index('aptitude_id');
        });

        Schema::create('final_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('opinion');
            $table->text('next_step')->nullable();
            $table->json('aptitude_ids');
            $table->unsignedInteger('activities_done');
            $table->unsignedInteger('activities_total');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->unique(['classroom_id', 'user_id']);
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('final_reviews');
        Schema::dropIfExists('aptitude_assessment');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('aptitudes');
    }
};
