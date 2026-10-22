<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = ProjectNotification::query()->where('user_id', $request->user()->id)
            ->latest()->limit(20)->get();

        return response()->json(['data' => $notifications, 'meta' => [
            'unread_count' => ProjectNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->count(),
        ]]);
    }

    public function read(Request $request, ProjectNotification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return response()->json(['data' => $notification]);
    }

    public function readAll(Request $request): JsonResponse
    {
        ProjectNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => ['status' => 'read']]);
    }
}
