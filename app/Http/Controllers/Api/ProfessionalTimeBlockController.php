<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProfessionalTimeBlockRequest;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProfessionalTimeBlockController extends Controller
{
    public function index(Professional $professional): JsonResponse
    {
        $this->authorize('update', $professional);

        $blocks = $professional->timeBlocks()->orderBy('date')->get();

        return response()->json($blocks);
    }

    public function store(StoreProfessionalTimeBlockRequest $request, Professional $professional): JsonResponse
    {
        $this->authorize('update', $professional);

        $block = $professional->timeBlocks()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
        ]);

        return response()->json($block, 201);
    }

    public function destroy(Request $request, Professional $professional, ProfessionalTimeBlock $timeBlock): Response
    {
        $this->authorize('update', $professional);
        abort_unless($timeBlock->professional_id === $professional->id, 404);

        $timeBlock->delete();

        return response()->noContent();
    }
}
