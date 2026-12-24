<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Concerns\ValidatesPlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationEffectiveConfiguration;
use App\Models\PlatformStandardVersion;
use App\Services\AuditService;
use App\Services\PlatformStandardAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Donne des réglages à une organisation, après un aperçu. */
class PlatformStandardAssignmentController extends Controller
{
    use ValidatesPlatformSettings;
    public function __construct(private readonly PlatformStandardAssignmentService $assignments, private readonly AuditService $audit) {}

    /** Montre ce qui va changer, sans rien enregistrer. */
    public function preview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'version_id' => ['required', 'uuid', 'exists:platform_standard_versions,id'],
            'category_key' => ['nullable', 'string', 'in:general,access,synchronization,security,platform'],
        ]);
        $organization = Organization::where('is_active', true)->findOrFail($data['organization_id']);
        $version = PlatformStandardVersion::with('standard')->findOrFail($data['version_id']);
        $preview = $this->assignments->preview($organization, $version) + [
            'category_key' => $data['category_key'] ?? null,
            'category_label' => $this->categoryLabel($data['category_key'] ?? null),
        ];
        $request->session()->put('pending_assignment_preview', $preview);

        if (! empty($data['category_key'])) {
            return redirect()->route('configuration.platform-standards.organizations.assist', $organization)
                ->with('assignment_preview', $preview);
        }

        return redirect()->route('configuration.platform-standards.index', ['section' => 'assignments'])
            ->with('assignment_preview', $preview);
    }

    /** Montre ce que les réglages écrits à la main vont changer. */
    public function previewManual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'category' => ['required', Rule::in(PlatformStandardAssignmentService::MANUAL_CATEGORIES)],
        ]);
        $organization = Organization::where('is_active', true)->findOrFail($data['organization_id']);
        $settings = $this->validatedSettings($request, $data['category']);
        $preview = $this->assignments->previewManual($organization, $data['category'], $settings);
        $request->session()->put('pending_manual_configuration', $preview);

        return redirect()->route('configuration.platform-standards.organizations.assist', $organization)
            ->with('assignment_preview', $preview);
    }

    /** Applique les réglages écrits à la main. */
    public function publishManual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'category' => ['required', Rule::in(PlatformStandardAssignmentService::MANUAL_CATEGORIES)],
        ]);
        $preview = $request->session()->get('pending_manual_configuration');
        abort_unless(is_array($preview)
            && hash_equals((string) ($preview['organization_id'] ?? ''), $data['organization_id'])
            && hash_equals((string) ($preview['category_key'] ?? ''), $data['category']), 422);
        $organization = Organization::where('is_active', true)->findOrFail($data['organization_id']);
        $effective = $this->assignments->publishManual(
            $organization, $data['category'], (array) ($preview['after_configuration'] ?? []), $request->user()
        );
        $this->audit->record($request, 'organization_configuration.applied', $effective, [], [
            'organization_id' => $organization->id,
            'configuration_category' => $data['category'],
            'previous_version' => $preview['current_configuration_version'],
            'new_version' => $this->assignments->configurationVersionLabel($effective->configuration_version),
            'changed_fields' => $effective->changes,
            'synchronization_status' => $effective->synchronization_status,
        ]);
        $request->session()->forget('pending_manual_configuration');

        return redirect()->route('configuration.platform-standards.organizations.assist', $organization)
            ->with('success', 'Configuration appliquée. Version '.$this->assignments->configurationVersionLabel($effective->configuration_version).' en attente de synchronisation.');
    }

    /** Remet d’anciens réglages en service. */
    public function restoreManual(Request $request, OrganizationEffectiveConfiguration $configuration): RedirectResponse
    {
        abort_unless($configuration->configuration_category
            && in_array($configuration->configuration_category, PlatformStandardAssignmentService::MANUAL_CATEGORIES, true), 422);

        $organization = Organization::where('is_active', true)->findOrFail($configuration->organization_id);
        $definition = (array) data_get($configuration->configuration, 'definition', []);
        $restored = $this->assignments->publishManual(
            $organization,
            $configuration->configuration_category,
            $definition,
            $request->user(),
            force: true,
            action: 'restored',
        );
        $this->audit->record($request, 'organization_configuration.restored', $restored, [], [
            'organization_id' => $organization->id,
            'configuration_category' => $configuration->configuration_category,
            'restored_from' => $this->assignments->configurationVersionLabel($configuration->configuration_version),
            'new_version' => $this->assignments->configurationVersionLabel($restored->configuration_version),
            'changed_fields' => $restored->changes,
        ]);

        return redirect()->route('configuration.platform-standards.index', ['tab' => 'history'])
            ->with('success', 'Configuration restaurée dans une nouvelle version. L’historique précédent est conservé.');
    }

    /** Donne le modèle de réglages à l’organisation. */
    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate(['organization_id' => ['required', 'uuid', 'exists:organizations,id'], 'version_id' => ['required', 'uuid', 'exists:platform_standard_versions,id']]);
        $confirmed = $request->session()->get('pending_assignment_preview');
        abort_unless(is_array($confirmed)
            && hash_equals((string) ($confirmed['organization_id'] ?? ''), $data['organization_id'])
            && hash_equals((string) ($confirmed['version_id'] ?? ''), $data['version_id']), 422);
        $organization = Organization::where('is_active', true)->findOrFail($data['organization_id']);
        $version = PlatformStandardVersion::with('standard')->findOrFail($data['version_id']);
        $effective = $this->assignments->publish($organization, $version, $request->user());
        $this->audit->record($request, 'platform_standard.assigned_and_published', $effective, [], [
            'organization_id' => $organization->id,
            'configuration_category' => $confirmed['category_key'] ?? null,
            'previous_version' => $confirmed['current_configuration_version'] ?? 'Aucune',
            'new_version' => 'v'.$effective->configuration_version,
            'standard_version' => $version->label,
            'changed_fields' => $confirmed['changes'] ?? [],
            'checksum' => $effective->checksum,
            'synchronization_status' => $effective->synchronization_status,
        ]);
        $request->session()->forget('pending_assignment_preview');

        return redirect()->route('configuration.platform-standards.organizations.assist', $organization)
            ->with('success', "Configuration {$effective->configuration_version} appliquée à {$organization->name} et mise en attente de synchronisation.");
    }

    /** Le nom français d’une famille de réglages. */
    private function categoryLabel(?string $key): string
    {
        return match ($key) {
            'general' => 'Général',
            'access' => 'Accès & rôles',
            'synchronization' => 'Synchronisation',
            'security' => 'Sécurité',
            'platform' => 'Paramètres plateforme',
            default => 'Configuration plateforme',
        };
    }
}
