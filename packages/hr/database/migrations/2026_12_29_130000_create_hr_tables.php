<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 30)->nullable()->unique();
            $table->unsignedBigInteger('manager_employee_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 190)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('fiscal_code', 20)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('contract_type', 30)->default('permanent');
            $table->date('hired_at')->nullable();
            $table->date('terminated_at')->nullable();
            $table->decimal('weekly_hours', 5, 2)->default(40);
            $table->decimal('annual_leave_days', 5, 2)->default(26);
            $table->decimal('annual_rol_hours', 6, 2)->default(32);
            $table->string('iban', 34)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('manager_id');
        });

        Schema::create('hr_leave_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('unit', 10)->default('days'); // days | hours
            $table->string('color', 20)->default('brand');
            $table->boolean('requires_approval')->default(true);
            $table->boolean('deducts_balance')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_leave_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('allocated', 6, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('hr_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('quantity', 6, 2);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'end_date']);
        });

        Schema::create('hr_expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->decimal('default_rate', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_expense_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('draft')->index(); // draft | submitted | approved | rejected | reimbursed
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_expense_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_report_id')->constrained('hr_expense_reports')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('hr_expense_categories')->nullOnDelete();
            $table->date('expense_date');
            $table->string('description', 255);
            $table->decimal('amount', 12, 2);
            $table->string('payment_source', 20)->default('personal'); // personal | company_card
            $table->string('receipt_path', 500)->nullable();
            $table->string('receipt_name', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'hr_expense_items',
            'hr_expense_reports',
            'hr_expense_categories',
            'hr_leave_requests',
            'hr_leave_allocations',
            'hr_leave_types',
            'hr_employees',
            'hr_departments',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
