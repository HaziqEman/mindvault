<?php
use App\Http\Controllers\KnowledgeGraphController;

Route::get('/knowledge-graph', [KnowledgeGraphController::class, 'index']);