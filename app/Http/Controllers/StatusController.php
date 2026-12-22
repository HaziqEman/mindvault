<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\KnowledgeEntity;
use App\Models\KnowledgeRelationship;
use App\Services\OllamaService;
use Illuminate\Http\JsonResponse;

class StatusController extends Controller
{
    public function index(OllamaService $ollamaService): JsonResponse
    {
        return response()->json([
            'demo_mode' => (bool) config('services.demo_mode', false),
            'ollama_online' => $ollamaService->isAvailable(),
            'ollama_model' => (string) config('services.ollama.model', 'qwen3.5:4b'),
            'document_count' => Document::count(),
            'entity_count' => KnowledgeEntity::count(),
            'relationship_count' => KnowledgeRelationship::count(),
            'conversation_count' => Conversation::count(),
        ]);
    }
}
