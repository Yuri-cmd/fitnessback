<?php

namespace App\Services;

use App\Models\UserProfile;

/**
 * Las metas diarias se calculan aquí y no en la IA, para que sean
 * consistentes y respeten mínimos seguros.
 */
class NutritionCalculator
{
    /**
     * @return array{goal: string, calories: int, protein_g: int, carbs_g: int, fat_g: int}
     */
    public function targets(UserProfile $profile, string $goal): array
    {
        $heightM = $profile->height / 100;
        $bmi = $profile->current_weight / ($heightM * $heightM);

        // Sin déficit para menores de edad ni para personas con bajo peso.
        if ($goal === 'lose' && ($profile->age < 18 || $bmi < 18.5)) {
            $goal = 'maintain';
        }

        $calories = $profile->tdee + match ($goal) {
            'lose' => -450,
            'gain' => 300,
            default => 0,
        };
        $calories = (int) max($calories, $profile->gender === 'male' ? 1500 : 1200);

        // Con sobrepeso, la proteína se calcula sobre un peso de referencia (IMC 25).
        $referenceWeight = min($profile->current_weight, 25 * $heightM * $heightM);
        $protein = (int) round($referenceWeight * ($goal === 'maintain' ? 1.6 : 1.8));
        $fat = (int) round($calories * 0.27 / 9);
        $carbs = (int) max(0, round(($calories - $protein * 4 - $fat * 9) / 4));

        return [
            'goal' => $goal,
            'calories' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
        ];
    }
}
