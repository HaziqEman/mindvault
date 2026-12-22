<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class OllamaService
{
    public function generate(string $prompt): string
    {
        $response = Http::timeout(180)->post(
            'http://127.0.0.1:11434/api/generate',
            [
                'model' => 'qwen3.5:4b',
                'prompt' => $prompt,
                'stream' => false,
            ]
        );

        $response->throw();

        return $response->json('response') ?? '';
    }
}

// Code	Purpose
// OllamaService	Laravel's connection to Ollama
// /api/generate	Ollama endpoint for generating text
// qwen3.5:4b	Your local LLM
// prompt	Instructions and text sent to the AI
// stream: false	Wait for the complete answer
// timeout(180)	Allow up to 3 minutes for generation