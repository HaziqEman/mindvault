<?php

namespace App\Http\Controllers;

use App\Services\RetrievalService;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(
        Request $request,
        RetrievalService $retrievalService
    ) {
        $validated = $request->validate([
            'query' => 'required|string|max:1000',
        ]);

        $query = $validated['query'];
        $retrieval = $retrievalService->search($query, 5);

        return response()->json([
            'query' => $query,
            'results' => $retrieval['chunks'],
        ]);
    }
}
