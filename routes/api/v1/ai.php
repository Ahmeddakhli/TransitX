<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\AssistantChatController;

Route::middleware(['auth:sanctum', 'tenant.scope'])->group(function (): void {
    Route::post('/assistant/chat', [AssistantChatController::class, 'chat'])->name('assistant.chat');
});
