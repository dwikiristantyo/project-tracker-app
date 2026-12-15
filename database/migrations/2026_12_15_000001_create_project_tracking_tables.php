<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('project_code')->nullable()->unique();
            $table->string('title');
            $table->string('requester_name');
            $table->string('requester_email');
            $table->json('cc_emails')->nullable();
            $table->string('department');
            $table->string('proposal_signed_pdf');
            $table->string('it_head_signed_proposal_pdf')->nullable();
            $table->string('proposal_sign_token')->nullable()->unique();
            $table->string('status')->default('submitted')->index();
            $table->text('rejection_reason')->nullable();
            $table->unsignedTinyInteger('overall_progress')->default(5);
            $table->string('tracking_token')->unique();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('project_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('stage_type');
            $table->date('planned_from')->nullable();
            $table->date('planned_to')->nullable();
            $table->date('completed_date')->nullable();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->string('sla_text')->nullable();
            $table->string('draft_pdf_path')->nullable();
            $table->string('user_signed_pdf_path')->nullable();
            $table->string('it_head_signed_pdf_path')->nullable();
            $table->string('sign_token')->nullable()->unique();
            $table->timestamp('sign_expires_at')->nullable();
            $table->text('sign_rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'stage_type']);
        });

        Schema::create('stage_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_stage_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->date('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('acceptance_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('test_type');
            $table->string('access_token')->nullable()->unique();
            $table->date('testing_from')->nullable();
            $table->date('testing_to')->nullable();
            $table->boolean('is_passed_all')->default(false);
            $table->string('signed_pdf_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('acceptance_test_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acceptance_test_id')->constrained()->cascadeOnDelete();
            $table->string('objective_title');
            $table->text('expected_result');
            $table->string('status')->default('pending');
            $table->date('tested_at')->nullable();
            $table->text('bug_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('project_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('actor_label');
            $table->string('action');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('project_sequences', function (Blueprint $table) {
            $table->string('year_month', 4)->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_sequences');
        Schema::dropIfExists('project_logs');
        Schema::dropIfExists('acceptance_test_items');
        Schema::dropIfExists('acceptance_tests');
        Schema::dropIfExists('stage_objectives');
        Schema::dropIfExists('project_stages');
        Schema::dropIfExists('projects');
    }
};
