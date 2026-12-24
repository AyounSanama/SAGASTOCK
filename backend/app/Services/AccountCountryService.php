<?php

namespace App\Services;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Site;
use App\Models\User;

/** Trouve le pays d'un compte, pour compléter son numéro de téléphone. */
class AccountCountryService
{
    /** Le pays (deux lettres) d'un lieu : coordination, projet, FOSA, site… Null si on ne sait pas. */
    public function forScope(mixed $type, mixed $id): ?string
    {
        if (! is_string($type) || ! is_string($id) || $id === '') {
            return null;
        }
        $missionId = match ($type) {
            'mission' => $id,
            'project' => Project::whereKey($id)->value('mission_id'),
            'facility' => HealthFacility::whereKey($id)->value('mission_id'),
            'site' => HealthFacility::whereKey(Site::whereKey($id)->value('health_facility_id'))->value('mission_id'),
            default => null,
        };
        if ($type === 'organization') {
            return $this->forOrganization(Organization::find($id));
        }

        return $missionId ? Mission::with('country')->find($missionId)?->country?->iso2 : null;
    }

    /** Le pays d'une organisation, seulement si elle n'en a qu'un. */
    public function forOrganization(?Organization $organization): ?string
    {
        $countries = $organization?->countries()->pluck('iso2') ?? collect();

        return $countries->count() === 1 ? $countries->first() : null;
    }

    /** Le pays d'un numéro de pays (la clé dans la table). */
    public function forCountryId(mixed $id): ?string
    {
        return is_string($id) ? Country::whereKey($id)->value('iso2') : null;
    }

    /** Le pays où travaille une personne, d'après son rôle. */
    public function forUser(User $user): ?string
    {
        $scope = $user->roles->first()?->pivot;

        return $this->forScope($scope?->scope_type, $scope?->scope_id) ?? $this->forOrganization($user->organization);
    }
}
