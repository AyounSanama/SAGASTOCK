<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Concerns\ReadsStandardListContext;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Product;
use App\Models\ProductStandardMapping;
use App\Models\StandardList;
use App\Services\AuditService;
use App\Services\GovernanceService;
use App\Services\StandardListGenerationService;
use App\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** La Liste Standard d'un projet : créer, corriger, publier. */
class ProjectStandardListController extends Controller {
 use ReadsStandardListContext;
 public function __construct(private UserScopeService $scopes,private StandardListGenerationService $generator,private AuditService $audit,private GovernanceService $governance) {}
 /** Montre la Liste Standard du projet. */
 public function show(Request $request,Project $project): JsonResponse {
  Gate::authorize('viewStandardList',$project);
  if($this->governance->isSiteRole($request->user())) return $this->publishedOnly($project);
  $list=StandardList::where('scope_type','project')->where('scope_id',$project->id)->with(['versions'=>fn($q)=>$q->with(['products.baseUnit','products.dosageForm','products.category'])->latest('version_number')])->first();
  $published=$list?->versions->firstWhere('status','published');
  return response()->json(['project'=>$project->load('mission.country'),'list'=>$list,'options'=>$this->generator->options($project->organization),'project_context'=>$this->generator->withProjectDefaults($project,[]),'needs_regeneration'=>$this->generator->needsRegeneration($project,$published)]);
 }
 /** Fabrique la liste avec les produits reliés aux choix du projet. */
 public function generate(Request $request,Project $project): JsonResponse {
  $this->manage($request,$project); $context=$this->standardListContext($request,$project);
  return response()->json(['products'=>$this->generator->generate($project,$context),'context'=>$context]);
 }
 /** Enregistre les corrections faites à la main. */
 public function save(Request $request,Project $project): JsonResponse {
  $this->manage($request,$project); $context=$this->standardListContext($request,$project);
  $data=$request->validate(['code'=>['required','alpha_dash','max:60'],'name'=>['required','string','max:190'],'description'=>['nullable','string','max:3000'],'product_ids'=>['required','array','min:1'],'product_ids.*'=>['uuid','distinct']]);
  abort_unless($project->organization->products()->whereIn('id',$data['product_ids'])->count()===count($data['product_ids']),422,'Un produit ne dépend pas de cette organisation.');
  $list=DB::transaction(function() use($project,$data,$context){
   $list=StandardList::firstOrCreate(['organization_id'=>$project->organization_id,'scope_type'=>'project','scope_id'=>$project->id],['code'=>$data['code'],'name'=>$data['name'],'description'=>$data['description']??null,'is_active'=>true]);
   $list->update(['code'=>$data['code'],'name'=>$data['name'],'description'=>$data['description']??null,'is_active'=>true]);
   $version=$list->versions()->create([...$context,'configuration'=>$this->generator->snapshot($project),'version_number'=>((int)$list->versions()->max('version_number'))+1,'status'=>'draft']);
   $version->products()->sync($data['product_ids']); return $list->load('versions.products');
  });
  $this->audit->record($request,'project_standard_list.saved',$list,[],['project_id'=>$project->id]);
  return response()->json(['list'=>$list],201);
 }
 /** Met la liste en service. */
 public function publish(Request $request,Project $project,StandardList $list): JsonResponse {
  $this->manage($request,$project); abort_unless($list->scope_type==='project'&&$list->scope_id===$project->id,404);
  $version=$list->versions()->where('status','draft')->latest('version_number')->firstOrFail(); abort_unless($version->products()->exists(),422);
  DB::transaction(function() use($list,$version,$request){$list->versions()->where('status','published')->update(['status'=>'superseded']);$version->update(['status'=>'published','published_by'=>$request->user()->id,'published_at'=>now()]);});
  $this->audit->record($request,'project_standard_list.published',$version); return response()->json(['list'=>$list->fresh('versions.products')]);
 }
 /** Relie un produit à un niveau, une population et une pathologie. */
 public function mapProduct(Request $request,Project $project,Product $product):JsonResponse {
  $this->manage($request,$project); abort_unless($product->organization_id===$project->organization_id,404);
  $data=$request->validate(['mappings'=>['required','array','min:1'],'mappings.*.care_level_id'=>['required','uuid'],'mappings.*.target_population_id'=>['nullable','uuid'],'mappings.*.pathology_id'=>['nullable','uuid'],'mappings.*.laboratory_exam_id'=>['nullable','uuid'],'mappings.*.facility_category_id'=>['nullable','uuid']]);
  foreach($data['mappings'] as $mapping){foreach(['care_level_id'=>'care_level','target_population_id'=>'target_population','pathology_id'=>'pathology','laboratory_exam_id'=>'laboratory_exam','facility_category_id'=>'facility_category'] as $field=>$type){if(!empty($mapping[$field]))$this->assertStandardReferences($project,[$mapping[$field]],$type);}}
  // On photographie les liens AVANT de les remplacer, pour savoir ce qui a changé.
  $links=fn()=>ProductStandardMapping::where('organization_id',$project->organization_id)->where('product_id',$product->id)->get(['care_level_id','target_population_id','pathology_id','laboratory_exam_id','facility_category_id'])->toArray();
  $old=$links();
  DB::transaction(function()use($project,$product,$data){ProductStandardMapping::where('organization_id',$project->organization_id)->where('product_id',$product->id)->delete();foreach($data['mappings'] as $mapping)ProductStandardMapping::create(['organization_id'=>$project->organization_id,'product_id'=>$product->id,...$mapping]);});
  // On écrit dans le journal : qui, quel produit, depuis quel projet, avant et après.
  $this->audit->record($request,'product_mappings.updated',$product,['mappings'=>$old],['project_id'=>$project->id,'mappings'=>$links()]);
  return response()->json(['mappings'=>ProductStandardMapping::where('product_id',$product->id)->get()]);
 }
 /** Pour une FOSA : le nom du projet et la liste publiée. Ni brouillon, ni réglages. */
 private function publishedOnly(Project $project): JsonResponse {
  $list=StandardList::where('scope_type','project')->where('scope_id',$project->id)->where('is_active',true)
   ->whereHas('versions',fn($q)=>$q->where('status','published'))
   ->with(['versions'=>fn($q)=>$q->where('status','published')->with(['products.baseUnit','products.dosageForm','products.category'])->latest('version_number')])->first();
  return response()->json(['project'=>$project->only(['id','code','name']),'list'=>$list]);
 }
 /** Vérifie que la personne peut modifier la liste de ce projet. */
 private function manage(Request $request,Project $project): void { Gate::authorize('configure',$project); }
}
