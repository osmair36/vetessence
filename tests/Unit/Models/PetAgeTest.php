<?php

namespace Tests\Unit\Models;

use App\Models\Pet;
use Carbon\Carbon;
use Tests\TestCase;

class PetAgeTest extends TestCase
{
    public function test_age_attribute_years_and_months(): void
    {
        $ref = Carbon::create(2026, 12, 2);
        $pet = new Pet(['birth_date' => '2024-06-02']);

        $formatted = $pet->formatAge($ref);
        $this->assertSame('2 anos e 6 meses', $formatted);
        $this->assertStringNotContainsString('.', $formatted);
    }

    public function test_age_attribute_exact_years_singular_and_plural(): void
    {
        $ref = Carbon::create(2026, 12, 2);

        $petOne = new Pet(['birth_date' => '2025-12-02']);
        $this->assertSame('1 ano', $petOne->formatAge($ref));

        $petTwo = new Pet(['birth_date' => '2024-12-02']);
        $this->assertSame('2 anos', $petTwo->formatAge($ref));

        $petOneAndOne = new Pet(['birth_date' => '2025-11-02']);
        $this->assertSame('1 ano e 1 mês', $petOneAndOne->formatAge($ref));
    }

    public function test_age_attribute_under_one_year_without_decimals(): void
    {
        $ref = Carbon::create(2026, 12, 2);

        // 8 meses e 17 dias -> deve exibir "8 meses" sem decimais
        $pet = new Pet(['birth_date' => '2026-03-16']);
        $formatted = $pet->formatAge($ref);
        $this->assertSame('8 meses', $formatted);
        $this->assertDoesNotMatchRegularExpression('/\d+[.,]\d+/', $formatted);

        $petOneMonth = new Pet(['birth_date' => '2026-11-01']);
        $this->assertSame('1 mês', $petOneMonth->formatAge($ref));
    }

    public function test_age_attribute_under_one_month_shows_days(): void
    {
        $ref = Carbon::create(2026, 12, 2);

        $pet15 = new Pet(['birth_date' => '2026-11-17']);
        $this->assertSame('15 dias', $pet15->formatAge($ref));

        $pet1 = new Pet(['birth_date' => '2026-12-01']);
        $this->assertSame('1 dia', $pet1->formatAge($ref));

        $newborn = new Pet(['birth_date' => '2026-12-02']);
        $this->assertSame('Recém-nascido', $newborn->formatAge($ref));
    }

    public function test_age_months_attribute_returns_clean_integer(): void
    {
        $pet = new Pet(['birth_date' => now()->subMonths(3)->subDays(14)->toDateString()]);

        $this->assertIsInt($pet->age_months);
        $this->assertSame(3, $pet->age_months);
    }

    public function test_null_and_future_birth_date(): void
    {
        $petNull = new Pet(['birth_date' => null]);
        $this->assertNull($petNull->age);
        $this->assertSame(0, $petNull->age_months);

        $petFuture = new Pet(['birth_date' => now()->addDays(15)->toDateString()]);
        $this->assertNull($petFuture->age);
        $this->assertSame(0, $petFuture->age_months);
    }
}
