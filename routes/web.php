<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\SearchController;
use App\Services\OllamaService;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::post('/documents', [DocumentController::class, 'store']);
Route::get('/documents', [DocumentController::class, 'index']);
Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
Route::post('/search', [SearchController::class, 'search'])->middleware('throttle:30,1');
Route::get('/test-ollama', function (OllamaService $ollama) {
    if (! $ollama->isAvailable()) {
        return response()->json([
            'message' => 'Local Ollama is currently offline.',
        ], 503);
    }

    $answer = $ollama->generate(
        'Explain artificial intelligence in one simple sentence.'
    );

    return response()->json([
        'answer' => $answer,
    ]);
});
Route::post('/chat', [ChatController::class, 'chat'])->middleware('throttle:30,1');
Route::get('/conversations', [ChatController::class, 'getConversations']);
Route::delete('/conversations/{id}', [ChatController::class, 'deleteConversation']);
