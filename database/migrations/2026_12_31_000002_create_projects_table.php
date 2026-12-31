<?php

use App\Enums\ProjectStatus;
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
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('name', 255);
            $table->text('objective');
            $table->text('description')->nullable();
            $table->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('product_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('team_size');
            $table->unsignedInteger('duration_weeks');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('has_external_customer')->default(false);
            $table->boolean('requires_contract')->default(false);
            $table->string('criticality', 30);
            $table->string('suggested_profile', 30);
            $table->string('profile', 30);
            $table->text('profile_override_reason')->nullable();
            $table->string('status', 30)->default(ProjectStatus::Draft->value);
            $table->timestamp('activated_at')->nullable();
            $table->unsignedInteger('next_item_number')->default(1);
            $table->timestamps();

            $table->index('status');
            $table->index('profile');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
