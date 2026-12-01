<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListGenerationsRequest;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Repositories\GenerationRepository;
use App\Services\GenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class GenerationController extends Controller
{
    public function __construct(
        private readonly GenerationService $service,
        private readonly GenerationRepository $generations,
    ) {}

    public function index(ListGenerationsRequest $request): AnonymousResourceCollection
    {
        return GenerationResource::collection($this->generations->paginateForUser(
            $request->user(),
            $request->enum('status', GenerationStatus::class),
            $request->enum('type', GenerationType::class),
            $request->integer('per_page', 20),
        ));
    }

    public function store(StoreGenerationRequest $request): JsonResponse
    {
        $generation = $this->service->create(
            $request->user(),
            $request->enum('type', GenerationType::class),
            $request->validated('prompt'),
            $request->validated('model'),
            $request->validated('idempotency_key'),
        );

        return GenerationResource::make($generation)
            ->response()
            ->setStatusCode($generation->wasRecentlyCreated ? Response::HTTP_ACCEPTED : Response::HTTP_OK);
    }

    public function show(Request $request, int $id): GenerationResource
    {
        return GenerationResource::make($this->generations->findForUser($request->user(), $id));
    }
}
