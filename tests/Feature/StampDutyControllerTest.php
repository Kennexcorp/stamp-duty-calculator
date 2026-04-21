<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StampDutyControllerTest extends TestCase
{
    use RefreshDatabase;

    // =========================================================================
    // GET / — calculator page
    // =========================================================================

    #[Test]
    public function calculator_page_is_accessible_without_authentication(): void
    {
        $this->withoutVite();

        $response = $this->get('/');

        $response->assertOk();
    }

    // =========================================================================
    // POST /calculate — happy paths
    // =========================================================================

    #[Test]
    public function calculate_returns_json_result_for_valid_standard_input(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 300000,
            'buyerType' => 'standard',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['total', 'effective_rate', 'breakdown'])
            ->assertJsonFragment(['total' => 5000]);
    }

    #[Test]
    public function calculate_returns_correct_total_for_first_time_buyer(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 400000,
            'buyerType' => 'first_time_buyer',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['total' => 5000]);
    }

    #[Test]
    public function calculate_returns_correct_total_for_additional_property(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 200000,
            'buyerType' => 'additional_property',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['total' => 11500]);
    }

    #[Test]
    public function calculate_handles_zero_price(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 0,
            'buyerType' => 'standard',
        ]);

        $response->assertOk()
            ->assertJsonFragment(['total' => 0]);
    }

    #[Test]
    public function calculate_returns_breakdown_array(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 300000,
            'buyerType' => 'standard',
        ]);

        $data = $response->json();

        $this->assertIsArray($data['breakdown']);
        $this->assertNotEmpty($data['breakdown']);

        foreach ($data['breakdown'] as $row) {
            $this->assertArrayHasKey('label', $row);
            $this->assertArrayHasKey('taxable_amount', $row);
            $this->assertArrayHasKey('rate', $row);
            $this->assertArrayHasKey('tax', $row);
        }
    }

    // =========================================================================
    // POST /calculate — validation
    // =========================================================================

    #[Test]
    public function calculate_rejects_missing_price(): void
    {
        $response = $this->postJson('/calculate', [
            'buyerType' => 'standard',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    #[Test]
    public function calculate_rejects_non_numeric_price(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 'not-a-number',
            'buyerType' => 'standard',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    #[Test]
    public function calculate_rejects_negative_price(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => -1,
            'buyerType' => 'standard',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    #[Test]
    public function calculate_rejects_price_above_maximum(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 100000001,
            'buyerType' => 'standard',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
    }

    #[Test]
    public function calculate_rejects_missing_buyer_type(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 300000,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['buyerType']);
    }

    #[Test]
    public function calculate_rejects_invalid_buyer_type(): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 300000,
            'buyerType' => 'not_a_valid_type',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['buyerType']);
    }

    #[Test]
    #[DataProvider('validBuyerTypes')]
    public function calculate_accepts_all_valid_buyer_types(string $buyerType): void
    {
        $response = $this->postJson('/calculate', [
            'price' => 300000,
            'buyerType' => $buyerType,
        ]);

        $response->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validBuyerTypes(): array
    {
        return [
            'standard' => ['standard'],
            'first_time_buyer' => ['first_time_buyer'],
            'additional_property' => ['additional_property'],
        ];
    }
}
