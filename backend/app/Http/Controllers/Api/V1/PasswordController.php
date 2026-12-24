<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use App\Support\PasswordPolicy;
/** Le changement de mot de passe. */
class PasswordController extends Controller {
    public function __construct(private AuditService $audit) {}
    /** Change le mot de passe, après avoir vérifié l’ancien. */
    public function update(Request $request): JsonResponse {
        $data=$request->validate(['current_password'=>['required','current_password:sanctum'],'password'=>['required','confirmed',PasswordPolicy::rule()]]);
        $request->user()->update(['password'=>Hash::make($data['password']),'must_change_password'=>false,'password_changed_at'=>now()]);
        // Le ticket (jeton) du téléphone qui vient de changer le mot de passe.
        $current=$request->user()->currentAccessToken();
        // On garde ce ticket-là et on déchire tous les autres : les autres téléphones sont déconnectés.
        $request->user()->tokens()->when($current instanceof PersonalAccessToken,fn($query)=>$query->whereKeyNot($current->getKey()))->delete();
        $this->audit->record($request,'user.password_changed',$request->user());
        return response()->json(['message'=>'Mot de passe modifié.']);
    }
}
