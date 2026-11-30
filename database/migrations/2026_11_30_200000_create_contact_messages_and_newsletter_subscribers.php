<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نموذج المراسلة (contact_messages) والقائمة البريدية (newsletter_subscribers).
 * المشتركون يؤكدون بريدهم أولًا (تأكيد مزدوج)، ثم يُضافون إلى قائمة لغتهم في Brevo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->string('subject', 190)->nullable();
            $table->text('message');
            $table->string('locale', 5)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('status', 20)->default('new')->index(); // new, read, archived
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('language', 30)->index();          // Arabic, English ...
            $table->string('locale', 5)->nullable();          // لغة الواجهة عند الاشتراك (لرسالة التأكيد)
            $table->string('status', 20)->default('pending')->index(); // pending, confirmed, unsubscribed
            $table->string('source', 40)->nullable();          // footer, home, register ...
            $table->string('ip', 45)->nullable();              // إثبات الموافقة
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('synced_at')->nullable();        // آخر إضافة ناجحة إلى Brevo
            $table->text('sync_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('contact_messages');
    }
};
