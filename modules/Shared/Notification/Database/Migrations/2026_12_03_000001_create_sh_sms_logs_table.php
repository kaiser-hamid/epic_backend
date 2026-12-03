<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('sh_branches');
            $table->string('phone', 11);
            $table->text('message');
            $table->string('purpose');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->string('status');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();

            $table->index(['branch_id', 'created_at']);
            $table->index('status');
            $table->index('phone');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_sms_logs');
    }
};
