<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Patch 16 — a small "to do" list of result-published emails.
     *
     * Approving a class's results no longer sends the emails inside the request
     * (that is what made the Approve button time out for bigger classes). It
     * just adds a row here; the scheduler sends them in the background.
     */
    public function up(): void
    {
        Schema::create('result_publish_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('school_name');
            $table->string('status', 20)->default('pending'); // pending | processing | sent | failed
            $table->unsignedInteger('sent_count')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_publish_notices');
    }
};
