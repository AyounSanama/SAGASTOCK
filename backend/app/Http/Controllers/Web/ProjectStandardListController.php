<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Concerns\ReadsStandardListContext; use App\Http\Controllers\Controller; use App\Models\Project; use App\Models\StandardList; use App\Services\GovernanceService; use App\Services\StandardListGenerationService; use App\Services\UserScopeService; use Illuminate\Http\RedirectResponse; use Illuminate\Http\Request; use Illuminate\Support\Facades\DB; use Illuminate\View\View;
use Illuminate\Support\Facades\Gate;
/** La Liste Standard d'un projet : créer, corriger, publier. */
class ProjectStandardListController extends Controller {
 use ReadsStandardListContext;
 public function __construct(private UserScopeService $scopes,private StandardListGenerationService $generator,private GovernanceService $governance,private \App\Services\AuditService $audit){}
 /** Ouvre la liste du projet. S'il y a plusieurs projets, on choisit d'abord. */
 public function home(Request $r):View|RedirectResponse{
  // La FOSA et l'Agent lisent la liste en vigueur de leur projet.
  if($this->governance->isSiteRole($r->user())) return $this->siteHome($r);
  // Les autres rôles gardent leur page du catalogue.
  if(!in_array($this->governance->roleCode($r->user()),[GovernanceService::COORDINATION_ADMIN,GovernanceService::PROJECT_ADMIN],true)) return app(CatalogController::class)->home($r,'lists');
  $projects=$this->scopes->projects($r->user())->withCount('healthFacilities')->orderBy('name')->get();
  if($projects->count()===1) return redirect()->route('projects.standard-list.show',$projects->first());
  $lists=StandardList::where('scope_type','project')->whereIn('scope_id',$projects->pluck('id'))->with(['versions'=>fn($q)=>$q->withCount('products')->latest('version_number')])->get()->keyBy('scope_id');
  // Une ligne par projet. Ceux qui demandent une action passent en premier.
  $rows=$projects->map(fn(Project $project)=>$this->row($project,$lists->get($project->id),$this->generator->stateOf($project,$lists->get($project->id)),$r->user()->can('configure',$project)))
   ->sortBy(fn(array $row)=>array_search($row['group'],['todo','none','current'],true))->values();
  return view('projects.standard-lists',['rows'=>$rows,'readOnly'=>false]);
 }
 /** Ouvre la liste du projet de la FOSA. S'il y a plusieurs projets, on choisit d'abord. */
 private function siteHome(Request $r):View|RedirectResponse{
  $siteIds=$this->scopes->siteIds($r->user());
  $projects=Project::whereHas('healthFacilities.sites',fn($q)=>$q->whereIn('sites.id',$siteIds))->orderBy('name')->get();
  if($projects->count()===1) return redirect()->route('projects.standard-list.show',$projects->first());
  // La FOSA ne voit jamais un brouillon : seulement ce qui est publié.
  $lists=StandardList::where('scope_type','project')->where('is_active',true)->whereIn('scope_id',$projects->pluck('id'))->with(['versions'=>fn($q)=>$q->where('status','published')->withCount('products')->latest('version_number')])->get()->keyBy('scope_id');
  $rows=$projects->map(fn(Project $project)=>$this->row($project,$lists->get($project->id),$lists->get($project->id)?->versions->isNotEmpty()?'current':'none',false));
  return view('projects.standard-lists',['rows'=>$rows,'readOnly'=>true]);
 }
 /** Une ligne de la page : le projet, son état, son groupe et la version à montrer. */
 private function row(Project $project,?StandardList $list,string $state,bool $canManage):array{
  $group=match($state){'draft','outdated'=>'todo','current'=>'current',default=>'none'};
  return ['project'=>$project,'state'=>$state,'group'=>$group,'version'=>$list?->versions->firstWhere('status','published'),'canManage'=>$canManage];
 }
 /** Montre la Liste Standard du projet. */
 public function show(Request $r,Project $project):View{
  // La FOSA lit seulement la version publiée.
  if($this->governance->isSiteRole($r->user())){Gate::authorize('viewStandardList',$project);return $this->publishedPage($project);}
  $this->access($r,$project);return $this->page($r,$project);}
 /** Fabrique la liste avec les produits reliés aux choix du projet. */
 public function generate(Request $r,Project $project):View{$this->manage($r,$project);$context=$this->standardListContext($r,$project);return $this->page($r,$project,$context,$this->generator->generate($project,$context));}
 /** Enregistre les corrections faites à la main. */
 public function save(Request $r,Project $project):RedirectResponse{$this->manage($r,$project);$context=$this->standardListContext($r,$project);
  // Une erreur ramène à la page du projet, volet de préparation ouvert.
  try{$d=$r->validate(['code'=>['required','alpha_dash','max:60'],'name'=>['required','string','max:190'],'product_ids'=>['required','array','min:1'],'product_ids.*'=>['uuid','distinct']]);}
  catch(\Illuminate\Validation\ValidationException $error){throw $error->redirectTo(route('projects.standard-list.show',[$project,'preparer'=>1]));}
  abort_unless($project->organization->products()->whereIn('id',$d['product_ids'])->count()===count($d['product_ids']),422);$list=DB::transaction(function()use($project,$d,$context){$list=StandardList::firstOrCreate(['organization_id'=>$project->organization_id,'scope_type'=>'project','scope_id'=>$project->id],['code'=>$d['code'],'name'=>$d['name'],'is_active'=>true]);$list->update(['code'=>$d['code'],'name'=>$d['name'],'is_active'=>true]);$v=$list->versions()->create([...$context,'configuration'=>$this->generator->snapshot($project),'version_number'=>((int)$list->versions()->max('version_number'))+1,'status'=>'draft']);$v->products()->sync($d['product_ids']);return $list;});
  // Comme par l'API : on note dans le journal qui a enregistré la liste.
  $this->audit->record($r,'project_standard_list.saved',$list,[],['project_id'=>$project->id]);
  return redirect()->route('projects.standard-list.show',$project)->with('status','Brouillon enregistré.');}
 /** Met la liste en service. */
 public function publish(Request $r,Project $project,StandardList $list):RedirectResponse{$this->manage($r,$project);abort_unless($list->scope_id===$project->id,404);$v=$list->versions()->where('status','draft')->latest('version_number')->firstOrFail();abort_unless($v->products()->exists(),422);DB::transaction(function()use($list,$v,$r){$list->versions()->where('status','published')->update(['status'=>'superseded']);$v->update(['status'=>'published','published_by'=>$r->user()->id,'published_at'=>now()]);});
  // On note aussi qui a publié la liste.
  $this->audit->record($r,'project_standard_list.published',$v);
  return back()->with('status','Liste standard validée et activée.');}
 /** Prépare la page. */
 private function page(Request $r,Project $p,?array $context=null,$recommended=null):View{$list=StandardList::where('scope_type','project')->where('scope_id',$p->id)->with(['versions'=>fn($q)=>$q->with(['products.standardLinks.careLevel:id,name'])->latest('version_number')])->first();return view('projects.standard-list',['project'=>$p->load('organization','mission.country'),'list'=>$list,'options'=>$this->generator->options($p->organization),'context'=>$context??$this->generator->withProjectDefaults($p,[]),'needsRegeneration'=>$this->generator->needsRegeneration($p,$list?->versions->firstWhere('status','published')),'configuration'=>app(\App\Services\ProjectMedicalConfigurationService::class)->get($p),'generated'=>$recommended!==null,'recommended'=>$recommended??collect(),'canManage'=>$r->user()->can('configure',$p)]);}
 /** La page de la FOSA : la liste publiée, sans brouillon ni bouton. */
 private function publishedPage(Project $p):View{$list=StandardList::where('scope_type','project')->where('scope_id',$p->id)->where('is_active',true)->with(['versions'=>fn($q)=>$q->where('status','published')->with(['products.standardLinks.careLevel:id,name'])->latest('version_number')])->first();return view('projects.standard-list',['project'=>$p,'list'=>$list,'needsRegeneration'=>false,'generated'=>false,'recommended'=>collect(),'canManage'=>false,'readOnlyList'=>true]);}
 /** Vérifie que le projet est bien à la personne. */
 private function access(Request $r,Project $p):void{Gate::authorize('view',$p);} private function manage(Request $r,Project $p):void{Gate::authorize('configure',$p);}
}
