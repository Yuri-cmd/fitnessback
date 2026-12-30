<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Models\UserStreak;
use App\Services\UserClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->settingFor($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workout_reminder_enabled'     => 'sometimes|boolean',
            'workout_reminder_time'        => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'water_reminder_enabled'       => 'sometimes|boolean',
            'water_reminder_times'         => 'sometimes|array|min:1|max:6',
            'water_reminder_times.*'       => ['string', 'regex:/^\d{2}:\d{2}$/'],
            'water_goal_glasses'           => 'sometimes|integer|min:1|max:20',
            'morning_motivation_enabled'   => 'sometimes|boolean',
            'morning_motivation_time'      => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'evening_motivation_enabled'   => 'sometimes|boolean',
            'evening_motivation_time'      => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'birthday_notification_enabled' => 'sometimes|boolean',
            'utc_offset'                   => 'sometimes|integer|between:-720,840',
            'training_days'                => 'sometimes|nullable|array|max:7',
            'training_days.*'              => 'integer|between:1,7|distinct',
            'weigh_in_reminder_enabled'    => 'sometimes|boolean',
            'weigh_in_reminder_time'       => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'meal_reminder_enabled'        => 'sometimes|boolean',
            'meal_reminder_time'           => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'weekly_report_enabled'        => 'sometimes|boolean',
            'checkin_reminder_enabled'     => 'sometimes|boolean',
        ]);

        $user = $request->user();
        $setting = $this->settingFor($user);
        // Se lee antes de guardar: lo entrenado hasta hoy se cuenta con los días que regían.
        $streak = $request->has('training_days') && UserClock::isKnown($user) ? UserStreak::of($user) : null;
        $setting->fill($data)->save();

        if ($streak && $setting->wasChanged('training_days')) {
            $streak->reschedule(UserClock::now($user), $setting->training_days);
            $streak->save();
        }

        return response()->json($setting);
    }

    private function settingFor(User $user): NotificationSetting
    {
        return $user->notificationSetting
            ?? NotificationSetting::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'workout_reminder_enabled'     => true,
                    'workout_reminder_time'        => '20:00',
                    'water_reminder_enabled'       => true,
                    'water_reminder_times'         => ['09:00', '13:00', '18:00'],
                    'water_goal_glasses'           => 8,
                    'morning_motivation_enabled'   => true,
                    'morning_motivation_time'      => '07:00',
                    'evening_motivation_enabled'   => true,
                    'evening_motivation_time'      => '21:00',
                    'birthday_notification_enabled' => true,
                ]
            )->refresh();
    }
}
