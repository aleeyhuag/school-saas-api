<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Patch 13 — report card styles + skills & behaviour ratings.
     *
     *  - report_card_settings: which report-card style a school uses
     *    (classic / tick / comment). A school with no row uses "classic",
     *    exactly what every school gets today.
     *  - report_card_traits: the school's own list of skills & behaviour
     *    items (e.g. Punctuality, Neatness, Handwriting), in two categories.
     *  - report_card_trait_ratings: a 1-5 rating per student, per term, per trait.
     */
    public function up(): void
    {
        Schema::create('report_card_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('template', 20)->default('classic');
            $table->timestamps();
        });

        Schema::create('report_card_traits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('category', 20); // affective | psychomotor
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('report_card_trait_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trait_id')->constrained('report_card_traits')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1 (Poor) .. 5 (Excellent)
            $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'term_id', 'trait_id']);
            $table->index(['school_class_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_trait_ratings');
        Schema::dropIfExists('report_card_traits');
        Schema::dropIfExists('report_card_settings');
    }
};
