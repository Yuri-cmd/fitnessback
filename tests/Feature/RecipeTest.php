<?php

namespace Tests\Feature;

use App\Models\DietPlan;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class RecipeTest extends TestCase
{
    use UsesAppDatabase;

    private User $user;

    private DietPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateApp();

        $this->user = User::factory()->create();
        $dish = fn (string $meal, string $title) => [
            'meal' => $meal, 'title' => $title, 'detail' => '150 g de pollo, 60 g de arroz',
            'calories' => 520, 'protein_g' => 42,
        ];
        $this->plan = $this->user->dietPlans()->create([
            'goal' => 'lose', 'calories' => 2000, 'protein_g' => 150, 'carbs_g' => 200, 'fat_g' => 60,
            'preferences' => ['country' => 'Chile', 'restrictions' => 'alergia al maní', 'dislikes' => 'cilantro'],
            'plan' => ['summary' => 'Menú', 'tips' => ['Toma agua'], 'days' => [
                ['day' => 'Lunes', 'meals' => [$dish('Desayuno', 'Avena'), $dish('Almuerzo', 'Arroz con pollo')]],
                ['day' => 'Martes', 'meals' => [$dish('Cena', 'Sopa de pollo')]],
            ]],
        ]);
        Sanctum::actingAs($this->user);
    }

    private function recipe(string $step = 'Dora el pollo.'): array
    {
        return [
            'minutes' => 30, 'difficulty' => 'Fácil',
            'ingredients' => [['name' => 'Pechuga de pollo', 'quantity' => 150, 'unit' => 'g']],
            'steps' => [$step], 'batch_tip' => 'Usa una olla más grande.', 'tips' => ['Guárdalo 3 días.'],
        ];
    }

    private function answer(array $recipe): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($recipe)]]]]]];
    }

    private function ask(int $day = 0, int $meal = 1, array $extra = [])
    {
        return $this->postJson('/api/diet/recipe', ['plan_id' => $this->plan->id, 'day' => $day, 'meal' => $meal, ...$extra]);
    }

    public function test_writes_the_recipe_once_and_keeps_it_in_the_menu(): void
    {
        Http::fake(['*' => Http::response($this->answer($this->recipe()))]);
        $before = $this->plan->plan;

        $this->ask()->assertOk()
            ->assertJsonPath('recipe.minutes', 30)
            ->assertJsonPath('recipe.ingredients.0.quantity', 150);
        $this->ask()->assertOk()->assertJsonPath('recipe.steps.0', 'Dora el pollo.');
        Http::assertSentCount(1);

        // Va en su plato, y el resto del menú queda como estaba.
        $expected = $before;
        $expected['days'][0]['meals'][1]['recipe'] = $this->recipe();
        $this->getJson('/api/diet/plan')->assertOk()->assertJsonPath('plan.plan', $expected);
    }

    public function test_asks_for_the_dish_with_the_restrictions_of_the_diet(): void
    {
        Http::fake(['*' => Http::response($this->answer($this->recipe()))]);

        $this->ask()->assertOk();

        Http::assertSent(function (Request $request) {
            $prompt = $request['contents'][0]['parts'][0]['text'];
            foreach (['Arroz con pollo', '150 g de pollo', '520 kcal', 'alergia al maní', 'cilantro', 'Chile'] as $text) {
                $this->assertStringContainsString($text, $prompt);
            }
            $this->assertStringNotContainsString('Receta anterior', $prompt);

            return true;
        });
    }

    public function test_another_version_replaces_the_saved_one(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->answer($this->recipe()))
            ->push($this->answer($this->recipe('Hornea el pollo.'))),
        ]);

        $this->ask();
        $this->ask(extra: ['another' => true])->assertOk()->assertJsonPath('recipe.steps.0', 'Hornea el pollo.');
        $this->ask()->assertJsonPath('recipe.steps.0', 'Hornea el pollo.');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_contains($r['contents'][0]['parts'][0]['text'], 'Receta anterior: Dora el pollo.'));
    }

    public function test_keeps_a_recipe_saved_while_the_ai_was_answering(): void
    {
        Http::fake(['*' => function () {
            $plan = $this->plan->fresh();
            $menu = $plan->plan;
            $menu['days'][1]['meals'][0]['recipe'] = $this->recipe('Hierve el caldo.');
            $plan->update(['plan' => $menu]);

            return Http::response($this->answer($this->recipe()));
        }]);

        $this->ask()->assertOk();

        $days = $this->plan->fresh()->plan['days'];
        $this->assertSame('Dora el pollo.', $days[0]['meals'][1]['recipe']['steps'][0]);
        $this->assertSame('Hierve el caldo.', $days[1]['meals'][0]['recipe']['steps'][0]);
    }

    public function test_an_incomplete_recipe_is_not_saved(): void
    {
        Http::fake(['*' => Http::response($this->answer([...$this->recipe(), 'steps' => []]))]);

        $this->ask()->assertStatus(503)->assertJsonPath('message', 'No pude escribir la receta. Inténtalo de nuevo.');

        $this->assertArrayNotHasKey('recipe', $this->plan->fresh()->plan['days'][0]['meals'][1]);
    }

    public function test_only_dishes_of_my_own_diet(): void
    {
        Http::fake();
        $message = 'Ese plato ya no está en tu dieta. Actualiza la pantalla.';

        $this->ask(day: 2, meal: 0)->assertStatus(422)->assertJsonPath('message', $message);
        $this->ask(day: 0, meal: 9)->assertStatus(422)->assertJsonPath('message', $message);

        Sanctum::actingAs(User::factory()->create());
        $this->ask()->assertStatus(422)->assertJsonPath('message', $message);

        Http::assertNothingSent();
    }
}
