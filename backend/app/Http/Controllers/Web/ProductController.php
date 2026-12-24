<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Concerns\ReadsMedicalReferences;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Product;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\ProductCatalogService;
use App\Services\ProductSpreadsheetService;
use App\Services\UserScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Les produits de l'organisation, sur le site : la Coordination les crée, les relie et les importe. */
class ProductController extends Controller
{
    use ReadsMedicalReferences;

    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly ProductCatalogService $catalog,
        private readonly ProductSpreadsheetService $spreadsheet,
        private readonly AuditService $audit,
    ) {}

    /** Montre les produits. */
    public function index(Request $request): View
    {
        $organization = $this->coordinationOrganization($request);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:190'], 'level' => ['nullable', 'string', 'max:40'], 'status' => ['nullable', 'in:archived']]);
        $canManage = $this->canManageProducts($request, $organization);

        return view('projects.products', [
            'organization' => $organization,
            'products' => $this->catalog->search($organization, $filters),
            'withoutLink' => $organization->products()->whereDoesntHave('standardLinks')->count(),
            'choices' => $this->catalog->choices($organization),
            'types' => ProductCatalogService::TYPES,
            'filters' => $filters,
            'canManage' => $canManage,
            // Le produit à modifier, seulement s'il est bien dans cette organisation.
            'editing' => $canManage && $request->filled('edit')
                ? $organization->products()->with(['codes', 'standardLinks'])->findOrFail($request->string('edit')->toString())
                : null,
        ]);
    }

    /** Crée un produit, après avoir vérifié les informations. */
    public function store(Request $request): RedirectResponse
    {
        $organization = $this->coordinationOrganization($request);
        Gate::authorize('manage', [Product::class, $organization]);
        $product = $this->catalog->save($organization, $this->input($request, $organization));
        $this->audit->record($request, 'product.created', $product, [], $product->toArray());

        return redirect()->route('projects.products.index')->with('status', "Produit « {$product->name} » ajouté.");
    }

    /** Enregistre les changements. */
    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);
        $data = $this->input($request, $product->organization, $product);
        $old = $product->load(['codes', 'standardLinks'])->toArray();
        $product = $this->catalog->save($product->organization, $data, $product);
        $this->audit->record($request, 'product.updated', $product, $old, $product->toArray());

        return redirect()->route('projects.products.index')->with('status', "Produit « {$product->name} » modifié.");
    }

    /** Range l’élément aux archives. Rien n’est effacé. */
    public function archive(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);
        $product->update(['is_active' => false]);
        $product->delete();
        $this->audit->record($request, 'product.archived', $product);

        return back()->with('status', "Produit « {$product->name} » archivé.");
    }

    /** Ressort l’élément des archives. */
    public function restore(Request $request, string $id): RedirectResponse
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        Gate::authorize('update', $product);
        $product->restore();
        $product->update(['is_active' => true]);
        $this->audit->record($request, 'product.restored', $product);

        return back()->with('status', "Produit « {$product->name} » restauré.");
    }

    /** Télécharge les produits actuels, ou un modèle vide avec « ?modele=1 ». */
    public function export(Request $request): BinaryFileResponse
    {
        $organization = $this->coordinationOrganization($request);
        $empty = $request->boolean('modele');

        return response()->download(
            $this->spreadsheet->export($organization, ! $empty),
            ($empty ? 'modele-produits-' : 'produits-').$organization->code.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        )->deleteFileAfterSend();
    }

    /** Montre la page d’import et l’aperçu. */
    public function showImport(Request $request): View
    {
        $organization = $this->coordinationOrganization($request);
        Gate::authorize('manage', [Product::class, $organization]);
        $path = $this->waitingFile($request);

        return view('projects.products-import', [
            'organization' => $organization,
            // L'aperçu est refait à chaque affichage : il montre toujours la situation du moment.
            'preview' => $path ? $this->spreadsheet->preview($organization, $path) : null,
            'fileName' => $request->session()->get('product_import'),
        ]);
    }

    /** Étape 1 : on reçoit le fichier et on montre l'aperçu. Rien n'est encore enregistré. */
    public function previewImport(Request $request): RedirectResponse
    {
        $organization = $this->coordinationOrganization($request);
        Gate::authorize('manage', [Product::class, $organization]);
        $request->validate(
            ['file' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120']],
            ['file.required' => 'Choisissez un fichier Excel.', 'file.max' => 'Le fichier dépasse 5 Mo.', 'file.*' => 'Choisissez un fichier Excel au format .xlsx.'],
        );
        // On vérifie que le fichier se lit AVANT de le garder.
        $this->spreadsheet->preview($organization, $request->file('file')->getRealPath());
        Storage::disk('local')->putFileAs('imports-produits', $request->file('file'), $this->fileKey($request));
        $request->session()->put('product_import', mb_substr($request->file('file')->getClientOriginalName(), 0, 120));

        return redirect()->route('projects.products.import');
    }

    /** Étape 2 : la personne a lu l'aperçu et confirme. */
    public function confirmImport(Request $request): RedirectResponse
    {
        $organization = $this->coordinationOrganization($request);
        Gate::authorize('manage', [Product::class, $organization]);
        $path = $this->waitingFile($request);
        if (! $path) {
            return redirect()->route('projects.products.import')->withErrors(['file' => 'Choisissez d’abord un fichier.']);
        }
        $result = $this->spreadsheet->import($organization, $path);
        $this->audit->record($request, 'products.imported', $organization, [], [...$result, 'file' => $request->session()->get('product_import')]);
        $this->forget($request);

        return redirect()->route('projects.products.index')
            ->with('status', "Import terminé : {$result['created']} produit(s) ajouté(s), {$result['updated']} mis à jour, {$result['links']} lien(s) ajouté(s).");
    }

    /** Annule l’import. Aucun produit n’a changé. */
    public function cancelImport(Request $request): RedirectResponse
    {
        $this->forget($request);

        return redirect()->route('projects.products.import')->with('status', 'Import annulé : rien n’a été enregistré.');
    }

    /** L'organisation de la Coordination connectée. Les autres rôles n'entrent pas ici. */
    private function coordinationOrganization(Request $request): Organization
    {
        abort_unless(app(GovernanceService::class)->roleCode($request->user()) === GovernanceService::COORDINATION_ADMIN, 403);

        return $this->organization($request);
    }

    /** Dit si la personne peut modifier les produits. */
    private function canManageProducts(Request $request, Organization $organization): bool
    {
        return ! $request->user()->read_only && Gate::allows('manage', [Product::class, $organization]);
    }

    /** Prépare la saisie du formulaire : codes-barres écrits un par ligne, cases décochées comprises. */
    private function input(Request $request, Organization $organization, ?Product $product = null): array
    {
        $request->validate(['barcodes' => ['nullable', 'string', 'max:4000']]);
        $barcodes = collect(preg_split('/\R/u', (string) $request->input('barcodes')))->map(fn ($value) => trim($value))->filter()->unique();
        // Les autres codes (QR, interne) ne sont pas affichés : on les garde.
        $others = $product ? $product->codes()->where('code_type', '!=', 'barcode')->get(['code_type', 'value', 'is_primary'])->map->only(['code_type', 'value', 'is_primary']) : collect();
        $request->merge([
            'codes' => $barcodes->map(fn ($value) => ['code_type' => 'barcode', 'value' => $value])->concat($others)->values()->all(),
            'links' => array_values((array) $request->input('links', [])),
            'is_controlled' => $request->boolean('is_controlled'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return $request->validate($this->catalog->rules($organization, $product), $this->catalog->messages());
    }

    /** Chaque personne a un seul fichier en attente : le nouveau remplace l'ancien. */
    private function fileKey(Request $request): string
    {
        return $request->user()->id.'.xlsx';
    }

    /** Le fichier qui attend la confirmation. */
    private function waitingFile(Request $request): ?string
    {
        $file = 'imports-produits/'.$this->fileKey($request);

        return $request->session()->has('product_import') && Storage::disk('local')->exists($file) ? Storage::disk('local')->path($file) : null;
    }

    /** Efface le fichier en attente. */
    private function forget(Request $request): void
    {
        Storage::disk('local')->delete('imports-produits/'.$this->fileKey($request));
        $request->session()->forget('product_import');
    }
}
