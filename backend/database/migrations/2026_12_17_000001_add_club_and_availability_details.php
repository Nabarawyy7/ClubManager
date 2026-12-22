<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deliverable 04 improvements:
 * - FR-07 club general information (one row for the club).
 * - UC-12 / FR-37 availability details on each player.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 255)->nullable();
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('players', function (Blueprint $table) {
            // Administrative note only: the system gives no diagnosis or treatment advice (FR-37).
            $table->string('availability_note', 255)->nullable()->after('availability_status');
            $table->date('expected_return_date')->nullable()->after('availability_note');
            $table->timestamp('availability_updated_at')->nullable()->after('expected_return_date');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn(['availability_note', 'expected_return_date', 'availability_updated_at']);
        });

        Schema::dropIfExists('clubs');
    }
};
