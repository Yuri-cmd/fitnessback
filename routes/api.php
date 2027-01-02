<?php

use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\BodyMeasurementController;
use App\Http\Controllers\Api\DietController;
use App\Http\Controllers\Api\VersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\FcmTokenController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationSettingController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\GoalController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProgressCheckinController;
use App\Http\Controllers\Api\QuickMealController;
use App\Http\Controllers\Api\RecipeController;
use App\Http\Controllers\Api\RoutineController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\StreakController;
use App\Http\Controllers\Api\TrainingController;
use App\Http\Controllers\Api\WaterLogController;
use App\Http\Controllers\Api\WeeklyReportController;
use App\Http\Controllers\Api\WeightController;
use Illuminate\Support\Facades\Route;

Route::get('/version', [VersionController::class, 'check']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Detrás de Cloudflare muchos usuarios comparten IP: el límite que protege va por correo, en el controlador.
Route::middleware('throttle:30,1')->group(function () {
    Route::post('/password/code', [PasswordResetController::class, 'sendCode']);
    Route::post('/password/reset', [PasswordResetController::class, 'reset']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/password', [AuthController::class, 'changePassword']);
    Route::delete('/account', [AuthController::class, 'deleteAccount']);
    
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::post('/profile', [ProfileController::class, 'update']);
    
    Route::get('/weight-logs', [WeightController::class, 'index']);
    Route::post('/weight-logs', [WeightController::class, 'store']);
    
    Route::get('/exercises', [ExerciseController::class, 'index']);
    Route::get('/exercises/last-weights', [ExerciseController::class, 'lastWeights']);
    Route::get('/exercises/last-sessions', [ExerciseController::class, 'lastSessions']);
    Route::post('/exercises', [ExerciseController::class, 'store']);
    Route::put('/exercises/{exercise}', [ExerciseController::class, 'update']);

    Route::get('/routines', [RoutineController::class, 'index']);
    Route::get('/routines/archived', [RoutineController::class, 'archived']);
    Route::post('/routines', [RoutineController::class, 'store']);
    Route::put('/routines/{routine}', [RoutineController::class, 'update']);
    Route::delete('/routines/{routine}', [RoutineController::class, 'destroy']);
    Route::post('/routines/{routine}/complete', [RoutineController::class, 'complete']);
    Route::post('/routines/{routine}/archive', [RoutineController::class, 'archive']);
    Route::post('/routines/{routine}/unarchive', [RoutineController::class, 'unarchive']);
    Route::get('/workouts/history', [RoutineController::class, 'workoutHistory']);
    Route::get('/workouts/weekly-progress', [RoutineController::class, 'weeklyProgress']);

    // Programas listos y semana de descarga
    Route::prefix('training')->group(function () {
        Route::get('/programs', [TrainingController::class, 'programs']);
        Route::post('/programs/{program}', [TrainingController::class, 'addProgram']);
        Route::get('/status', [TrainingController::class, 'status']);
        Route::post('/deload', [TrainingController::class, 'startDeload']);
        Route::delete('/deload', [TrainingController::class, 'endDeload']);
    });

    // Resumen semanal con IA
    Route::get('/reports/weekly', [WeeklyReportController::class, 'show']);
    Route::post('/reports/weekly', [WeeklyReportController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/goals', [GoalController::class, 'index']);
    Route::post('/goals', [GoalController::class, 'store']);
    Route::put('/goals/{goal}', [GoalController::class, 'update']);
    Route::delete('/goals/{goal}', [GoalController::class, 'destroy']);

    // Hidratación
    Route::get('/water-logs', [WaterLogController::class, 'index']);
    Route::post('/water-logs', [WaterLogController::class, 'store']);
    Route::delete('/water-logs/last', [WaterLogController::class, 'destroy']);

    // Nutrición (dieta con IA)
    Route::prefix('progress')->group(function () {
        Route::get('/checkins', [ProgressCheckinController::class, 'index']);
        Route::get('/checkins/{checkin}/photo/{view}', [ProgressCheckinController::class, 'photo'])
            ->whereIn('view', ['front', 'side', 'back']);
        Route::delete('/checkins/{checkin}', [ProgressCheckinController::class, 'destroy']);

        Route::middleware('throttle:10,1')->group(function () {
            Route::post('/scale', [ProgressCheckinController::class, 'readScale']);
            Route::post('/checkins', [ProgressCheckinController::class, 'store']);
            Route::post('/checkins/{checkin}/analyze', [ProgressCheckinController::class, 'analyze']);
        });
    });

    Route::prefix('diet')->group(function () {
        Route::get('/plan', [DietController::class, 'plan']);
        Route::get('/day', [DietController::class, 'day']);
        Route::get('/quick-meals', [QuickMealController::class, 'index']);
        Route::post('/quick-meals', [QuickMealController::class, 'log']);
        Route::post('/favorites', [QuickMealController::class, 'storeFavorite']);
        Route::delete('/favorites/{favorite}', [QuickMealController::class, 'destroyFavorite']);
        Route::get('/adjustment', [DietController::class, 'adjustment']);
        Route::post('/adjustment', [DietController::class, 'applyAdjustment']);
        Route::get('/meals/{mealLog}/photo', [DietController::class, 'photo']);
        Route::delete('/meals/{mealLog}', [DietController::class, 'destroyMeal']);

        // Las llamadas a la IA tienen costo: se limitan por usuario.
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('/plan', [DietController::class, 'generatePlan']);
            Route::post('/recipe', [RecipeController::class, 'store']);
            Route::post('/meals', [DietController::class, 'storeMeal']);
            Route::post('/review', [DietController::class, 'review']);
        });
    });

    // Rachas
    Route::get('/streaks', [StreakController::class, 'index']);

    // Configuración de notificaciones
    Route::get('/notification-settings', [NotificationSettingController::class, 'show']);
    Route::put('/notification-settings', [NotificationSettingController::class, 'update']);

    // Logros
    Route::get('/achievements', [AchievementController::class, 'index']);

    // Medidas corporales
    Route::get('/measurements', [BodyMeasurementController::class, 'index']);
    Route::post('/measurements', [BodyMeasurementController::class, 'store']);
    Route::delete('/measurements/{bodyMeasurement}', [BodyMeasurementController::class, 'destroy']);

    // FCM Tokens
    Route::post('/fcm-token', [FcmTokenController::class, 'store']);
    Route::delete('/fcm-token', [FcmTokenController::class, 'destroy']);

    // Notificaciones push (prueba)
    Route::prefix('notifications')->group(function () {
        Route::post('/test',         [NotificationController::class, 'test']);
        // Escriben a otras personas: solo los usuarios de ADMIN_USER_IDS.
        Route::middleware('can:notify-users')->group(function () {
            Route::post('/broadcast',    [NotificationController::class, 'broadcast']);
            Route::post('/send-to-user', [NotificationController::class, 'sendToUser']);
        });
    });

    // Estadísticas
    Route::prefix('stats')->group(function () {
        Route::get('/weight-history', [StatsController::class, 'weightHistory']);
        Route::get('/volume-by-muscle', [StatsController::class, 'volumeByMuscle']);
        Route::get('/activity-heatmap', [StatsController::class, 'activityHeatmap']);
        Route::get('/personal-records', [StatsController::class, 'personalRecords']);
        Route::get('/progress-by-exercise', [StatsController::class, 'progressByExercise']);
        Route::get('/progress-by-routine', [StatsController::class, 'progressByRoutine']);
    });
});
