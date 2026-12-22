<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\KnowledgeEntity;
use App\Models\KnowledgeRelationship;
use App\Services\EmbeddingService;
use App\Services\OllamaService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class MindVaultCoreTest extends TestCase
{
    use RefreshDatabase;

    private function mockOrthogonalEmbeddings(): void
    {
        $mock = Mockery::mock(EmbeddingService::class);
        $mock->shouldReceive('generate')->andReturn([[1.0, 0.0, 0.0]]);
        $this->app->instance(EmbeddingService::class, $mock);
    }

    private function createDocumentWithChunks(string $name, array $chunks): Document
    {
        $doc = Document::create([
            'original_name' => $name,
            'file_path' => 'documents/' . uniqid('', true) . '.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'extracted_text' => implode("\n", $chunks),
        ]);

        foreach ($chunks as $index => $content) {
            DocumentChunk::create([
                'document_id' => $doc->id,
                'chunk_index' => $index,
                'content' => $content,
                'character_count' => mb_strlen($content),
                'embedding' => [0.0, 1.0, 0.0], // orthogonal to query vector [1,0,0]
            ]);
        }

        return $doc;
    }

    public function test_search_finds_names_via_keyword_and_entity_matching_despite_low_vector_similarity(): void
    {
        $this->mockOrthogonalEmbeddings();

        $doc = $this->createDocumentWithChunks('ITT420 DraftRedEye.pdf', [
            'Project prepared by Mohamad Harith Yusri Bin Mohd Zamzani for ITT420.',
        ]);

        $entity = KnowledgeEntity::create([
            'name' => 'Mohamad Harith Yusri Bin Mohd Zamzani',
            'type' => 'Person',
            'description' => 'Student preparing the tender project document',
        ]);

        DB::table('knowledge_entity_document')->insert([
            'knowledge_entity_id' => $entity->id,
            'document_id' => $doc->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['Harith', 'Find harith'] as $query) {
            $response = $this->postJson('/search', ['query' => $query]);

            $response->assertOk()
                ->assertJsonCount(1, 'results')
                ->assertJsonPath('results.0.document_name', 'ITT420 DraftRedEye.pdf');
        }
    }

    public function test_search_filters_short_junk_chunks_and_deduplicates_identical_chunks(): void
    {
        $this->mockOrthogonalEmbeddings();

        $shared = 'Laravel is a modern PHP web framework used to build MindVault.';

        $this->createDocumentWithChunks('First.pdf', [
            'DN).',
            $shared,
        ]);

        $this->createDocumentWithChunks('Second.pdf', [
            $shared,
        ]);

        $response = $this->postJson('/search', ['query' => 'Laravel']);

        $response->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.document_name', 'Second.pdf');
    }

    public function test_chat_handles_greeting_without_calling_ollama(): void
    {
        $this->createDocumentWithChunks('Resume.pdf', [
            'Muhammad Haziq Aiman built MindVault using Laravel and React.',
        ]);

        $ollama = Mockery::mock(OllamaService::class);
        $ollama->shouldReceive('isAvailable')->andReturn(true);
        $ollama->shouldNotReceive('generate');
        $this->app->instance(OllamaService::class, $ollama);

        $response = $this->postJson('/chat', ['query' => 'hi']);

        $response->assertOk()
            ->assertJsonPath('sources', [])
            ->assertJsonPath('query', 'hi')
            ->assertJsonPath('demo_fallback', false);

        $this->assertStringContainsString("Hi! I'm MindVault", $response->json('answer'));
        $this->assertStringContainsString('1 document', $response->json('answer'));
    }

    public function test_chat_injects_knowledge_graph_context_and_conversation_history_into_prompt(): void
    {
        $this->mockOrthogonalEmbeddings();

        $doc = $this->createDocumentWithChunks('Tender.pdf', [
            'DrRED.ai is proposed by SHAAH Sdn Bhd for the National Institutes of Health.',
        ]);

        $project = KnowledgeEntity::create([
            'name' => 'DrRED.ai',
            'type' => 'Project',
            'description' => 'AI diagnostic support model',
        ]);

        $org = KnowledgeEntity::create([
            'name' => 'SHAAH Sdn Bhd',
            'type' => 'Organization',
            'description' => 'Company proposing the tender',
        ]);

        $rel = KnowledgeRelationship::create([
            'source_entity_id' => $project->id,
            'target_entity_id' => $org->id,
            'relationship_type' => 'PROPOSED_BY',
            'description' => 'Proposed by SHAAH Sdn Bhd',
        ]);

        DB::table('knowledge_entity_document')->insert([
            [
                'knowledge_entity_id' => $project->id,
                'document_id' => $doc->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'knowledge_entity_id' => $org->id,
                'document_id' => $doc->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('knowledge_relationship_document')->insert([
            'knowledge_relationship_id' => $rel->id,
            'document_id' => $doc->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $conversation = Conversation::create(['title' => 'DrRED discussion']);
        $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Tell me about DrRED.ai',
        ]);
        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'DrRED.ai is an AI diagnostic support model.',
            'sources' => [],
        ]);

        $capturedPrompt = '';
        $ollama = Mockery::mock(OllamaService::class);
        $ollama->shouldReceive('isAvailable')->andReturn(true);
        $ollama->shouldReceive('generate')
            ->once()
            ->with(Mockery::on(function (string $prompt) use (&$capturedPrompt) {
                $capturedPrompt = $prompt;

                return true;
            }))
            ->andReturn('DrRED.ai was proposed by SHAAH Sdn Bhd.');
        $this->app->instance(OllamaService::class, $ollama);

        $response = $this->postJson('/chat', [
            'query' => 'Who proposed it?',
            'conversation_id' => $conversation->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('answer', 'DrRED.ai was proposed by SHAAH Sdn Bhd.')
            ->assertJsonPath('conversation_id', $conversation->id)
            ->assertJsonPath('demo_fallback', false);

        $this->assertStringContainsString('Conversation History:', $capturedPrompt);
        $this->assertStringContainsString('Tell me about DrRED.ai', $capturedPrompt);
        $this->assertStringContainsString('Knowledge Graph Context:', $capturedPrompt);
        $this->assertStringContainsString('PROPOSED_BY', $capturedPrompt);
        $this->assertStringContainsString('SHAAH Sdn Bhd', $capturedPrompt);
        $this->assertStringContainsString('Document Context:', $capturedPrompt);
    }

    public function test_chat_falls_back_gracefully_when_ollama_is_offline(): void
    {
        config([
            'services.ai.url' => '',
            'services.ollama.url' => '',
        ]);

        $this->seed(DemoDataSeeder::class);

        $response = $this->postJson('/chat', ['query' => 'MediScan AI security']);

        $response->assertOk()
            ->assertJsonPath('demo_fallback', true);

        $this->assertNotEmpty($response->json('sources'));
        $this->assertStringContainsString('Local Ollama Offline', $response->json('answer'));
        $this->assertStringContainsString('Knowledge Graph Matches', $response->json('answer'));
        $this->assertStringContainsString('Top Document Excerpts', $response->json('answer'));
    }

    public function test_status_endpoint_returns_live_counts_and_flags(): void
    {
        config([
            'services.demo_mode' => true,
            'services.ollama.url' => '',
        ]);

        $this->seed(DemoDataSeeder::class);

        $response = $this->getJson('/api/status');

        $response->assertOk()
            ->assertJsonPath('demo_mode', true)
            ->assertJsonPath('ollama_online', false)
            ->assertJsonPath('document_count', 4)
            ->assertJsonPath('entity_count', 20)
            ->assertJsonPath('relationship_count', 28)
            ->assertJsonPath('conversation_count', 2);
    }

    public function test_demo_mode_blocks_uploads_and_deletes(): void
    {
        config(['services.demo_mode' => true]);

        $doc = $this->createDocumentWithChunks('Sample.pdf', [
            'Sample document chunk content for testing read-only mode.',
        ]);
        $conversation = Conversation::create(['title' => 'Sample chat']);

        $this->postJson('/documents', [
            'file' => UploadedFile::fake()->create('test.txt', 1, 'text/plain'),
        ])->assertForbidden();

        $this->deleteJson("/documents/{$doc->id}")->assertForbidden();
        $this->deleteJson("/conversations/{$conversation->id}")->assertForbidden();

        $this->assertDatabaseHas('documents', ['id' => $doc->id]);
        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
    }

    public function test_demo_seeder_is_idempotent_and_searchable_without_python_service(): void
    {
        config(['services.ai.url' => '']);

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(4, Document::count());
        $this->assertSame(20, KnowledgeEntity::count());
        $this->assertSame(28, KnowledgeRelationship::count());
        $this->assertSame(2, Conversation::count());

        $this->postJson('/search', ['query' => 'Alex Chen'])
            ->assertOk()
            ->assertJsonPath('results.0.document_name', 'Engineering_Internship_Logbook.pdf');

        $mediScanDocs = collect(
            $this->postJson('/search', ['query' => 'MediScan AI'])
                ->assertOk()
                ->json('results')
        )->pluck('document_name')->all();

        $this->assertContains('Clinical_AI_Proposal_Overview.docx', $mediScanDocs);

        $summaryResponse = $this->postJson('/search', ['query' => 'Summarize my uploaded documents'])
            ->assertOk();

        $this->assertCount(4, $summaryResponse->json('results'));
        $this->assertSame('overview', $summaryResponse->json('results.0.match_type'));
    }

    public function test_knowledge_graph_endpoint_returns_nodes_and_edges(): void
    {
        $source = KnowledgeEntity::create(['name' => 'Haziq', 'type' => 'Person']);
        $target = KnowledgeEntity::create(['name' => 'Laravel', 'type' => 'Technology']);

        KnowledgeRelationship::create([
            'source_entity_id' => $source->id,
            'target_entity_id' => $target->id,
            'relationship_type' => 'KNOWS',
        ]);

        $response = $this->getJson('/api/knowledge-graph');

        $response->assertOk()
            ->assertJsonCount(2, 'nodes')
            ->assertJsonCount(1, 'edges')
            ->assertJsonPath('edges.0.label', 'KNOWS');
    }

    public function test_delete_conversation_removes_record(): void
    {
        config(['services.demo_mode' => false]);

        $conversation = Conversation::create(['title' => 'Temp chat']);

        $response = $this->deleteJson("/conversations/{$conversation->id}");

        $response->assertOk()
            ->assertJsonPath('message', 'Conversation deleted successfully');

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
    }
}
