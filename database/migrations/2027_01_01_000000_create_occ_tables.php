<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 10); // opening | closing
            $table->string('frequency', 10); // daily | weekly | monthly
            $table->unsignedTinyInteger('weekday')->nullable(); // 1 = Monday
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->boolean('photo_required')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checklist_runs', function (Blueprint $table) {
            $table->id();
            // Records are audit history: deleting a template keeps them.
            $table->foreignId('checklist_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->constrained();
            $table->string('name');
            $table->string('type', 10);
            $table->date('business_date');
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('deadline_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->boolean('is_late')->default(false);
            $table->string('cover_note')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('alerted_at')->nullable();
            $table->timestamps();
            $table->unique(['checklist_template_id', 'branch_id', 'business_date'], 'checklist_runs_once');
            $table->index(['branch_id', 'business_date']);
        });

        Schema::create('checklist_run_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_run_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->boolean('photo_required')->default(false);
            $table->boolean('is_done')->default(false);
            $table->string('skip_reason')->nullable();
            $table->string('note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('task_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('instruction')->nullable();
            $table->string('frequency', 10);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->time('due_time');
            $table->boolean('needs_photos')->default(true);
            $table->boolean('needs_approval')->default(false);
            $table->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignee_role', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('occ_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 30)->nullable();
            $table->string('name');
            $table->text('instruction')->nullable();
            $table->boolean('needs_photos')->default(true);
            $table->boolean('needs_approval')->default(false);
            $table->date('business_date');
            $table->dateTime('due_at');
            $table->string('status', 20)->default('due'); // due | pending_approval | done | overdue
            $table->string('note', 500)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->boolean('is_late')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->string('cover_note')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['task_template_id', 'branch_id', 'business_date'], 'occ_tasks_once');
            $table->index(['branch_id', 'status']);
        });

        Schema::create('capture_photos', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject'); // checklist run item or task
            $table->string('kind', 10); // item | before | after
            $table->string('path');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('taken_at');
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('replacement_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 500);
            $table->string('attachment_path')->nullable();
            $table->string('status', 30);
            $table->dateTime('replacement_accepted_at')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('manager_approved_at')->nullable();
            $table->foreignId('final_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('final_approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('rejected_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'start_date']);
        });

        Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ([
            'leave_requests', 'capture_photos', 'occ_tasks', 'task_templates',
            'checklist_run_items', 'checklist_runs', 'checklist_template_items', 'checklist_templates',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        // The owner role is left in place: users may already hold it.
    }
};
