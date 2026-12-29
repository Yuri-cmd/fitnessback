<?php

/*
 * Programas listos para empezar. Cada ejercicio: [nombre, series, reps mín., reps máx., descanso en segundos].
 * Los nombres corresponden al catálogo exercises_base.
 */
return [
    'full_body' => [
        'name' => 'Cuerpo completo',
        'days_per_week' => 3,
        'level' => 'Principiante',
        'schedule' => 'Lunes, miércoles y viernes',
        'description' => 'Trabajas todo el cuerpo en cada sesión. La mejor opción si empiezas o tienes poco tiempo.',
        'training_days' => [1, 3, 5],
        'routines' => [
            'Cuerpo completo A' => [
                ['Sentadilla', 3, 6, 10, 120],
                ['Press de banca', 3, 6, 10, 120],
                ['Remo con barra', 3, 8, 12, 90],
                ['Elevaciones laterales', 3, 12, 15, 60],
                ['Crunch', 3, 12, 20, 60],
            ],
            'Cuerpo completo B' => [
                ['Peso muerto rumano', 3, 8, 12, 120],
                ['Press militar', 3, 6, 10, 120],
                ['Jalón al pecho', 3, 8, 12, 90],
                ['Zancadas', 3, 10, 12, 90],
                ['Curl con barra', 3, 10, 12, 60],
            ],
            'Cuerpo completo C' => [
                ['Prensa', 3, 10, 15, 120],
                ['Press inclinado', 3, 8, 12, 90],
                ['Remo bajo', 3, 8, 12, 90],
                ['Hip thrust', 3, 8, 12, 90],
                ['Extensión de tríceps', 3, 10, 15, 60],
            ],
        ],
    ],
    'upper_lower' => [
        'name' => 'Torso / Pierna',
        'days_per_week' => 4,
        'level' => 'Intermedio',
        'schedule' => 'Lunes, martes, jueves y viernes',
        'description' => 'Cada músculo dos veces por semana, con buen descanso entre sesiones.',
        'training_days' => [1, 2, 4, 5],
        'routines' => [
            'Torso A' => [
                ['Press de banca', 4, 6, 8, 120],
                ['Remo con barra', 4, 6, 10, 120],
                ['Press militar', 3, 8, 10, 90],
                ['Jalón al pecho', 3, 8, 12, 90],
                ['Curl con barra', 3, 8, 12, 60],
                ['Extensión de tríceps', 3, 10, 15, 60],
            ],
            'Pierna A' => [
                ['Sentadilla', 4, 6, 8, 150],
                ['Peso muerto rumano', 3, 8, 10, 120],
                ['Extensión de piernas', 3, 12, 15, 60],
                ['Curl femoral', 3, 10, 12, 60],
                ['Elevación de talones', 4, 10, 15, 60],
            ],
            'Torso B' => [
                ['Press inclinado', 4, 8, 10, 120],
                ['Remo con mancuerna', 4, 8, 12, 90],
                ['Aperturas con mancuernas', 3, 10, 15, 60],
                ['Elevaciones laterales', 4, 12, 15, 60],
                ['Curl martillo', 3, 10, 12, 60],
                ['Press francés', 3, 10, 12, 60],
            ],
            'Pierna B' => [
                ['Prensa', 4, 10, 12, 120],
                ['Hip thrust', 4, 8, 12, 90],
                ['Sentadilla búlgara', 3, 8, 12, 90],
                ['Curl femoral', 3, 10, 15, 60],
                ['Elevación de talones sentado', 4, 12, 15, 60],
            ],
        ],
    ],
    'push_pull_legs' => [
        'name' => 'Empuje / Tirón / Pierna',
        'days_per_week' => 3,
        'level' => 'Intermedio',
        'schedule' => '3 días, o repite el ciclo para entrenar 6',
        'description' => 'Agrupa los músculos que trabajan juntos. Sesiones enfocadas y fáciles de repetir.',
        'training_days' => [1, 3, 5],
        'routines' => [
            'Empuje' => [
                ['Press de banca', 4, 6, 10, 120],
                ['Press inclinado', 3, 8, 12, 90],
                ['Press militar', 3, 8, 10, 90],
                ['Elevaciones laterales', 4, 12, 15, 60],
                ['Extensión de tríceps', 3, 10, 15, 60],
            ],
            'Tirón' => [
                ['Jalón al pecho', 4, 8, 12, 90],
                ['Remo con barra', 4, 6, 10, 120],
                ['Remo bajo', 3, 10, 12, 90],
                ['Face pull', 3, 12, 15, 60],
                ['Curl con barra', 3, 8, 12, 60],
                ['Curl martillo', 3, 10, 12, 60],
            ],
            'Pierna' => [
                ['Sentadilla', 4, 6, 10, 150],
                ['Peso muerto rumano', 3, 8, 12, 120],
                ['Prensa', 3, 10, 15, 90],
                ['Curl femoral', 3, 10, 15, 60],
                ['Elevación de talones', 4, 10, 15, 60],
            ],
        ],
    ],
];
