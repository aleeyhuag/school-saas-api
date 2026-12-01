<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dates shown on the report card. end_date (already there) stays the term's
        // own end; these two are what the principal fills in each term.
        Schema::table('terms', function (Blueprint $table) {
            $table->date('closing_date')->nullable()->after('end_date');
            $table->date('next_term_begins')->nullable()->after('closing_date');
        });

        // The principal's remark on each student's report card for a term.
        // A remark is a DRAFT until the principal applies it; only applied
        // remarks appear on the report card.
        Schema::create('report_card_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->text('comment');
            $table->string('source', 10)->default('manual'); // ai | auto | manual
            $table->boolean('is_applied')->default(false);
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'term_id']);
            $table->index(['school_class_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_comments');

        Schema::table('terms', function (Blueprint $table) {
            $table->dropColumn(['closing_date', 'next_term_begins']);
        });
    }
};
