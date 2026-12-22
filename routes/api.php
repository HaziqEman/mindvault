<?php

use App\Http\Controllers\KnowledgeGraphController;
use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/knowledge-graph', [KnowledgeGraphController::class, 'index']);
Route::get('/status', [StatusController::class, 'index']);
