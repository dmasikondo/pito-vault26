<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The conversation between a reporter and the staff handling their case.
     */
    public function up(): void
    {
        Schema::create('report_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // staff only, empty for the reporter
            $table->boolean('from_reporter');
            $table->text('body');
            $table->uuid('submission_id'); // sent by the form, so a repeated submit is saved only once
            $table->timestamps();

            $table->unique(['report_id', 'submission_id']);
        });

        Schema::table('report_attachments', function (Blueprint $table) {
            $table->foreignId('report_message_id')->nullable()->after('report_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('report_attachments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('report_message_id');
        });

        Schema::dropIfExists('report_messages');
    }
};
