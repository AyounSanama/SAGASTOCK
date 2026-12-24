<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/**
 * La double authentification.
 * Première clé : le mot de passe. Deuxième clé : un code à 6 chiffres qui
 * change toutes les 30 secondes dans le téléphone de la personne (norme RFC 6238).
 */
class TwoFactorService
{
    /** Les lettres et chiffres permis dans la clé secrète. */
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Un code vit 30 secondes. */
    private const PERIOD = 30;

    /** On prépare une nouvelle clé secrète. Elle ne protège rien tant qu'elle n'est pas confirmée. */
    public function begin(User $user): string
    {
        // 32 lettres tirées au hasard : impossible à deviner.
        $secret = '';
        for ($i = 0; $i < 32; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return $secret;
    }

    /** L'adresse spéciale que l'application de codes sait lire. */
    public function uri(User $user): string
    {
        return 'otpauth://totp/'.rawurlencode('PharmaCare:'.$user->email).'?'.http_build_query([
            'secret' => $user->two_factor_secret, 'issuer' => 'PharmaCare', 'digits' => 6, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Le dessin carré à photographier. Il est fabriqué ici : la clé ne part chez personne d'autre. */
    public function qrCode(User $user): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($this->uri($user));

        // On enlève la première ligne du fichier image : inutile dans une page.
        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /**
     * La personne montre un premier code juste : on allume la protection.
     *
     * @return array<int, string>|null Les codes de secours, ou rien si le code est faux.
     */
    public function confirm(User $user, string $code): ?array
    {
        // Pas de clé préparée, ou protection déjà allumée : on ne fait rien.
        if (! $user->two_factor_secret || $user->hasTwoFactor() || ! $this->consumeCode($user, $code)) {
            return null;
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->renewRecoveryCodes($user);
    }

    /** On donne 8 codes de secours tout neufs. Les anciens ne marchent plus. */
    public function renewRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            // Exemple de forme : ab12c-3de4f.
            $codes[] = substr(bin2hex(random_bytes(3)), 0, 5).'-'.substr(bin2hex(random_bytes(3)), 0, 5);
        }
        // Dans la base on range seulement les empreintes.
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->fingerprint(...), $codes)])->save();

        return $codes;
    }

    /** Le code donné est-il bon ? On accepte le code du téléphone ou un code de secours. */
    public function verify(User $user, string $code): bool
    {
        return $user->hasTwoFactor() && ($this->consumeCode($user, $code) || $this->consumeRecoveryCode($user, $code));
    }

    /** On éteint la protection et on jette la clé. */
    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
        ])->save();
    }

    /** Le calcul officiel du code à 6 chiffres pour un moment donné. */
    public function codeAt(string $secret, int $step): string
    {
        // On transforme la clé écrite en lettres en vraie clé pour l'ordinateur.
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr((int) bindec($byte));
            }
        }
        // On mélange la clé et l'heure, puis on garde 6 chiffres.
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** On regarde le code du téléphone, et on le brûle s'il est bon. */
    private function consumeCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        // Deux demandes au même instant ne peuvent pas utiliser le même code : on ferme la porte derrière nous.
        return DB::transaction(function () use ($user, $code): bool {
            $fresh = User::whereKey($user->getKey())->lockForUpdate()->first();
            $now = intdiv(now()->getTimestamp(), self::PERIOD);
            // Une montre peut avancer ou retarder un peu : on accepte 30 secondes avant et après.
            foreach ([$now, $now - 1, $now + 1] as $step) {
                if ($step > (int) $fresh?->two_factor_last_step && hash_equals($this->codeAt((string) $fresh->two_factor_secret, $step), $code)) {
                    $user->forceFill(['two_factor_last_step' => $step])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /** On regarde les codes de secours. Chacun marche une seule fois. */
    private function consumeRecoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $fresh = User::whereKey($user->getKey())->lockForUpdate()->first();
            $left = $fresh?->two_factor_recovery_codes ?? [];
            $used = array_search($this->fingerprint($code), $left, true);
            if ($used === false) {
                return false;
            }
            unset($left[$used]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();

            return true;
        });
    }

    /** L'empreinte d'un code : on peut comparer, mais pas retrouver le code. */
    private function fingerprint(string $code): string
    {
        return hash_hmac('sha256', strtolower(trim($code)), (string) config('app.key'));
    }
}
