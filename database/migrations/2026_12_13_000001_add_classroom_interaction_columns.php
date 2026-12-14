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
        Schema::table('classrooms', function (Blueprint $table) {
            $table->json('point_rules')->nullable();
            $table->json('point_presets')->nullable();
            $table->boolean('shop_open')->default(false);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('pinned_at')->nullable();
            $table->boolean('comments_locked')->default(false);
        });

        Schema::table('post_likes', function (Blueprint $table) {
            $table->string('reaction', 16)->default('star');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('tours_seen')->nullable();
        });

        Schema::create('post_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body', 1000);
            $table->timestamps();

            $table->index(['post_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_comments');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tours_seen');
        });

        Schema::table('post_likes', function (Blueprint $table) {
            $table->dropColumn('reaction');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['pinned_at', 'comments_locked']);
        });

        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropColumn(['point_rules', 'point_presets', 'shop_open']);
        });
    }
};
