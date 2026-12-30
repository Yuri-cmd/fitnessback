<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'Mueve un total de 10,000kg en una sesión.';

    // Con espacios duros, para que «10 000 kg» no se parta entre dos líneas.
    private const NEW = "Levanta 10\u{A0}000\u{A0}kg en un entrenamiento, sumando peso × reps de cada serie.";

    public function up(): void
    {
        DB::table('achievements')->where('description', self::OLD)->update(['description' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('achievements')->where('description', self::NEW)->update(['description' => self::OLD]);
    }
};
