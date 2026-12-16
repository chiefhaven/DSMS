<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            $table->text('body')->change();
            $table->string('email_subject')->nullable();
            $table->string('email_greeting')->nullable();
            $table->text('email_intro')->nullable();
            $table->text('email_outro')->nullable();
            $table->string('email_action_text')->nullable();
            $table->string('email_salutation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropColumn([
                'email_subject',
                'email_greeting',
                'email_intro',
                'email_outro',
                'email_action_text',
                'email_salutation',
            ]);
        });
    }
};
