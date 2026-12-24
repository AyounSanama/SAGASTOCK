<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\StandardList;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * LES COMPTES D'ESSAI : un compte par rôle, pour essayer l'application.
 * Toutes les personnes, les ONG et les patients sont inventés.
 *
 * Commande : php artisan db:seed --class=TestAccountsSeeder
 * On peut la relancer : elle ne crée rien en double.
 */
class TestAccountsSeeder extends Seeder
{
    /** Le mot de passe commun des comptes d'essai. */
    private string $password;

    public function run(): void
    {
        // Interdit sur le vrai site : ces comptes sont seulement pour les essais.
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Les comptes d’essai sont interdits hors du poste de développement.');
        }

        // Le mot de passe est rangé dans le fichier .env, jamais dans le code.
        $this->password = (string) env('SAGASTOCK_TEST_PASSWORD');
        if ($this->password === '') {
            throw new RuntimeException('Ajoutez SAGASTOCK_TEST_PASSWORD dans le fichier .env.');
        }

        // Tout ou rien : si une étape rate, on ne garde rien.
        DB::transaction(function (): void {
            // Le compte de la plateforme.
            $this->account('sago', 'Sago Essai', 'sago_admin', 'platform', null, null);

            // Première ONG : deux pays.
            $sante = $this->organization('ESSAI-SANTE', 'ONG Essai Santé');
            $cm = $this->country($sante, 'CM', 'Cameroun', 'ABENA');
            $td = $this->country($sante, 'TD', 'Tchad', 'MAHAMAT');
            $this->account('coord', 'Coordination Cameroun', 'coordination_admin', 'mission', $cm['mission']->id, $sante);
            $this->account('coord.lecture', 'Coordination Lecture', 'coordination_admin', 'mission', $cm['mission']->id, $sante, true);
            $this->account('projet', 'Projet Cameroun', 'project_admin', 'project', $cm['project']->id, $sante);
            $this->account('fosa', 'Responsable FOSA', 'site_admin', 'site', $cm['site']->id, $sante);
            $this->account('agent', 'Agent FOSA', 'site_user', 'site', $cm['site']->id, $sante);
            $this->account('coord.tchad', 'Coordination Tchad', 'coordination_admin', 'mission', $td['mission']->id, $sante);

            // Deuxième ONG : elle ne doit rien voir de la première.
            $vie = $this->organization('ESSAI-VIE', 'ONG Essai Vie');
            $autre = $this->country($vie, 'CM', 'Cameroun', 'ZOGO');
            $this->account('coord.vie', 'Coordination ONG Vie', 'coordination_admin', 'mission', $autre['mission']->id, $vie);
            $this->account('agent.vie', 'Agent ONG Vie', 'site_user', 'site', $autre['site']->id, $vie);
        });
    }

    /** Crée une ONG. */
    private function organization(string $code, string $name): Organization
    {
        return Organization::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
    }

    /** Crée un pays complet : mission, projet, FOSA, site, patient et liste standard. */
    private function country(Organization $organization, string $iso, string $label, string $patient): array
    {
        // Le début commun de chaque fiche : à quelle ONG elle appartient.
        $own = ['organization_id' => $organization->id];
        // Une fin de code unique, pour reconnaître les fiches.
        $end = "{$organization->code}-$iso";

        // La mission, dans son pays.
        $mission = Mission::firstOrCreate([...$own, 'code' => "M-$iso"], ['country_id' => Country::where('iso2', $iso)->firstOrFail()->id, 'name' => "Mission $label", 'is_active' => true]);
        // La fiche de l'ONG connaît aussi ce pays. Dès le deuxième, elle devient « Multipays ».
        $organization->countries()->syncWithoutDetaching([$mission->country_id]);
        $organization->update(['geographic_access_type' => $organization->countries()->count() > 1 ? 'multi_country' : 'single_country']);
        // Le projet de la mission.
        $project = Project::firstOrCreate([...$own, 'code' => "P-$iso"], ['mission_id' => $mission->id, 'name' => "Projet Essai $label", 'status' => 'active']);
        // La formation sanitaire, déjà validée.
        $facility = HealthFacility::firstOrCreate([...$own, 'code' => "F-$iso"], ['mission_id' => $mission->id, 'name' => "Centre de santé Essai $label", 'facility_type' => 'health_center', 'is_active' => true, 'validation_status' => HealthFacility::STATUS_VALIDATED]);
        // On relie la formation sanitaire au projet.
        $facility->projects()->syncWithoutDetaching([$project->id]);
        // Le site où l'on donne les médicaments.
        $site = Site::firstOrCreate([...$own, 'code' => "S-$iso"], ['health_facility_id' => $facility->id, 'name' => "Pharmacie Essai $label", 'site_type' => 'pharmacy', 'is_active' => true]);
        // Un patient inventé.
        Patient::firstOrCreate([...$own, 'code' => "PAT-$end"], ['health_facility_id' => $facility->id, 'site_id' => $site->id, 'first_name' => 'Essai', 'last_name' => $patient, 'date_of_birth' => '1990-01-01', 'sex' => 'female', 'is_active' => true]);

        // Deux médicaments, propres à cette ONG.
        $products = collect(['PARA500' => 'Paracétamol 500 mg', 'AMOX250' => 'Amoxicilline 250 mg'])
            ->map(fn (string $name, string $code) => Product::firstOrCreate([...$own, 'code' => $code], ['name' => $name, 'product_type' => 'medicine', 'is_active' => true]));
        // La liste standard du projet.
        $list = StandardList::firstOrCreate([...$own, 'scope_type' => 'project', 'scope_id' => $project->id], ['code' => "LS-$iso", 'name' => "Liste standard $label", 'is_active' => true]);
        // Sa première version, déjà publiée. On ne la refait pas si elle existe.
        if (! $list->versions()->exists()) {
            $list->versions()->create(['version_number' => 1, 'status' => 'published', 'published_at' => now()])
                ->products()->sync($products->pluck('id'));
        }

        return compact('mission', 'project', 'site');
    }

    /** Crée un compte avec un seul rôle, ou le remet comme au départ. */
    private function account(string $login, string $name, string $role, string $scopeType, ?string $scopeId, ?Organization $organization, bool $readOnly = false): void
    {
        $user = User::updateOrCreate(['email' => "$login@pharmacare.test"], [
            'username' => $login, 'name' => $name, 'organization_id' => $organization?->id,
            'password' => $this->password, 'is_active' => true, 'must_change_password' => false, 'read_only' => $readOnly,
            // On enlève un éventuel blocage après trop d'erreurs.
            'failed_login_attempts' => 0, 'locked_until' => null,
        ]);
        $user->roles()->sync([Role::where('code', $role)->firstOrFail()->id => ['scope_type' => $scopeType, 'scope_id' => $scopeId]]);
    }
}
