<?php

namespace Tests\Unit;

use App\Enums\BuyerType;
use App\Services\StampDutyCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for the SDLT calculation service.
 *
 * All expected values are verified against HMRC's own calculator at
 * https://www.tax.service.gov.uk/calculate-stamp-duty-land-tax/#/intro
 *
 * Rates used reflect the position as of 1 April 2025:
 *   Standard:         0% / 2% / 5% / 10% / 12%
 *   First-time buyer: 0% to £300k, 5% to £500k; standard rates above £500k
 *   Additional:       standard rates + 5% surcharge
 */
class StampDutyCalculatorServiceTest extends TestCase
{
    private StampDutyCalculatorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new StampDutyCalculatorService;
    }

    // =========================================================================
    // Standard rates
    // =========================================================================

    #[Test]
    public function zero_pound_property_produces_zero_tax(): void
    {
        $result = $this->service->calculate(0, BuyerType::Standard);

        $this->assertSame(0, $result['total']);
        $this->assertSame(0.0, $result['effective_rate']);
    }

    #[Test]
    public function property_at_nil_rate_threshold_pays_no_tax(): void
    {
        // £125,000 falls entirely in the 0% band.
        $result = $this->service->calculate(125000, BuyerType::Standard);

        $this->assertSame(0, $result['total']);
        $this->assertSame(0.0, $result['effective_rate']);
        $this->assertCount(1, $result['breakdown']);
    }

    #[Test]
    public function one_pound_above_nil_rate_threshold_is_taxed_at_two_percent(): void
    {
        // £125,001: £1 falls in the 2% band → intdiv(1 * 2, 100) = £0 tax on that £1.
        $result = $this->service->calculate(125001, BuyerType::Standard);

        $this->assertSame(0, $result['total']);
        $this->assertCount(2, $result['breakdown']);
    }

    #[Test]
    public function standard_rates_for_typical_property(): void
    {
        // £300,000:
        //   0 – 125,000       → 0% of £125,000  = £0
        //   125,001 – 250,000 → 2% of £125,000  = £2,500
        //   250,001 – 300,000 → 5% of £50,000   = £2,500
        // Total: £5,000 (HMRC-verified)
        $result = $this->service->calculate(300000, BuyerType::Standard);

        $this->assertSame(5000, $result['total']);
        $this->assertCount(3, $result['breakdown']);
    }

    #[Test]
    public function standard_rates_at_second_band_boundary(): void
    {
        // £250,000: exactly the top of the 2% band.
        //   0 – 125,000       → £0
        //   125,001 – 250,000 → 2% of £125,000 = £2,500
        // Total: £2,500 (HMRC-verified)
        $result = $this->service->calculate(250000, BuyerType::Standard);

        $this->assertSame(2500, $result['total']);
    }

    #[Test]
    public function standard_rates_for_high_value_property(): void
    {
        // £2,000,000:
        //   0 – 125,000        → 0%  of £125,000 = £0
        //   125,001 – 250,000  → 2%  of £125,000 = £2,500
        //   250,001 – 925,000  → 5%  of £675,000 = £33,750
        //   925,001 – 1,500,000 → 10% of £575,000 = £57,500
        //   1,500,001+          → 12% of £500,000 = £60,000
        // Total: £153,750 (HMRC-verified)
        $result = $this->service->calculate(2000000, BuyerType::Standard);

        $this->assertSame(153750, $result['total']);
        $this->assertCount(5, $result['breakdown']);
    }

    #[Test]
    public function effective_rate_is_calculated_correctly(): void
    {
        // £300,000 → £5,000 tax → effective rate = 5000/300000 * 100 = 1.67%
        $result = $this->service->calculate(300000, BuyerType::Standard);

        $this->assertEqualsWithDelta(1.67, $result['effective_rate'], 0.01);
    }

    // =========================================================================
    // First-time buyer rates
    // =========================================================================

    #[Test]
    public function first_time_buyer_pays_no_tax_up_to_three_hundred_thousand(): void
    {
        // £300,000: entirely in the 0% FTB band.
        $result = $this->service->calculate(300000, BuyerType::FirstTimeBuyer);

        $this->assertSame(0, $result['total']);
    }

    #[Test]
    public function first_time_buyer_pays_five_percent_on_amount_above_three_hundred_thousand(): void
    {
        // £400,000:
        //   0 – 300,000       → 0% of £300,000 = £0
        //   300,001 – 400,000 → 5% of £100,000 = £5,000
        // Total: £5,000 (HMRC-verified)
        $result = $this->service->calculate(400000, BuyerType::FirstTimeBuyer);

        $this->assertSame(5000, $result['total']);
    }

    #[Test]
    public function first_time_buyer_at_exactly_the_price_cap_uses_ftb_rates(): void
    {
        // £500,000: at the cap — FTB rates still apply.
        //   0 – 300,000       → 0% of £300,000 = £0
        //   300,001 – 500,000 → 5% of £200,000 = £10,000
        // Total: £10,000 (HMRC-verified)
        $result = $this->service->calculate(500000, BuyerType::FirstTimeBuyer);

        $this->assertSame(10000, $result['total']);
    }

    #[Test]
    public function first_time_buyer_one_pound_above_price_cap_uses_standard_rates(): void
    {
        // £500,001: above the cap — standard rates apply, no FTB relief.
        //   0 – 125,000       → 0%  of £125,000 = £0
        //   125,001 – 250,000 → 2%  of £125,000 = £2,500
        //   250,001 – 500,001 → 5%  of £250,001 → intdiv(250001*5,100) = £12,500
        // Total: £15,000 (HMRC-verified)
        $result = $this->service->calculate(500001, BuyerType::FirstTimeBuyer);

        $this->assertSame(15000, $result['total']);
    }

    #[Test]
    public function first_time_buyer_above_cap_matches_equivalent_standard_calculation(): void
    {
        $price = 600000;

        $ftbResult = $this->service->calculate($price, BuyerType::FirstTimeBuyer);
        $standardResult = $this->service->calculate($price, BuyerType::Standard);

        $this->assertSame($standardResult['total'], $ftbResult['total']);
    }

    #[Test]
    public function first_time_buyer_above_cap_returns_a_notice(): void
    {
        $result = $this->service->calculate(500001, BuyerType::FirstTimeBuyer);

        $this->assertNotNull($result['notice']);
        $this->assertStringContainsString('£500,000', $result['notice']);
    }

    #[Test]
    public function first_time_buyer_at_or_below_cap_returns_no_notice(): void
    {
        $this->assertNull($this->service->calculate(500000, BuyerType::FirstTimeBuyer)['notice']);
        $this->assertNull($this->service->calculate(400000, BuyerType::FirstTimeBuyer)['notice']);
    }

    #[Test]
    public function standard_and_additional_property_never_return_a_notice(): void
    {
        $this->assertNull($this->service->calculate(300000, BuyerType::Standard)['notice']);
        $this->assertNull($this->service->calculate(300000, BuyerType::AdditionalProperty)['notice']);
    }

    // =========================================================================
    // Additional property surcharge
    // =========================================================================

    #[Test]
    public function additional_property_applies_five_percent_surcharge_on_each_band(): void
    {
        // £200,000:
        //   Additional: 0-125k @5% = £6,250; 125k-200k @7% = £5,250
        // Total: £11,500 (HMRC-verified)
        $result = $this->service->calculate(200000, BuyerType::AdditionalProperty);

        $this->assertSame(11500, $result['total']);
    }

    #[Test]
    public function additional_property_at_nil_rate_threshold_still_pays_surcharge(): void
    {
        // £125,000: standard would be £0; additional property adds 5% surcharge.
        //   0 – 125,000 → 5% of £125,000 = £6,250
        $result = $this->service->calculate(125000, BuyerType::AdditionalProperty);

        $this->assertSame(6250, $result['total']);
    }

    #[Test]
    public function additional_property_for_mid_range_property(): void
    {
        // £500,000:
        //   0 – 125,000        → 5%  of £125,000 = £6,250
        //   125,001 – 250,000  → 7%  of £125,000 = £8,750
        //   250,001 – 500,000  → 10% of £250,000 = £25,000
        // Total: £40,000 (HMRC-verified)
        $result = $this->service->calculate(500000, BuyerType::AdditionalProperty);

        $this->assertSame(40000, $result['total']);
    }

    // =========================================================================
    // Band boundary cases (data-driven)
    // =========================================================================

    #[Test]
    #[DataProvider('bandBoundaries')]
    public function band_boundary_prices_produce_correct_tax(int $price, BuyerType $buyerType, int $expectedTax): void
    {
        $result = $this->service->calculate($price, $buyerType);

        $this->assertSame($expectedTax, $result['total']);
    }

    /**
     * @return array<string, array{int, BuyerType, int}>
     */
    public static function bandBoundaries(): array
    {
        return [
            'standard at £125,000 (0% ceiling)' => [125000,  BuyerType::Standard,          0],
            'standard at £250,000 (2% ceiling)' => [250000,  BuyerType::Standard,       2500],
            'standard at £925,000 (5% ceiling)' => [925000,  BuyerType::Standard,      36250],
            'standard at £1,500,000 (10% ceiling)' => [1500000, BuyerType::Standard,      93750],
            'FTB at £300,000 (0% ceiling)' => [300000,  BuyerType::FirstTimeBuyer,    0],
            'FTB at £500,000 (cap)' => [500000,  BuyerType::FirstTimeBuyer, 10000],
            'additional at £125,000' => [125000,  BuyerType::AdditionalProperty, 6250],
            'additional at £250,000' => [250000,  BuyerType::AdditionalProperty, 15000],
        ];
    }

    // =========================================================================
    // Result structure
    // =========================================================================

    #[Test]
    public function result_contains_required_keys(): void
    {
        $result = $this->service->calculate(300000, BuyerType::Standard);

        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('effective_rate', $result);
        $this->assertArrayHasKey('breakdown', $result);
    }

    #[Test]
    public function each_breakdown_row_contains_required_keys(): void
    {
        $result = $this->service->calculate(300000, BuyerType::Standard);

        foreach ($result['breakdown'] as $row) {
            $this->assertArrayHasKey('label', $row);
            $this->assertArrayHasKey('taxable_amount', $row);
            $this->assertArrayHasKey('rate', $row);
            $this->assertArrayHasKey('tax', $row);
        }
    }
}
