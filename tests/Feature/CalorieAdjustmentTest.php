<?php

namespace Tests\Feature;

use App\Models\DietPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CalorieAdjustmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            '0001_01_01_000000_create_users_table',
            '0001_01_01_000001_create_cache_table',
            '2026_04_14_143139_create_user_profiles_table',
            '2026_04_14_143140_create_weight_logs_table',
            '2026_05_14_000002_add_logged_at_to_weight_logs_table',
            '2026_05_14_212618_add_extra_fields_to_user_profiles_table',
            '2026_05_22_173316_add_soft_deletes_to_users_table',
            '2026_12_29_000001_create_diet_tables',
            '2026_12_30_000002_add_adjustment_fields_to_diet_plans',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php"]);
        }
        Carbon::setTestNow('2026-12-30 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $gender = 'male'): User
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'height' => 175, 'current_weight' => 80, 'birth_date' => '1995-01-01',
            'gender' => $gender, 'activity_level' => 'moderately_active',
        ]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function plan(User $user, string $goal, int $calories, int $daysAgo = 20): DietPlan
    {
        $plan = $user->dietPlans()->create([
            'goal' => $goal, 'calories' => $calories, 'base_calories' => $calories,
            'protein_g' => 150, 'carbs_g' => 200, 'fat_g' => 70, 'plan' => ['days' => []],
        ]);
        $plan->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $plan;
    }

    /** Un registro cada 2 días durante 20 días, con [kg por día] de cambio. */
    private function weights(User $user, float $perDay, float $start = 80): void
    {
        for ($d = 20; $d >= 0; $d -= 2) {
            $log = $user->weightLogs()->create(['weight' => round($start + (20 - $d) * $perDay, 2)]);
            $log->forceFill(['created_at' => now()->subDays($d)])->save();
        }
    }

    private function meals(User $user, int $kcalPerDay, int $days = 10): void
    {
        for ($d = 1; $d <= $days; $d++) {
            $user->mealLogs()->create([
                'meal_date' => now()->subDays($d)->toDateString(), 'meal_type' => 'lunch', 'name' => 'Comida',
                'calories' => $kcalPerDay, 'protein_g' => 30, 'carbs_g' => 50, 'fat_g' => 20,
                'score' => 7, 'verdict' => 'good', 'feedback' => 'ok',
            ]);
        }
    }

    public function test_waits_two_weeks_after_the_plan(): void
    {
        $user = $this->user();
        $this->plan($user, 'lose', 2200, daysAgo: 5);
        $this->weights($user, -0.05);

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'waiting')
            ->assertJsonPath('adjustment.next_check_at', '2027-01-08');
        $this->postJson('/api/diet/adjustment')->assertStatus(409);
    }

    public function test_needs_enough_weigh_ins(): void
    {
        $user = $this->user();
        $this->plan($user, 'lose', 2200);
        $user->weightLogs()->create(['weight' => 80]);

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'waiting')
            ->assertJsonPath('adjustment.title', 'Faltan registros de peso');
    }

    public function test_losing_at_a_healthy_pace_is_on_track(): void
    {
        $user = $this->user();
        $this->plan($user, 'lose', 2200);
        $this->weights($user, -0.08); // ~0,56 kg/semana ≈ 0,7 %

        $this->getJson('/api/diet/adjustment')->assertJsonPath('adjustment.status', 'on_track');
    }

    public function test_stalled_weight_loss_lowers_calories_and_apply_saves_history(): void
    {
        $user = $this->user();
        $plan = $this->plan($user, 'lose', 2200);
        $this->weights($user, 0.0);

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'adjust')
            ->assertJsonPath('adjustment.delta', -150)
            ->assertJsonPath('adjustment.new_targets.calories', 2050)
            ->assertJsonPath('adjustment.new_targets.protein_g', 150);

        $this->postJson('/api/diet/adjustment')
            ->assertOk()
            ->assertJsonPath('plan.calories', 2050)
            ->assertJsonPath('adjustment.status', 'waiting');

        $plan->refresh();
        $this->assertSame(2050, $plan->calories);
        $this->assertSame(2200, $plan->adjustments[0]['from']);
        $this->assertNotNull($plan->adjusted_at);
    }

    public function test_losing_too_fast_raises_calories(): void
    {
        $user = $this->user();
        $this->plan($user, 'lose', 1800);
        $this->weights($user, -0.2); // ~1,4 kg/semana

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'adjust')
            ->assertJsonPath('adjustment.delta', 150);
    }

    public function test_does_not_lower_target_when_logged_intake_is_above_it(): void
    {
        $user = $this->user();
        $this->plan($user, 'lose', 2000);
        $this->weights($user, 0.0);
        $this->meals($user, 2600);

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'adherence')
            ->assertJsonPath('adjustment.avg_intake', 2600);
    }

    public function test_never_goes_below_the_safe_minimum(): void
    {
        $user = $this->user('female');
        $this->plan($user, 'lose', 1200);
        $this->weights($user, 0.0);

        $this->getJson('/api/diet/adjustment')->assertJsonPath('adjustment.status', 'limit');
    }

    public function test_gain_too_slow_raises_calories(): void
    {
        $user = $this->user();
        $this->plan($user, 'gain', 2800);
        $this->weights($user, -0.02);

        $this->getJson('/api/diet/adjustment')
            ->assertJsonPath('adjustment.status', 'adjust')
            ->assertJsonPath('adjustment.delta', 200);
    }
}
