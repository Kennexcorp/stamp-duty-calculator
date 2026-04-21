<?php

namespace App\Http\Controllers;

use App\Enums\BuyerType;
use App\Services\StampDutyCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StampDutyController extends Controller
{
    public function __construct(private readonly StampDutyCalculatorService $calculator) {}

    /**
     * Render the calculator page.
     */
    public function index(): Response
    {
        return Inertia::render('calculator');
    }

    /**
     * Calculate SDLT for the given purchase details.
     *
     * Returns a JSON result so the UI can update without a full page reload.
     */
    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'buyerType' => ['required', Rule::enum(BuyerType::class)],
        ]);

        $priceInPounds = (int) round((float) $validated['price']);
        $buyerType = BuyerType::from($validated['buyerType']);

        $result = $this->calculator->calculate($priceInPounds, $buyerType);

        return response()->json($result);
    }
}
