<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StockWatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Les petits messages de la cloche. */
class NotificationController extends Controller
{
    /** Montre les messages de la cloche. */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()->limit(100)->get()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                ...$notification->data,
                'read' => $notification->read_at !== null,
                'read_at' => $notification->read_at?->toISOString(),
                'created_at' => $notification->created_at?->toISOString(),
            ]);

        return response()->json([
            'data' => $notifications,
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /** Du nouveau ? Rend le nombre de messages à lire et le numéro du stock. */
    public function news(Request $request, StockWatchService $stock): JsonResponse
    {
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'stock_version' => $stock->version($request->user()),
        ]);
    }

    /** Marque un message comme lu. */
    public function read(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return response()->json(['message' => 'Notification marquée comme lue.']);
    }

    /** Marque tous les messages comme lus. */
    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Toutes les notifications ont été marquées comme lues.']);
    }
}
