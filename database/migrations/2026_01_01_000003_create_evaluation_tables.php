<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('membre');
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['job_posting_id', 'user_id']);
        });

        Schema::create('conflict_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->boolean('has_conflict');
            $table->string('comment', 500)->nullable();
            $table->timestamp('declared_at');
            $table->unique(['user_id', 'application_id']);
        });

        Schema::create('screening_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->text('guidance')->nullable();
            $table->string('type', 20);
            $table->decimal('max_score', 6, 2)->nullable();
            $table->decimal('weight', 6, 2)->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('screening_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('screening_criterion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('passed')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
            $table->unique(['application_id', 'screening_criterion_id', 'user_id'], 'screening_scores_unique');
        });

        Schema::create('tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('title');
            $table->dateTime('scheduled_at')->nullable();
            $table->string('location')->nullable();
            $table->string('visio_link')->nullable();
            $table->decimal('max_score', 6, 2)->default(20);
            $table->decimal('weight', 6, 2)->default(1);
            $table->decimal('eliminatory_threshold', 6, 2)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('test_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->timestamp('convoked_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->boolean('absent')->default(false);
            $table->decimal('score', 6, 2)->nullable();
            $table->string('comment', 500)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('qcm_token', 64)->nullable()->unique();
            $table->timestamps();
            $table->unique(['test_id', 'application_id']);
        });

        Schema::create('interview_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained()->cascadeOnDelete();
            $table->string('label', 500);
            $table->decimal('max_score', 6, 2)->default(5);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('interview_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('score', 6, 2);
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
            $table->unique(['interview_question_id', 'application_id', 'user_id'], 'interview_scores_unique');
        });

        Schema::create('qcm_questions', function (Blueprint $table) {
            $table->id();
            $table->string('category')->nullable()->index();
            $table->text('text');
            $table->json('options');
            $table->unsignedTinyInteger('correct_option');
            $table->decimal('points', 5, 2)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qcm_question_test', function (Blueprint $table) {
            $table->foreignId('test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('qcm_question_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['test_id', 'qcm_question_id']);
        });

        Schema::create('qcm_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_participation_id')->unique()->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('deadline_at');
            $table->dateTime('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('final_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->text('recommendation');
            $table->longText('snapshot');
            $table->string('pdf_path');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
            $table->unique(['job_posting_id', 'version']);
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->json('variables')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor');
            $table->string('action', 60)->index();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description', 500);
            $table->json('properties')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'settings', 'email_templates', 'final_reports', 'qcm_attempts', 'qcm_question_test', 'qcm_questions', 'interview_scores', 'interview_questions', 'test_participations', 'tests', 'screening_scores', 'screening_criteria', 'conflict_declarations', 'committee_members'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
