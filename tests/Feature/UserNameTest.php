<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;
use Tests\UsesAppDatabase;

class UserNameTest extends TestCase
{
    use UsesAppDatabase;

    public function test_each_word_starts_with_a_capital_letter(): void
    {
        foreach ([
            'yuri' => 'Yuri',
            'ana maría pérez' => 'Ana María Pérez',
            'YURI MARROQUÍN' => 'Yuri Marroquín',
            'ángel núñez' => 'Ángel Núñez',
            'ana-lucía' => 'Ana-Lucía',
            'Ronald McDonald' => 'Ronald McDonald',
            '  luis  ' => 'Luis',
        ] as $typed => $shown) {
            $this->assertSame($shown, (new User(['name' => $typed]))->name);
        }
        $this->assertSame('', (new User)->name);
    }

    public function test_the_app_receives_it_when_signing_in(): void
    {
        $this->migrateApp();
        $this->postJson('/api/register', ['name' => 'yuri marroquín', 'email' => 'yuri@example.com', 'password' => 'secreta123'])
            ->assertCreated()->assertJsonPath('name', 'Yuri Marroquín');
        $this->postJson('/api/login', ['email' => 'yuri@example.com', 'password' => 'secreta123'])
            ->assertOk()->assertJsonPath('name', 'Yuri Marroquín');
    }
}
