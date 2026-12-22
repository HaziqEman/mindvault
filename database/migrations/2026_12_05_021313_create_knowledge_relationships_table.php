<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('knowledge_relationships', function (Blueprint $table) {
            $table->id();

            $table->foreignId('source_entity_id')
                ->constrained('knowledge_entities')
                ->cascadeOnDelete();

            $table->foreignId('target_entity_id')
                ->constrained('knowledge_entities')
                ->cascadeOnDelete();

            $table->string('relationship_type');
            $table->text('description')->nullable();

            $table->timestamps();

            $table->unique([
                'source_entity_id',
                'target_entity_id',
                'relationship_type'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_relationships');
    }
};
