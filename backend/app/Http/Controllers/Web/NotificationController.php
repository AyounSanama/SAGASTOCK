<?php

namespace App\Http\Controllers\Web;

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
        $items = $request->user()->notifications()->latest()->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($items->items())->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->data['title'] ?? 'Notification',
                'message' => $item->data['message'] ?? '',
                'action_path' => $this->localPath($item->data['action_path'] ?? null),
                'read' => $item->read_at !== null,
                'created_at' => $item->created_at?->toISOString(),
            ]),
            'next_page' => $items->hasMorePages() ? $items->currentPage() + 1 : null,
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
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    /** Marque tous les messages comme lus. */
    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    /** Garde seulement une adresse de notre site, jamais un site étranger. */
    private function localPath(mixed $path): ?string
    {
        // La page visée vérifie toujours elle-même les droits de la personne.
        return is_string($path) && preg_match('~^/(?!/)[^\\\\\x00-\x20]*$~D', $path) ? $path : null;
    }
}
