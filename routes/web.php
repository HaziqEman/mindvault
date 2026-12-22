<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\SearchController;
use App\Services\OllamaService;
use App\Http\Controllers\ChatController;




Route::view('/', 'app');
Route::post('/documents', [DocumentController::class, 'store']);
Route::get('/documents', [DocumentController::class, 'index']);
Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
Route::post('/search', [SearchController::class, 'search']);
Route::get('/test-ollama', function (OllamaService $ollama) {
    $answer = $ollama->generate(
        'Explain artificial intelligence in one simple sentence.'
    );

    return response()->json([
        'answer' => $answer,
    ]);
});
Route::post('/chat', [ChatController::class, 'chat']);
Route::get('/conversations', [ChatController::class, 'getConversations']);
Route::delete('/conversations/{id}', [ChatController::class, 'deleteConversation']);