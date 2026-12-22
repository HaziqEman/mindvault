<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OllamaService
{
    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '';
    }

    public function isAvailable(bool $fresh = false): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $probe = function (): bool {
            try {
                $response = Http::timeout(2)->get($this->baseUrl() . '/api/tags');

                return $response->successful();
            } catch (\Throwable) {
                return false;
            }
        };

        if ($fresh || app()->runningUnitTests()) {
            return $probe();
        }

        return (bool) Cache::remember('mindvault.ollama_available', 15, $probe);
    }

    public function generate(string $prompt): string
    {
        $url = $this->baseUrl();

        if ($url === '') {
            throw new \RuntimeException('Ollama URL is not configured.');
        }

        $model = (string) config('services.ollama.model', 'qwen3.5:4b');

        $response = Http::timeout(180)->post(
            $url . '/api/generate',
            [
                'model' => $model,
                'prompt' => $prompt,
                'stream' => false,
                'think' => false,
            ]
        );

        $response->throw();

        return $response->json('response') ?? '';
    }

    private function baseUrl(): string
    {
        return rtrim(trim((string) config('services.ollama.url', '')), '/');
    }
}
