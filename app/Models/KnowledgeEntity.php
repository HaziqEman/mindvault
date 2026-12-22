<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeEntity extends Model
{
    protected $fillable = [
        'name',
        'type',
        'description',
    ];

    public function outgoingRelationships(): HasMany
    {
        return $this->hasMany(
            KnowledgeRelationship::class,
            'source_entity_id'
        );
    }

    public function incomingRelationships(): HasMany
    {
        return $this->hasMany(
            KnowledgeRelationship::class,
            'target_entity_id'
        );
    }

    public function documents()
    {
        return $this->belongsToMany(
            Document::class,
            'knowledge_entity_document',
            'knowledge_entity_id',
            'document_id'
        )->withTimestamps();
    }
}