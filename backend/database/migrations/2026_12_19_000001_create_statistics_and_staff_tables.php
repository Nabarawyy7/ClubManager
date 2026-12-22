<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deliverable 05:
 * - UC-05 / FR-33 performance indicators per sport.
 * - UC-15 / FR-34 to FR-36 player statistics per completed match.
 * - UC-06 / FR-21, FR-22 coach and staff records.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('sport_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            // FR-33: an indicator name is unique within its sport.
            $table->unique(['sport_id', 'name']);
        });

        Schema::create('player_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->restrictOnDelete();
            $table->foreignId('player_id')->constrained()->restrictOnDelete();
            $table->foreignId('sport_indicator_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('value');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One value per player, indicator and match.
            $table->unique(['match_id', 'player_id', 'sport_indicator_id'], 'player_statistics_entry_unique');
            $table->index(['player_id', 'sport_indicator_id']);
        });

        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('email', 150);
            $table->string('phone', 30)->nullable();
            $table->string('role_title', 80);
            $table->string('specialty', 120)->nullable();
            // FR-21: optional link to the person's sign-in account (one record per account).
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('player_statistics');
        Schema::dropIfExists('sport_indicators');
    }
};
