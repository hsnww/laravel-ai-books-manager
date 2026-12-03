<?php

use App\Http\Controllers\Api\AiRelayController;
use Illuminate\Support\Facades\Route;

// جهاز المعالجة (النموذج المحلي عبر المرحّل): يسأل كل بضع ثوانٍ حين يكون بلا عمل
Route::prefix('ai-relay')->middleware('throttle:120,1')->group(function () {
    Route::post('heartbeat', [AiRelayController::class, 'heartbeat']);
    Route::post('claim', [AiRelayController::class, 'claim']);
    Route::post('{id}/result', [AiRelayController::class, 'result'])->whereNumber('id');
});
