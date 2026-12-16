<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBeneficiaryRequest;
use App\Http\Requests\UpdateBeneficiaryRequest;
use App\Http\Resources\BeneficiaryResource;
use App\Models\Beneficiary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BeneficiaryController extends Controller
{
    /** Beneficiaries saved by the authenticated user. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return BeneficiaryResource::collection(
            $request->user()->beneficiaries()->orderBy('name')->get()
        );
    }

    public function store(StoreBeneficiaryRequest $request): JsonResponse
    {
        $beneficiary = $request->user()->beneficiaries()->create($request->validated());

        return (new BeneficiaryResource($beneficiary))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $beneficiary): BeneficiaryResource
    {
        return new BeneficiaryResource($this->owned($request, $beneficiary));
    }

    public function update(UpdateBeneficiaryRequest $request, int $beneficiary): BeneficiaryResource
    {
        $model = $this->owned($request, $beneficiary);
        $model->update($request->validated());

        return new BeneficiaryResource($model->fresh());
    }

    public function destroy(Request $request, int $beneficiary): JsonResponse
    {
        $this->owned($request, $beneficiary)->delete();

        return response()->json(['message' => 'Beneficiary deleted.']);
    }

    /** 404 (not 403) for another user's beneficiary: existence is not leaked. */
    private function owned(Request $request, int $id): Beneficiary
    {
        return $request->user()->beneficiaries()->findOrFail($id);
    }
}
