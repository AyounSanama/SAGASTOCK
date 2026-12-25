<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\StockWatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Les petits messages de la cloche. */
class NotificationController extends Controller
{
    /**
     * Montre les messages de la cloche.
     *
     * Adresse : GET /notifications.
     * Qui : toute personne connectée.
     * Téléphone : la cloche et la page « Notifications ».
     * Site : la cloche et la page des notifications.
     * Change : rien, on lit seulement.
     * Protection : chacun ne voit que ses messages. 100 messages au plus.
     */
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

    /**
     * Du nouveau ? Rend le nombre de messages à lire et le numéro du stock.
     *
     * Adresse : GET /notifications/news.
     * Qui : toute personne connectée.
     * Téléphone : appelée toute seule de temps en temps, pour la cloche et le stock.
     * Site : même question, posée par la cloche.
     * Change : rien, on lit seulement.
     * Protection : rend deux nombres seulement, jamais de données de stock.
     */
    public function news(Request $request, StockWatchService $stock): JsonResponse
    {
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'stock_version' => $stock->version($request->user()),
        ]);
    }

    /**
     * Marque un message comme lu.
     *
     * Adresse : POST /notifications/{notification}/read.
     * Qui : toute personne connectée.
     * Téléphone : page « Notifications », on touche un message.
     * Site : la cloche, on touche un message.
     * Change : le message devient « lu ».
     * Protection : le message d’un autre répond « introuvable ».
     */
    public function read(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return response()->json(['message' => 'Notification marquée comme lue.']);
    }

    /**
     * Marque tous les messages comme lus.
     *
     * Adresse : POST /notifications/read-all.
     * Qui : toute personne connectée.
     * Téléphone : page « Notifications ».
     * Site : page des notifications.
     * Change : tous ses messages deviennent « lus ».
     * Protection : chacun ne touche qu’à ses messages.
     */
    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Toutes les notifications ont été marquées comme lues.']);
    }
}
