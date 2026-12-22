<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('justification');
            $table->string('budget_line');
            $table->string('contract_type', 20);
            $table->unsignedSmallInteger('positions_count')->default(1);
            $table->date('desired_start_date')->nullable();
            $table->string('location')->nullable();
            $table->string('tor_path')->nullable();
            $table->string('tor_name')->nullable();
            $table->string('status', 20)->default('brouillon')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recruitment_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('type', 20)->index();
            $table->string('contract_type', 20);
            $table->string('location');
            $table->unsignedSmallInteger('positions_count')->default(1);
            $table->string('summary', 300)->nullable();
            $table->text('description');
            $table->text('profile')->nullable();
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable()->index();
            $table->string('status', 20)->default('brouillon')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('alerts_sent_at')->nullable();
            $table->timestamp('grid_locked_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('posting_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('tracking_token', 64)->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('phone_normalized', 20)->nullable();
            $table->string('gender', 1)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('city')->nullable();
            $table->string('nationality')->nullable();
            $table->text('motivation')->nullable();
            $table->json('profile_snapshot')->nullable();
            $table->string('source', 20)->default('en_ligne');
            $table->string('source_note')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('recue')->index();
            $table->unsignedSmallInteger('reserve_rank')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('decision_notified_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();
            $table->index(['job_posting_id', 'email']);
            $table->index(['job_posting_id', 'phone_normalized']);
        });

        Schema::create('application_document', function (Blueprint $table) {
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->primary(['application_id', 'document_id']);
        });

        Schema::create('application_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('posting_question_id')->constrained()->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('application_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('job_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->foreignId('candidate_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('posting_type', 20)->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['job_alerts', 'application_status_logs', 'application_answers', 'application_document', 'applications', 'posting_questions', 'job_postings', 'recruitment_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
