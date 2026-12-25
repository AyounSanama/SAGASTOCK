<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Country;
use Illuminate\Http\JsonResponse;

/** La liste des pays. */
class CountryController extends Controller
{
    /**
     * Montre les pays.
     *
     * Adresse : GET /countries.
     * Qui : Admin Sago (droit « organizations.manage » ou « missions.view »).
     * Téléphone : page « Nouvelle organisation », choix des pays.
     * Site : mêmes choix dans le formulaire.
     * Change : rien, on lit seulement.
     * Protection : une simple liste de pays, sans secret.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'countries' => Country::where('is_active', true)->orderBy('name')->get(['id', 'iso2', 'name']),
        ]);
    }
}
