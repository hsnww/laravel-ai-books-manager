<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طلبات النموذج المحلي عبر المرحّل: العامل في الموقع يضع الطلب وينتظر، وجهاز المعالجة يسحبه
 * ويرد بجواب Ollama كما هو. جدول جديد فقط؛ لا يمس أي جدول قائم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_relay_requests', function (Blueprint $table) {
            $table->id();
            // جسم طلب chat/completions كاملًا (JSON) كما يُرسل إلى Ollama
            $table->longText('payload');
            // pending | claimed | done | failed | expired
            $table->string('status', 16)->default('pending')->index();
            // حالة HTTP من Ollama وجسم جوابه كما هو (يفسّره الموقع)
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->longText('response')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_relay_requests');
    }
};
