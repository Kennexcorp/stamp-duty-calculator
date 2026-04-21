<?php

namespace App\Services;

use App\Enums\BuyerType;

class StampDutyCalculatorService
{
    /**
     * Calculate SDLT for a residential property purchase in England.
     *
     * This service is pure: given the same inputs it always returns the same
     * output, with no database access, side effects, or external calls.
     *
     * @param  int  $priceInPounds  Purchase price in whole pounds (>= 0)
     * @param  BuyerType  $buyerType  The buyer type scenario to calculate for
     * @return array{
     *     total: int,
     *     effective_rate: float,
     *     notice: string|null,
     *     breakdown: list<array{label: string, taxable_amount: int, rate: int, tax: int}>
     * }
     */
    public function calculate(int $priceInPounds, BuyerType $buyerType): array
    {
        $notice = $this->resolveNotice($priceInPounds, $buyerType);
        $bands = $this->resolveBands($priceInPounds, $buyerType);

        $breakdown = $this->applyBands($priceInPounds, $bands);

        $total = array_sum(array_column($breakdown, 'tax'));

        $effectiveRate = $priceInPounds > 0
            ? round(($total / $priceInPounds) * 100, 2)
            : 0.0;

        return [
            'total' => $total,
            'effective_rate' => $effectiveRate,
            'notice' => $notice,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Return a user-facing notice when the chosen buyer type has a special condition
     * that affects which rates were applied, so the result is not silently surprising.
     */
    private function resolveNotice(int $priceInPounds, BuyerType $buyerType): ?string
    {
        $cap = config('sdlt.first_time_buyer.price_cap');

        return match (true) {
            $buyerType === BuyerType::FirstTimeBuyer && $priceInPounds > $cap => 'First-time buyer relief is not available on properties above £'.number_format($cap).'. Standard rates have been applied.',
            default => null,
        };
    }

    /**
     * Resolve the rate bands for the given buyer type and price.
     *
     * @return list<array{limit: int|null, rate: int, lower: int}>
     */
    private function resolveBands(int $priceInPounds, BuyerType $buyerType): array
    {
        return match ($buyerType) {
            BuyerType::FirstTimeBuyer => $this->resolveFirstTimeBuyerBands($priceInPounds),
            BuyerType::AdditionalProperty => $this->buildBands(
                config('sdlt.standard.bands'),
                surchargeRate: config('sdlt.additional_property.surcharge_rate')
            ),
            BuyerType::Standard => $this->buildBands(config('sdlt.standard.bands'), surchargeRate: 0),
        };
    }

    /**
     * Resolve rate bands for first-time buyers, falling back to standard rates
     * when the purchase price exceeds the relief cap.
     *
     * @return list<array{limit: int|null, rate: int, lower: int}>
     */
    private function resolveFirstTimeBuyerBands(int $priceInPounds): array
    {
        $ftbConfig = config('sdlt.first_time_buyer');

        $bands = $priceInPounds > $ftbConfig['price_cap']
            ? config('sdlt.standard.bands')
            : $ftbConfig['bands'];

        return $this->buildBands($bands, surchargeRate: 0);
    }

    /**
     * Add lower-boundary metadata to raw config bands and apply any surcharge.
     *
     * @param  list<array{limit: int|null, rate: int}>  $rawBands
     * @return list<array{limit: int|null, rate: int, lower: int}>
     */
    private function buildBands(array $rawBands, int $surchargeRate): array
    {
        $bands = [];
        $previousLimit = 0;

        foreach ($rawBands as $band) {
            $bands[] = [
                'lower' => $previousLimit,
                'limit' => $band['limit'],
                'rate' => $band['rate'] + $surchargeRate,
            ];

            if ($band['limit'] !== null) {
                $previousLimit = $band['limit'];
            }
        }

        return $bands;
    }

    /**
     * Apply rate bands progressively to the purchase price.
     *
     * Only bands where money actually falls are included in the breakdown.
     * Tax is truncated to whole pounds (matching HMRC behaviour for band
     * calculations that produce fractional pence).
     *
     * @param  list<array{lower: int, limit: int|null, rate: int}>  $bands
     * @return list<array{label: string, taxable_amount: int, rate: int, tax: int}>
     */
    private function applyBands(int $priceInPounds, array $bands): array
    {
        $breakdown = [];

        foreach ($bands as $band) {
            $upperLimit = $band['limit'] ?? PHP_INT_MAX;
            $taxableAmount = max(0, min($priceInPounds, $upperLimit) - $band['lower']);

            if ($taxableAmount === 0) {
                break; // Progressive bands — nothing above this point applies.
            }

            $tax = intdiv($taxableAmount * $band['rate'], 100);

            $breakdown[] = [
                'label' => $this->bandLabel($band['lower'], $band['limit']),
                'taxable_amount' => $taxableAmount,
                'rate' => $band['rate'],
                'tax' => $tax,
            ];
        }

        // Always include at least one row (e.g. £0 purchase price, 0% band).
        if (empty($breakdown) && ! empty($bands)) {
            $first = $bands[0];
            $breakdown[] = [
                'label' => $this->bandLabel($first['lower'], $first['limit']),
                'taxable_amount' => 0,
                'rate' => $first['rate'],
                'tax' => 0,
            ];
        }

        return $breakdown;
    }

    /**
     * Generate a plain-English label for a rate band.
     *
     * Examples:
     *   (0, 125000)      → "Up to £125,000"
     *   (125000, 250000) → "£125,001 to £250,000"
     *   (1500000, null)  → "Above £1,500,000"
     */
    private function bandLabel(int $lower, ?int $upper): string
    {
        return match (true) {
            $lower === 0 => 'Up to £'.number_format($upper ?? 0),
            $upper === null => 'Above £'.number_format($lower),
            default => '£'.number_format($lower + 1).' to £'.number_format($upper),
        };
    }
}
