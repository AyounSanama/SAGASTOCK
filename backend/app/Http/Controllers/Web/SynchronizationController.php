<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\SynchronizationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** La page Synchronisation : ce que les téléphones de la FOSA ont envoyé, et ce qui a été refusé. */
class SynchronizationController extends Controller
{
    /** Montre la page. */
    public function index(Request $request, SynchronizationService $synchronization): View
    {
        return view('synchronization.index', ['board' => $synchronization->board($request->user())]);
    }
}
