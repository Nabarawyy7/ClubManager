<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            $table->string('player_code', 30)->unique(); // the club's "Player ID" (FR-16)
            $table->string('full_name', 150);
            $table->date('date_of_birth');
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->string('position', 60)->nullable();
            $table->enum('availability_status', ['Available', 'Injured', 'Suspended', 'Unavailable'])
                ->default('Available');
            $table->boolean('is_archived')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'is_archived']);
            $table->index('full_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
