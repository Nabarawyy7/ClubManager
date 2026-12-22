<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique(); // FR-08: unique within the club
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            // NFR-22: foreign keys; restrictOnDelete stops orphan records (FR-45).
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('category', 100)->default('');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['sport_id', 'name', 'category']); // FR-11
        });

        Schema::create('coach_team', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']); // FR-13: no duplicate assignment
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_team');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('sports');
    }
};
