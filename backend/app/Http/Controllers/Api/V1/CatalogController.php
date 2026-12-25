<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesCatalogAccess;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\CatalogReference;
use App\Models\Kit;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StandardList;
use App\Models\StandardListVersion;
use App\Models\Supplier;
use App\Services\AccountCountryService;
use App\Services\AuditService;
use App\Services\BatchGuardService;
use App\Services\CareLevelHierarchyService;
use App\Services\ModuleActivationService;
use App\Services\ProductCatalogService;
use App\Services\StockOriginService;
use App\Services\UserScopeService;
use App\Support\FormFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Le catalogue : références, fournisseurs, produits, lots, kits et listes. */
class CatalogController extends Controller
{
    use HandlesCatalogAccess;
    private const TYPES = [
        'category',
        'therapeutic_family',
        'unit',
        'dosage_form',
        'dosage',
        'administration_route',
        'pathology',
        'target_population',
        'protocol',
        'activity_type',
        'care_level',
    ];

    public function __construct(
        private AuditService $audit,
        private UserScopeService $scopes,
        private ModuleActivationService $modules,
    ) {
    }

    /**
     * Montre les références, avec la recherche et les archives.
     *
     * Adresse : GET /organizations/{organization}/catalog/references.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit « catalog.view
     *   »).
     * Téléphone : page « Catalogue » et les choix des formulaires.
     * Site : page « Catalogue ».
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé.
     */
    public function references(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        $query = $request->string('status')->toString() === 'archived'
            ? CatalogReference::onlyTrashed()->where('organization_id', $organization->id)
            : CatalogReference::where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $organization->id));

        return response()->json($query
            ->when($request->string('type')->toString(), fn ($q, $type) => $q->where('reference_type', $type))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereContains(['name', 'code'], $s))
            ->orderBy('reference_type')->orderBy('name')->paginate(50));
    }

    /**
     * AM-111 — Arbre Niveau → Catégorie → Programme des niveaux de soins.
     *
     * Adresse : GET /organizations/{organization}/catalog/references/care-level-tree.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit « catalog.view »
     *   ou « standard_lists.view »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : les choix des niveaux de soins.
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé.
     */
    public function careLevelTree(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        return response()->json([
            'levels' => CareLevelHierarchyService::DEPTH_LABELS,
            'tree' => app(CareLevelHierarchyService::class)->tree($organization),
        ]);
    }

    /**
     * Crée une référence, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/references.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : page « Catalogue », les référentiels, ajouter.
     * Site : page « Catalogue », les références, créer.
     * Change : la référence est créée. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Le code en double
     *   est refusé.
     */
    public function storeReference(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $data = $this->referenceData($request, $organization);
        $model = $organization->catalogReferences()->create($data);

        return $this->created($request, 'reference.created', $model, 'reference');
    }

    /**
     * Modifie la référence.
     *
     * Adresse : PUT /organizations/{organization}/catalog/references/{reference}.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : page « Catalogue », les référentiels, modifier.
     * Site : page « Catalogue », les références, bouton « Modifier ».
     * Change : la fiche : la référence. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function updateReference(
        Request $request,
        Organization $organization,
        CatalogReference $reference,
    ): JsonResponse {
        $this->owned($request, $organization, $reference);
        $old = $reference->toArray();
        $reference->update($this->referenceData($request, $organization, $reference));
        $this->audit->record($request, 'reference.updated', $reference, $old, $reference->fresh()->toArray());

        return response()->json(['reference' => $reference]);
    }

    /**
     * Range la référence aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/references/{reference}.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : page « Catalogue », les référentiels, archiver.
     * Site : page « Catalogue », les références, bouton « Archiver ».
     * Change : la référence est rangée aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function archiveReference(
        Request $request,
        Organization $organization,
        CatalogReference $reference,
    ): JsonResponse {
        $this->owned($request, $organization, $reference);

        return $this->archive($request, $organization, $reference, 'reference.archived');
    }

    /**
     * Ressort la référence des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/references/archived/{reference}/restore.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : page « Catalogue », les référentiels, bouton « Restaurer ».
     * Site : page « Catalogue », les références, bouton « Restaurer ».
     * Change : la référence revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function restoreReference(Request $request, Organization $organization, string $reference): JsonResponse
    {
        return $this->restore(
            $request,
            $organization,
            CatalogReference::onlyTrashed()->findOrFail($reference),
            'reference.restored',
            'reference',
        );
    }

    /**
     * Montre les fournisseurs.
     *
     * Adresse : GET /organizations/{organization}/catalog/suppliers.
     * Qui : Admin FOSA et Agent FOSA (droit « catalog.view »).
     * Téléphone : choix du fournisseur dans « Lots ».
     * Site : page « Catalogue », les fournisseurs.
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé.
     */
    public function suppliers(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        return response()->json(
            $organization->suppliers()
                ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereContains(['name', 'code'], $s))
                ->orderBy('name')
                ->paginate(30),
        );
    }

    /**
     * Crée un fournisseur, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/suppliers.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les fournisseurs, créer.
     * Change : le fournisseur est créé. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Le code en double
     *   est refusé.
     */
    public function storeSupplier(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $model = $organization->suppliers()->create($this->supplierData($request, $organization));

        return $this->created($request, 'supplier.created', $model, 'supplier');
    }

    /**
     * Modifie le fournisseur.
     *
     * Adresse : PUT /organizations/{organization}/catalog/suppliers/{supplier}.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les fournisseurs, bouton « Modifier ».
     * Change : la fiche : le fournisseur. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function updateSupplier(Request $request, Organization $organization, Supplier $supplier): JsonResponse
    {
        $this->owned($request, $organization, $supplier);
        $supplier->update($this->supplierData($request, $organization, $supplier));
        $this->audit->record($request, 'supplier.updated', $supplier);

        return response()->json(['supplier' => $supplier]);
    }

    /**
     * Range le fournisseur aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/suppliers/{supplier}.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les fournisseurs, bouton « Archiver ».
     * Change : le fournisseur est rangé aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function archiveSupplier(Request $request, Organization $organization, Supplier $supplier): JsonResponse
    {
        return $this->archive($request, $organization, $supplier, 'supplier.archived');
    }

    /**
     * Ressort le fournisseur des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/suppliers/archived/{supplier}/restore.
     * Qui : aucun rôle aujourd’hui (droit « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les fournisseurs, bouton « Restaurer ».
     * Change : le fournisseur revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function restoreSupplier(Request $request, Organization $organization, string $supplier): JsonResponse
    {
        return $this->restore(
            $request,
            $organization,
            Supplier::onlyTrashed()->findOrFail($supplier),
            'supplier.restored',
            'supplier',
        );
    }

    /**
     * Montre les produits, avec la recherche et les archives.
     *
     * Adresse : GET /organizations/{organization}/catalog/products.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit « catalog.view
     *   »).
     * Téléphone : page « Catalogue » et les choix des formulaires.
     * Site : page « Produits ».
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Au plus 30
     *   produits à la fois.
     */
    public function products(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        $query = $request->string('status')->toString() === 'archived'
            ? Product::onlyTrashed()->where('organization_id', $organization->id)
            : $organization->products();

        return response()->json($query->with([
            'category',
            'therapeuticFamily',
            'baseUnit',
            'dosageForm',
            'administrationRoute',
            'codes',
            'standardLinks.careLevel:id,name',
            'standardLinks.targetPopulation:id,name',
            'standardLinks.pathology:id,name',
        ])
            ->tap(fn ($q) => app(ProductCatalogService::class)->matching($q, $request->string('search')->toString()))
            ->when($request->string('type')->toString(), fn ($q, $type) => $q->where('product_type', $type))
            ->when($request->string('status')->toString() === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->string('status')->toString() === 'active', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(30));
    }

    /**
     * Crée un produit, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/products.
     * Qui : Coordination (droit « products.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les produits, ajouter.
     * Site : page « Produits », créer.
     * Change : le produit est créé. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Le code en double
     *   est refusé.
     */
    public function storeProduct(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $catalog = app(ProductCatalogService::class);
        $product = $catalog->save(
            $organization,
            $request->validate($catalog->rules($organization), $catalog->messages()),
        );
        $this->audit->record($request, 'product.created', $product, [], $product->toArray());

        return response()->json(['product' => $product], 201);
    }

    /**
     * Modifie le produit.
     *
     * Adresse : PUT /organizations/{organization}/catalog/products/{product}.
     * Qui : Coordination (droit « products.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les produits, modifier.
     * Site : page « Produits », bouton « Modifier ».
     * Change : la fiche : le produit. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function updateProduct(Request $request, Organization $organization, Product $product): JsonResponse
    {
        $this->owned($request, $organization, $product);
        $catalog = app(ProductCatalogService::class);
        $data = $request->validate($catalog->rules($organization, $product), $catalog->messages());
        // On garde la situation d'avant pour le journal.
        $old = $product->load(['codes', 'standardLinks'])->toArray();
        $product = $catalog->save($organization, $data, $product);
        $this->audit->record($request, 'product.updated', $product, $old, $product->toArray());

        return response()->json(['product' => $product]);
    }

    /**
     * Range le produit aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/products/{product}.
     * Qui : Coordination (droit « products.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les produits, archiver.
     * Site : page « Produits », bouton « Archiver ».
     * Change : le produit est rangé aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function archiveProduct(Request $request, Organization $organization, Product $product): JsonResponse
    {
        return $this->archive($request, $organization, $product, 'product.archived');
    }

    /**
     * Ressort le produit des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/products/archived/{product}/restore.
     * Qui : Coordination (droit « products.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les produits, bouton « Restaurer ».
     * Site : page « Produits », bouton « Restaurer ».
     * Change : le produit revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function restoreProduct(Request $request, Organization $organization, string $product): JsonResponse
    {
        return $this->restore(
            $request,
            $organization,
            Product::onlyTrashed()->findOrFail($product),
            'product.restored',
            'product',
        );
    }

    /**
     * Crée un lot, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/batches.
     * Qui : Admin FOSA (droit « batches.manage »).
     * Téléphone : page « Lots », ajouter.
     * Site : page « Catalogue », les lots, créer.
     * Change : le lot est créé. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’origine
     *   (ONG/Bailleur) est obligatoire. Un numéro de lot en double est refusé.
     */
    public function storeBatch(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $data = $this->batchData($request, $organization);
        $model = $organization->batches()->create($data);

        return $this->created($request, 'batch.created', $model, 'batch');
    }

    /**
     * Montre les lots.
     *
     * Adresse : GET /organizations/{organization}/catalog/batches.
     * Qui : Admin FOSA et Agent FOSA (droit « catalog.view »).
     * Téléphone : page « Lots ».
     * Site : page « Catalogue », les lots.
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé.
     */
    public function batches(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        $query = $request->string('status')->toString() === 'archived'
            ? Batch::onlyTrashed()->where('organization_id', $organization->id)
            : $organization->batches();

        return response()->json($query->with(['product:id,code,name', 'supplier:id,code,name'])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q
                ->where(fn ($nested) => $nested->whereContains(['batch_number'], $s)
                    ->orWhereHas('product', fn ($p) => $p->whereContains(['name'], $s))))
            ->when(
                in_array(
                    $request->string('status')->toString(),
                    ['available', 'quarantine', 'expired', 'destroyed'],
                    true,
                ),
                fn ($q) => $q->where('status', $request->string('status')->toString()),
            )
            ->orderBy('expires_on')->paginate(30));
    }

    /**
     * Les origines (ONG/Bailleur) à proposer pour un lot.
     *
     * Adresse : GET /organizations/{organization}/catalog/batch-origins.
     * Qui : Admin FOSA et Agent FOSA (droit « catalog.view »).
     * Téléphone : formulaire « Ajouter un lot », choix ONG/Bailleur.
     * Site : même formulaire.
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Seulement les
     *   ONG/Bailleurs de ses projets.
     */
    public function batchOrigins(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $origins = app(StockOriginService::class);

        return response()->json($origins->asChoice($origins->forUser($request->user(), $organization)));
    }

    /**
     * Modifie le lot.
     *
     * Adresse : PUT /organizations/{organization}/catalog/batches/{batch}.
     * Qui : Admin FOSA (droit « batches.manage »).
     * Téléphone : page « Lots », modifier.
     * Site : page « Catalogue », les lots, bouton « Modifier ».
     * Change : la fiche : le lot. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». Un lot utilisé par une autre FOSA ne se touche pas.
     */
    public function updateBatch(Request $request, Organization $organization, Batch $batch): JsonResponse
    {
        $this->ownBatch($request, $organization, $batch);
        $old = $batch->toArray();
        $batch->update($this->batchData($request, $organization, $batch));
        $this->audit->record($request, 'batch.updated', $batch, $old, $batch->fresh()->toArray());

        return response()->json(['batch' => $batch->load(['product', 'supplier'])]);
    }

    /**
     * Range le lot aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/batches/{batch}.
     * Qui : Admin FOSA (droit « batches.manage »).
     * Téléphone : page « Lots », archiver.
     * Site : page « Catalogue », les lots, bouton « Archiver ».
     * Change : le lot est rangé aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». Un lot utilisé par une autre FOSA ne se touche pas. Un lot qui
     *   a encore des boîtes ne s’archive pas.
     */
    public function archiveBatch(Request $request, Organization $organization, Batch $batch): JsonResponse
    {
        $this->ownBatch($request, $organization, $batch);
        app(BatchGuardService::class)->checkEmpty($batch);

        return $this->archive($request, $organization, $batch, 'batch.archived', false);
    }

    /**
     * Ressort le lot des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/batches/archived/{batch}/restore.
     * Qui : Admin FOSA (droit « batches.manage »).
     * Téléphone : page « Lots », bouton « Restaurer ».
     * Site : page « Catalogue », les lots, bouton « Restaurer ».
     * Change : le lot revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». Un lot utilisé par une autre FOSA ne se touche pas.
     */
    public function restoreBatch(Request $request, Organization $organization, string $batch): JsonResponse
    {
        $model = Batch::onlyTrashed()->findOrFail($batch);
        $this->ownBatch($request, $organization, $model);

        return $this->restore($request, $organization, $model, 'batch.restored', 'batch', false);
    }

    /**
     * Crée un kit, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/kits.
     * Qui : aucun rôle par cette porte aujourd’hui : la Coordination gère les kits sur le site (droit «
     *   kits.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les kits, créer.
     * Change : le kit est créé. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Le code en double
     *   est refusé.
     */
    public function storeKit(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $data = $this->kitData($request, $organization);
        $items = $data['items'];
        unset($data['items']);
        $kit = $organization->kits()->create($data);
        $kit->products()
            ->sync(collect($items)->mapWithKeys(fn ($i) => [$i['product_id'] => ['quantity' => $i['quantity']]]));

        return $this->created($request, 'kit.created', $kit->load('products'), 'kit');
    }

    /**
     * Modifie le kit.
     *
     * Adresse : PUT /organizations/{organization}/catalog/kits/{kit}.
     * Qui : aucun rôle par cette porte aujourd’hui : la Coordination gère les kits sur le site (droit «
     *   kits.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les kits, bouton « Modifier ».
     * Change : la fiche : le kit. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function updateKit(Request $request, Organization $organization, Kit $kit): JsonResponse
    {
        $this->owned($request, $organization, $kit);
        $data = $request->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('kits')->where('organization_id', $organization->id)->ignore($kit->id),
            ],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.quantity' => FormFields::number(),
        ]);
        $items = $data['items'];
        unset($data['items']);
        abort_unless(
            $organization->products()
                ->whereIn('id', collect($items)->pluck('product_id'))
                ->count() === collect($items)
                ->pluck('product_id')
                ->unique()
                ->count(),
            422,
        );
        $kit->update($data);
        $kit->products()
            ->sync(collect($items)->mapWithKeys(fn ($i) => [$i['product_id'] => ['quantity' => $i['quantity']]]));
        $this->audit->record($request, 'kit.updated', $kit);

        return response()->json(['kit' => $kit->load('products')]);
    }

    /**
     * Range le kit aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/kits/{kit}.
     * Qui : aucun rôle par cette porte aujourd’hui : la Coordination gère les kits sur le site (droit «
     *   kits.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les kits, bouton « Archiver ».
     * Change : le kit est rangé aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function archiveKit(Request $request, Organization $organization, Kit $kit): JsonResponse
    {
        return $this->archive($request, $organization, $kit, 'kit.archived');
    }

    /**
     * Ressort le kit des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/kits/archived/{kit}/restore.
     * Qui : aucun rôle par cette porte aujourd’hui : la Coordination gère les kits sur le site (droit «
     *   kits.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les kits, bouton « Restaurer ».
     * Change : le kit revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function restoreKit(Request $request, Organization $organization, string $kit): JsonResponse
    {
        return $this->restore($request, $organization, Kit::onlyTrashed()->findOrFail($kit), 'kit.restored', 'kit');
    }

    /**
     * Montre les listes de produits.
     *
     * Adresse : GET /organizations/{organization}/catalog/lists.
     * Qui : Coordination (lecture seule comprise), Admin Projet, Admin FOSA et Agent FOSA (droit « catalog.view
     *   »).
     * Téléphone : page « Catalogue », les listes.
     * Site : page « Catalogue », les listes.
     * Change : rien, on lit seulement.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Chacun ne voit que
     *   les listes de ses projets.
     */
    public function lists(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);

        $query = $request->string('status')->toString() === 'archived'
            ? StandardList::onlyTrashed()->where('organization_id', $organization->id)
            : $organization->standardLists();

        if (! $this->scopes->isPlatform($request->user())) {
            $projectIds = $this->scopes->projects($request->user())->pluck('projects.id');
            $query->where('scope_type', 'project')->whereIn('scope_id', $projectIds);
        }

        return response()->json($query->with(['versions.products:id,code,name', 'latestVersion'])
            ->when(
                $request->string('search')->toString(),
                fn ($q, $search) => $q->whereContains(['name', 'code'], $search),
            )
            ->orderBy('name')->paginate(30));
    }

    /**
     * Crée une liste, après avoir vérifié les informations.
     *
     * Adresse : POST /organizations/{organization}/catalog/lists.
     * Qui : Coordination (droit « standard_lists.manage » ou « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les listes, créer.
     * Change : la liste est créée. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. Le code en double
     *   est refusé. La liste doit être celle d’un de ses projets.
     */
    public function storeList(Request $request, Organization $organization): JsonResponse
    {
        $this->access($request, $organization);
        $data = $this->listData($request, $organization);
        // On ne crée une liste que pour un de ses projets.
        abort_unless(
            $this->scopes->ownsStandardList($request->user(), $data['scope_type'], $data['scope_id']),
            403,
            'Vous ne pouvez pas créer de liste standard pour ce périmètre.',
        );
        $items = $data['items'] ?? [];
        unset($data['items']);
        $list = $organization->standardLists()->create($data);
        $version = $list->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $this->syncListItems($version, $items, $organization);
        $this->audit->record($request, 'standard_list.created', $list, [], $list->toArray());

        return response()->json(['list' => $list->load('versions.products')], 201);
    }

    /**
     * Modifie la liste.
     *
     * Adresse : PUT /organizations/{organization}/catalog/lists/{standardList}.
     * Qui : Coordination (droit « standard_lists.manage » ou « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », les listes, bouton « Modifier ».
     * Change : la fiche : la liste. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». La liste doit être celle d’un de ses projets.
     */
    public function updateList(Request $request, Organization $organization, StandardList $standardList): JsonResponse
    {
        $this->owned($request, $organization, $standardList);
        $data = $request->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('standard_lists')->where('organization_id', $organization->id)->ignore($standardList->id),
            ],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'allow_outside_list' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $standardList->update($data);
        $this->audit->record($request, 'standard_list.updated', $standardList);

        return response()->json(['list' => $standardList->load('versions.products')]);
    }

    /**
     * Range la liste aux archives. Rien n’est effacé.
     *
     * Adresse : DELETE /organizations/{organization}/catalog/lists/{standardList}.
     * Qui : Coordination (droit « standard_lists.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les listes, archiver.
     * Site : page « Catalogue », les listes, bouton « Archiver ».
     * Change : la liste est rangée aux archives. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». La liste doit être celle d’un de ses projets.
     */
    public function archiveList(Request $request, Organization $organization, StandardList $standardList): JsonResponse
    {
        return $this->archive($request, $organization, $standardList, 'standard_list.archived');
    }

    /**
     * Ressort la liste des archives.
     *
     * Adresse : POST /organizations/{organization}/catalog/lists/archived/{standardList}/restore.
     * Qui : Coordination (droit « standard_lists.manage » ou « catalog.manage »).
     * Téléphone : page « Catalogue », les listes, bouton « Restaurer ».
     * Site : page « Catalogue », les listes, bouton « Restaurer ».
     * Change : la liste revient. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». La liste doit être celle d’un de ses projets.
     */
    public function restoreList(Request $request, Organization $organization, string $standardList): JsonResponse
    {
        return $this->restore(
            $request,
            $organization,
            StandardList::onlyTrashed()->findOrFail($standardList),
            'standard_list.restored',
            'list',
        );
    }

    /**
     * Prépare une nouvelle version de la liste. L’ancienne reste gardée.
     *
     * Adresse : POST /organizations/{organization}/catalog/lists/{standardList}/versions.
     * Qui : Coordination (droit « standard_lists.manage » ou « catalog.manage »).
     * Téléphone : aucun bouton aujourd’hui.
     * Site : page « Catalogue », bouton « Nouvelle version ».
     * Change : une nouvelle version en brouillon. L’ancienne reste gardée. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ».
     */
    public function newListVersion(
        Request $request,
        Organization $organization,
        StandardList $standardList,
    ): JsonResponse {
        $this->owned($request, $organization, $standardList);
        $data = $request->validate([
            'change_notes' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.minimum_quantity' => FormFields::number('nullable', zero: true),
            'items.*.maximum_quantity' => ['nullable', 'numeric', 'gte:items.*.minimum_quantity'],
        ]);
        $number = ((int) $standardList->versions()->max('version_number')) + 1;
        $version = $standardList->versions()->create([
            'version_number' => $number,
            'status' => 'draft',
            'change_notes' => $data['change_notes'] ?? null,
        ]);
        $this->syncListItems($version, $data['items'], $organization);
        $this->audit->record($request, 'standard_list.version_created', $version);

        return response()->json(['version' => $version->load('products')], 201);
    }

    /**
     * Met une version de la liste en service.
     *
     * Adresse : POST /organizations/{organization}/catalog/lists/{standardList}/versions/{version}/publish.
     * Qui : aucun rôle aujourd’hui (droit « catalog.publish »).
     * Téléphone : page « Catalogue », publier une liste hors projet (personne n’a ce droit aujourd’hui).
     * Site : page « Catalogue », bouton « Publier ».
     * Change : le brouillon devient la version en service. C’est noté au journal.
     * Protection : l’organisation doit être à la personne et le module « Référentiels » allumé. L’élément d’une
     *   autre organisation répond « introuvable ». Une liste vide est refusée. La liste d’un projet se publie avec
     *   ProjectStandardListController.
     */
    public function publishListVersion(
        Request $request,
        Organization $organization,
        StandardList $standardList,
        StandardListVersion $version,
    ): JsonResponse {
        $this->owned($request, $organization, $standardList);
        abort_unless($version->standard_list_id === $standardList->id, 404);
        abort_unless($version->status === 'draft', 422, 'Seule une version brouillon peut être publiée.');
        abort_unless($version->products()->exists(), 422, 'La liste doit contenir au moins un produit.');
        $data = $request->validate([
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        $standardList->versions()->where('status', 'published')->update(['status' => 'superseded']);
        $version->update([
            ...$data,
            'status' => 'published',
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);
        $this->audit->record(
            $request,
            'standard_list.published',
            $version,
            [],
            ['version_number' => $version->version_number],
        );

        return response()->json(['version' => $version->load('products')]);
    }

    /** Vérifie les informations d’une référence. */
    private function referenceData(Request $r, Organization $o, ?CatalogReference $m = null): array
    {
        $data = $r->validate([
            'reference_type' => ['required', Rule::in(self::TYPES)],
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('catalog_references')
                    ->where(fn ($q) => $q->where('organization_id', $o->id)->where('reference_type', $r->input('reference_type')))
                    ->ignore($m?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'metadata' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'parent_id' => ['nullable', 'uuid'],
        ]);
        unset($data['parent_id']);

        return app(CareLevelHierarchyService::class)->apply($data, $r->input('parent_id'));
    }

    /** Vérifie les informations d’un fournisseur. */
    private function supplierData(Request $r, Organization $o, ?Supplier $m = null): array
    {
        $r->merge(['phone' => FormFields::tidyPhone(
            $r->input('phone'),
            $r->input('country_code') ?: app(AccountCountryService::class)->forOrganization($o),
            $m?->phone,
        )]);
        $d = $r->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('suppliers')->where('organization_id', $o->id)->ignore($m?->id),
            ],
            'name' => ['required', 'string', 'max:190'],
            'supplier_type' => ['required', Rule::in(['supplier', 'partner', 'manufacturer', 'donor'])],
            'email' => FormFields::email($m?->email),
            'phone' => FormFields::phone($m?->phone),
            'address' => ['nullable', 'string', 'max:1000'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (isset($d['country_code'])) {
            $d['country_code'] = strtoupper($d['country_code']);
        }

        return $d;
    }

    /** Vérifie les informations d’un kit. */
    private function kitData(Request $r, Organization $o): array
    {
        $d = $r->validate([
            'code' => ['required', 'alpha_dash', 'max:60', Rule::unique('kits')->where('organization_id', $o->id)],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.quantity' => FormFields::number(),
        ]);
        abort_unless(
            $o->products()
                ->whereIn('id', collect($d['items'])->pluck('product_id'))
                ->count() === collect($d['items'])
                ->pluck('product_id')
                ->unique()
                ->count(),
            422,
        );

        return $d;
    }

    /** Vérifie les informations d’une liste. */
    private function listData(Request $r, Organization $o): array
    {
        $d = $r->validate([
            'code' => [
                'required',
                'alpha_dash',
                'max:60',
                Rule::unique('standard_lists')->where('organization_id', $o->id),
            ],
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'scope_type' => [
                'required',
                Rule::in([
                    'organization',
                    'project',
                    'program',
                    'donor',
                    'facility',
                    'care_level',
                    'activity',
                    'pathology',
                    'population',
                ]),
            ],
            'scope_id' => ['required', 'uuid'],
            'allow_outside_list' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required', 'uuid', 'exists:products,id'],
            'items.*.minimum_quantity' => FormFields::number('nullable', zero: true),
            'items.*.maximum_quantity' => FormFields::number('nullable', zero: true),
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->listScope($o, $d['scope_type'], $d['scope_id']);

        return $d;
    }

    /** Vérifie que la liste est rangée à un endroit de cette organisation. */
    private function listScope(Organization $o, string $type, string $id): void
    {
        $ok = match ($type) {
            'organization' => $o->id === $id,'project' => $o->projects()
                ->whereKey($id)
                ->exists(),'program' => $o
                ->programs()
                ->whereKey($id)
                ->exists(),'donor' => $o
                ->donors()
                ->whereKey($id)
                ->exists(),'facility' => $o
                ->healthFacilities()
                ->whereKey($id)
                ->exists(),'care_level' => CatalogReference::whereKey($id)
                ->where('reference_type', 'care_level')
                ->exists(),'activity' => CatalogReference::whereKey($id)
                ->where('reference_type', 'activity_type')
                ->exists(),'pathology' => CatalogReference::whereKey($id)
                ->where('reference_type', 'pathology')
                ->exists(),'population' => CatalogReference::whereKey($id)
                ->where('reference_type', 'target_population')
                ->exists(),
        };
        abort_unless($ok, 422, 'Périmètre de liste invalide.');
    }

    /** Remplace les produits de la liste par ceux qui sont choisis. */
    private function syncListItems(StandardListVersion $v, array $items, Organization $o): void
    {
        $ids = collect($items)->pluck('product_id')->unique();
        abort_unless($o->products()->whereIn('id', $ids)->count() === $ids->count(), 422);
        $v->products()->sync(collect($items)->mapWithKeys(fn ($i) => [$i['product_id'] => [
            'minimum_quantity' => $i['minimum_quantity'] ?? null,
            'maximum_quantity' => $i['maximum_quantity'] ?? null,
            'notes' => $i['notes'] ?? null,
        ]]));
    }

    /** Note la création au journal, puis répond. */
    private function created(Request $r, string $event, Model $m, string $key): JsonResponse
    {
        $this->audit->record($r, $event, $m, [], $m->toArray());

        return response()->json([$key => $m], 201);
    }

    /** Range l’élément aux archives. Rien n’est effacé. */
    private function archive(
        Request $r,
        Organization $o,
        Model $m,
        string $event,
        bool $deactivate = true,
    ): JsonResponse {
        $this->owned($r, $o, $m);
        if ($deactivate && in_array('is_active', $m->getFillable())) {
            $m->update(['is_active' => false]);
        }
        $m->delete();
        $this->audit->record($r, $event, $m);

        return response()->json(status: 204);
    }

    /** Ressort l’élément des archives. */
    private function restore(
        Request $r,
        Organization $o,
        Model $m,
        string $event,
        string $key,
        bool $activate = true,
    ): JsonResponse {
        $this->owned($r, $o, $m);
        $m->restore();
        if ($activate && in_array('is_active', $m->getFillable())) {
            $m->update(['is_active' => true]);
        }
        $this->audit->record($r, $event, $m);

        return response()->json([$key => $m]);
    }
}
