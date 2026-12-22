<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('opponent_name', 150);
            $table->date('match_date');
            $table->time('match_time');
            $table->string('venue', 150)->nullable();
            $table->enum('home_away', ['home', 'away']);
            $table->enum('status', ['Scheduled', 'Postponed', 'Cancelled', 'Completed'])->default('Scheduled');
            $table->unsignedSmallInteger('team_score')->nullable();
            $table->unsignedSmallInteger('opponent_score')->nullable();
            $table->foreignId('result_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('result_recorded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'match_date']);
            $table->index('status');
        });

        // Players who took part in a match (FR-32 / UC-11 step 5).
        Schema::create('match_player', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('player_id')->constrained()->restrictOnDelete();
            // FR-38: the user confirmed this player even though they were not Available.
            $table->boolean('confirmed_unavailable')->default(false);
            $table->timestamps();
            $table->unique(['match_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_player');
        Schema::dropIfExists('matches');
    }
};
