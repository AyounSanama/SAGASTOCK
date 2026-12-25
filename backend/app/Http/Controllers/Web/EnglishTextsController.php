<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\EnglishTexts;
use Illuminate\Http\Response;

/** Donne au navigateur les textes anglais du site. Aucune donnée privée : seulement des mots de menus et de pages. */
class EnglishTextsController extends Controller
{
    /** Le navigateur garde ce fichier : il n'est pas relu à chaque page. */
    public function __invoke(): Response
    {
        return response('window.PC_TEXTS='.json_encode(EnglishTexts::all(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG).';', 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
