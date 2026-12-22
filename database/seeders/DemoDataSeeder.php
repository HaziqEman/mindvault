<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\KnowledgeEntity;
use App\Models\KnowledgeRelationship;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (Document::count() > 0) {
            return;
        }

        DB::transaction(function () {
            $documentsSpec = [
                'architecture' => [
                    'original_name' => 'MindVault_Architecture_Spec.pdf',
                    'file_path' => 'demo/MindVault_Architecture_Spec.pdf',
                    'mime_type' => 'application/pdf',
                    'file_size' => 248320,
                    'chunks' => [
                        'MindVault is a local-first AI knowledge workspace built with Laravel 13, React 19, and Tailwind CSS. Users upload PDF, DOCX, and TXT files which are parsed into overlapping text chunks, indexed for hybrid retrieval, and transformed into an interactive Knowledge Graph.',
                        'The RetrievalService combines semantic embeddings from a Python FastAPI service running all-MiniLM-L6-v2 with keyword scoring and Knowledge Graph entity matching. This Hybrid GraphRAG pipeline prevents exact names and technical acronyms from being missed by vector thresholds alone.',
                        'For language generation, MindVault connects to a local Ollama instance running Qwen 3.5 so private documents never leave the user machine. During public portfolio demos, graceful demo mode keeps hybrid search, graph exploration, and pre-saved conversations available even when Ollama is offline.',
                        'Data storage uses SQLite for portable local development with a future roadmap toward PostgreSQL and pgvector for large-scale vector similarity search. Role-Based Access Control and read-only demo guards protect pre-loaded sample data from accidental changes.',
                    ],
                ],
                'logbook' => [
                    'original_name' => 'Engineering_Internship_Logbook.pdf',
                    'file_path' => 'demo/Engineering_Internship_Logbook.pdf',
                    'mime_type' => 'application/pdf',
                    'file_size' => 184910,
                    'chunks' => [
                        'Intern Alex Chen joined NovaTech Labs as a Backend Engineering Intern. During weeks one to four, Alex built REST APIs using Laravel and PostgreSQL while containerizing local development services with Docker Compose.',
                        'In weeks five to eight, Alex implemented background job queues with Redis to process document parsing asynchronously. This reduced upload response latency and improved reliability for larger PDF reports.',
                        'For the capstone internship project, Alex built Logbook Assistant, a prototype that summarizes weekly engineering logs using Retrieval-Augmented Generation. Mentor Priya Nair reviewed the architecture and guided evaluation testing.',
                        'The internship concluded with a knowledge-transfer presentation showing how the MindVault project reused the same Laravel API patterns, document chunking approach, and GraphRAG design.',
                    ],
                ],
                'proposal' => [
                    'original_name' => 'Clinical_AI_Proposal_Overview.docx',
                    'file_path' => 'demo/Clinical_AI_Proposal_Overview.docx',
                    'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'file_size' => 312450,
                    'chunks' => [
                        'NovaTech Labs proposed MediScan AI to HealthCore Institute as an AI-assisted diagnostic support platform for screening medical imagery. The system aims to reduce manual triage time while keeping clinicians in full control of final decisions.',
                        'The imaging pipeline uses PyTorch and Computer Vision models trained to classify high-risk visual anomalies. Supporting clinical notes are indexed with Retrieval-Augmented Generation so clinicians receive grounded guideline citations alongside predictions.',
                        'System integration exposes a secure web portal built with Laravel and React, protected by OAuth2 authentication and Role-Based Access Control. All API communication and medical record transfers are encrypted in transit using TLS 1.3.',
                        'Project governance emphasizes transparent evaluation metrics, audit logging, and strict compliance with healthcare data privacy standards before moving beyond pilot testing at HealthCore Institute.',
                    ],
                ],
                'security' => [
                    'original_name' => 'ML_Security_Notes.txt',
                    'file_path' => 'demo/ML_Security_Notes.txt',
                    'mime_type' => 'text/plain',
                    'file_size' => 14280,
                    'chunks' => [
                        'AI applications that retrieve external documents must defend against the OWASP LLM Top 10, especially Prompt Injection. Untrusted text inside uploaded PDFs should always be framed strictly as data context rather than system instructions.',
                        'Defense-in-depth combines Role-Based Access Control at the application layer with rate limiting on search and chat endpoints. Both MindVault and MediScan AI enforce least-privilege access so users only query authorized collections.',
                        'Encrypting all service-to-service and client traffic with TLS 1.3 prevents credential theft and eavesdropping. Sensitive API endpoints such as authentication and medical data retrieval additionally require OAuth2 bearer tokens.',
                    ],
                ],
            ];

            $docs = [];
            foreach ($documentsSpec as $key => $spec) {
                $doc = Document::create([
                    'original_name' => $spec['original_name'],
                    'file_path' => $spec['file_path'],
                    'mime_type' => $spec['mime_type'],
                    'file_size' => $spec['file_size'],
                    'extracted_text' => implode("\n\n", $spec['chunks']),
                ]);

                foreach ($spec['chunks'] as $index => $content) {
                    DocumentChunk::create([
                        'document_id' => $doc->id,
                        'chunk_index' => $index,
                        'content' => $content,
                        'character_count' => mb_strlen($content),
                        'embedding' => null,
                    ]);
                }

                $docs[$key] = $doc;
            }

            $entitiesSpec = [
                'alex' => ['Alex Chen', 'Person', 'Backend Engineering Intern who built MindVault and Logbook Assistant', ['logbook', 'architecture']],
                'priya' => ['Priya Nair', 'Person', 'Senior engineering mentor supervising internship architecture reviews', ['logbook']],
                'novatech' => ['NovaTech Labs', 'Organization', 'Engineering company proposing MediScan AI and hosting internships', ['logbook', 'proposal']],
                'healthcore' => ['HealthCore Institute', 'Organization', 'Clinical partner evaluating the MediScan AI platform', ['proposal']],
                'mindvault' => ['MindVault', 'Project', 'Local-first AI knowledge workspace with Hybrid GraphRAG', ['architecture', 'logbook', 'security']],
                'mediscan' => ['MediScan AI', 'Project', 'AI-assisted diagnostic support platform for medical imagery', ['proposal', 'security']],
                'logbook_app' => ['Logbook Assistant', 'Project', 'Prototype summarizing weekly engineering internship logs', ['logbook']],
                'laravel' => ['Laravel', 'Technology', 'PHP backend framework powering APIs and orchestration', ['architecture', 'logbook', 'proposal']],
                'react' => ['React', 'Technology', 'Frontend library powering the MindVault and MediScan portals', ['architecture', 'proposal']],
                'ollama' => ['Ollama', 'Technology', 'Local LLM runtime hosting Qwen 3.5 for private inference', ['architecture']],
                'fastapi' => ['FastAPI', 'Technology', 'Python microservice serving MiniLM text embeddings', ['architecture']],
                'docker' => ['Docker', 'Technology', 'Container platform used to package services consistently', ['logbook']],
                'redis' => ['Redis', 'Technology', 'In-memory queue backend used for async document jobs', ['logbook']],
                'pytorch' => ['PyTorch', 'Technology', 'Deep learning framework driving MediScan AI image models', ['proposal']],
                'rag' => ['Retrieval-Augmented Generation', 'Concept', 'Grounds LLM answers using retrieved document context', ['architecture', 'logbook', 'proposal']],
                'cv' => ['Computer Vision', 'Skill', 'Image classification technique used in diagnostic screening', ['proposal']],
                'oauth2' => ['OAuth2', 'Technology', 'Token-based authentication securing clinical API access', ['proposal', 'security']],
                'tls' => ['TLS 1.3', 'Technology', 'Transport encryption securing API and medical data transfers', ['proposal', 'security']],
                'rbac' => ['Role-Based Access Control', 'Concept', 'Authorization model enforcing least-privilege document access', ['architecture', 'proposal', 'security']],
                'owasp' => ['OWASP LLM Top 10', 'Concept', 'Security standard guiding Prompt Injection defenses', ['security']],
            ];

            $entities = [];
            foreach ($entitiesSpec as $key => [$name, $type, $description, $docKeys]) {
                $entity = KnowledgeEntity::create([
                    'name' => $name,
                    'type' => $type,
                    'description' => $description,
                ]);

                foreach ($docKeys as $docKey) {
                    DB::table('knowledge_entity_document')->insertOrIgnore([
                        'knowledge_entity_id' => $entity->id,
                        'document_id' => $docs[$docKey]->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $entities[$key] = $entity;
            }

            $relationshipsSpec = [
                ['alex', 'novatech', 'WORKED_AT', 'Completed backend engineering internship at NovaTech Labs', ['logbook']],
                ['priya', 'novatech', 'WORKS_AT', 'Mentors interns and leads architecture reviews', ['logbook']],
                ['priya', 'alex', 'MENTORED', 'Guided evaluation testing for Logbook Assistant', ['logbook']],
                ['alex', 'mindvault', 'BUILT', 'Designed and built the MindVault workspace', ['architecture', 'logbook']],
                ['alex', 'logbook_app', 'DEVELOPED', 'Created capstone logbook summarization prototype', ['logbook']],
                ['novatech', 'mediscan', 'PROPOSED', 'Proposed MediScan AI clinical screening platform', ['proposal']],
                ['mediscan', 'healthcore', 'DEPLOYED_FOR', 'Tailored for clinical triage at HealthCore Institute', ['proposal']],
                ['mindvault', 'laravel', 'USES', 'Uses Laravel 13 for backend APIs and orchestration', ['architecture']],
                ['mindvault', 'react', 'USES', 'Uses React 19 for the interactive workspace UI', ['architecture']],
                ['mindvault', 'ollama', 'USES', 'Runs local LLM inference via Ollama', ['architecture']],
                ['mindvault', 'fastapi', 'USES', 'Calls FastAPI service for MiniLM embeddings', ['architecture']],
                ['mindvault', 'rag', 'IMPLEMENTS', 'Combines vector, keyword, and graph retrieval', ['architecture']],
                ['mindvault', 'rbac', 'APPLIES', 'Protects knowledge collections with least-privilege access', ['architecture', 'security']],
                ['logbook_app', 'rag', 'IMPLEMENTS', 'Uses RAG to summarize weekly engineering logs', ['logbook']],
                ['alex', 'laravel', 'KNOWS', 'Built REST APIs with Laravel during internship', ['logbook']],
                ['alex', 'docker', 'USES', 'Containerized local services with Docker Compose', ['logbook']],
                ['alex', 'redis', 'USES', 'Implemented async document queues with Redis', ['logbook']],
                ['mediscan', 'pytorch', 'USES', 'Trains diagnostic vision models with PyTorch', ['proposal']],
                ['mediscan', 'cv', 'UTILIZES', 'Applies Computer Vision for medical imagery screening', ['proposal']],
                ['mediscan', 'rag', 'IMPLEMENTS', 'Retrieves clinical guidelines to ground AI citations', ['proposal']],
                ['mediscan', 'laravel', 'USES', 'Serves clinical web portal backend with Laravel', ['proposal']],
                ['mediscan', 'react', 'USES', 'Renders clinical portal frontend with React', ['proposal']],
                ['mediscan', 'oauth2', 'SECURED_WITH', 'Authenticates clinicians using OAuth2 tokens', ['proposal', 'security']],
                ['mediscan', 'tls', 'ENCRYPTED_BY', 'Encrypts API traffic using TLS 1.3', ['proposal', 'security']],
                ['mediscan', 'rbac', 'APPLIES', 'Restricts medical records via Role-Based Access Control', ['proposal', 'security']],
                ['mindvault', 'owasp', 'MITIGATES', 'Treats document text as untrusted data per OWASP LLM Top 10', ['security']],
                ['mediscan', 'owasp', 'MITIGATES', 'Defends clinical assistant against Prompt Injection', ['security']],
                ['oauth2', 'tls', 'REQUIRES', 'Relies on TLS 1.3 to protect bearer tokens in transit', ['security']],
            ];

            foreach ($relationshipsSpec as [$sourceKey, $targetKey, $type, $description, $docKeys]) {
                $relationship = KnowledgeRelationship::create([
                    'source_entity_id' => $entities[$sourceKey]->id,
                    'target_entity_id' => $entities[$targetKey]->id,
                    'relationship_type' => $type,
                    'description' => $description,
                ]);

                foreach ($docKeys as $docKey) {
                    DB::table('knowledge_relationship_document')->insertOrIgnore([
                        'knowledge_relationship_id' => $relationship->id,
                        'document_id' => $docs[$docKey]->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $conv1 = Conversation::create([
                'title' => 'How are MindVault and MediScan AI connected?',
            ]);
            $conv1->messages()->create([
                'role' => 'user',
                'content' => 'How are MindVault and MediScan AI connected?',
            ]);
            $conv1->messages()->create([
                'role' => 'assistant',
                'content' => "Both **MindVault** and **MediScan AI** share the same core stack and architectural concepts across your knowledge base:\n\n- **Shared Framework Stack**: Both use **Laravel** for backend API orchestration and **React** for the web interface (`MindVault_Architecture_Spec.pdf`, `Clinical_AI_Proposal_Overview.docx`).\n- **Shared AI Pattern**: Both implement **Retrieval-Augmented Generation (RAG)** to ground answers in cited source documents rather than guessing.\n- **Shared Security Controls**: Both apply **Role-Based Access Control (RBAC)** and follow **OWASP LLM Top 10** guidance to mitigate Prompt Injection (`ML_Security_Notes.txt`).\n\nYou can also trace this connection visually in the **Knowledge Graph** tab using the Connection Path Finder.",
                'sources' => [
                    [
                        'document_id' => $docs['architecture']->id,
                        'document_name' => $docs['architecture']->original_name,
                        'content' => $documentsSpec['architecture']['chunks'][0],
                        'similarity' => 0.92,
                        'match_type' => 'hybrid',
                    ],
                    [
                        'document_id' => $docs['proposal']->id,
                        'document_name' => $docs['proposal']->original_name,
                        'content' => $documentsSpec['proposal']['chunks'][2],
                        'similarity' => 0.89,
                        'match_type' => 'hybrid',
                    ],
                    [
                        'document_id' => $docs['security']->id,
                        'document_name' => $docs['security']->original_name,
                        'content' => $documentsSpec['security']['chunks'][1],
                        'similarity' => 0.86,
                        'match_type' => 'keyword',
                    ],
                ],
            ]);

            $conv2 = Conversation::create([
                'title' => "Summarize Alex Chen's internship",
            ]);
            $conv2->messages()->create([
                'role' => 'user',
                'content' => "Summarize Alex Chen's internship at NovaTech Labs",
            ]);
            $conv2->messages()->create([
                'role' => 'assistant',
                'content' => "According to **Engineering_Internship_Logbook.pdf**, **Alex Chen** worked as a Backend Engineering Intern at **NovaTech Labs**:\n\n- **Weeks 1–4**: Built REST APIs with **Laravel** and **PostgreSQL**, containerized locally using **Docker Compose**.\n- **Weeks 5–8**: Added asynchronous document-processing queues using **Redis** to lower upload latency.\n- **Capstone Project**: Developed **Logbook Assistant**, a RAG-based weekly summary tool reviewed by mentor **Priya Nair**.\n\nThe internship patterns directly carried over into the **MindVault** project architecture.",
                'sources' => [
                    [
                        'document_id' => $docs['logbook']->id,
                        'document_name' => $docs['logbook']->original_name,
                        'content' => $documentsSpec['logbook']['chunks'][0],
                        'similarity' => 0.95,
                        'match_type' => 'keyword',
                    ],
                    [
                        'document_id' => $docs['logbook']->id,
                        'document_name' => $docs['logbook']->original_name,
                        'content' => $documentsSpec['logbook']['chunks'][2],
                        'similarity' => 0.91,
                        'match_type' => 'keyword',
                    ],
                ],
            ]);
        });
    }
}
